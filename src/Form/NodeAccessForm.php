<?php

namespace Drupal\classaccess\Form;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Cache\Cache;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\node\NodeInterface;

/**
 * Per-node ACL management form.
 */
class NodeAccessForm extends FormBase {

  public function getFormId() {
    return 'classaccess_node_form';
  }

  /**
   * Custom access callback for the node tab route.
   */
  public static function access(AccountInterface $account, NodeInterface $node) {
    $config = \Drupal::config('classaccess.settings');
    $types = $config->get('types') ?: [];

    if (!in_array($node->getType(), $types)) {
      return AccessResult::forbidden()->addCacheableDependency($config);
    }

    if ($account->hasPermission('access classaccess')) {
      // Can access all nodes.
    }
    elseif ($account->hasPermission('access classaccess own') && $node->getOwnerId() == $account->id()) {
      // Can access own nodes.
    }
    else {
      return AccessResult::forbidden()->cachePerPermissions()->cachePerUser();
    }

    $cnt = \_classaccess_acl_count($node->id());
    if ($cnt > 0) {
      $has_op = $account->hasPermission('classaccess view')
        || $account->hasPermission('classaccess update')
        || $account->hasPermission('classaccess delete');
      return AccessResult::allowedIf($has_op)->cachePerPermissions();
    }

    return AccessResult::allowedIf($account->hasPermission('classaccess create acl'))->cachePerPermissions();
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?NodeInterface $node = NULL) {
    if ($node === NULL) {
      return $form;
    }

    $config = \Drupal::config('classaccess.settings');
    $types = $config->get('types') ?: [];

    if (!in_array($node->getType(), $types) || !\Drupal::moduleHandler()->moduleExists('acl')) {
      \Drupal::messenger()->addError($this->t('This content type is not managed by Class Access.'));
      return $form;
    }

    $form_state->set('node', $node);
    $cnt = \_classaccess_acl_count($node->id());

    if ($cnt === 0) {
      $form['createacl'] = [
        '#markup' => '<p><strong>' . $this->t('Create ACL (Access Control List)') . '</strong></p>'
          . '<p>' . $this->t('Currently, there is no ACL for this node. Press "Create ACL" to grant access to specific users, or "Lock node" to deny access to everyone.') . '</p>',
      ];
      if (\Drupal::currentUser()->hasPermission('classaccess create acl')) {
        $form['actions'] = ['#type' => 'actions'];
        $form['actions']['submit'] = [
          '#type' => 'submit',
          '#value' => $this->t('Create ACL'),
          '#submit' => ['::createAcl'],
        ];
        $form['actions']['lock'] = [
          '#type' => 'submit',
          '#value' => $this->t('Lock node (deny all)'),
          '#submit' => ['::lockNode'],
          '#button_type' => 'danger',
        ];
      }
      return $form;
    }

    $form['acl'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('User-based ACL'),
      '#description' => $this->t("Manage individual users' access to this node. Remember to press \"Commit updates\" when done."),
      '#tree' => TRUE,
    ];

    $current_user = \Drupal::currentUser();
    $ops = [];
    if ($current_user->hasPermission('classaccess view')) {
      $ops[] = 'view';
    }
    if ($current_user->hasPermission('classaccess update')) {
      $ops[] = 'update';
    }
    if ($current_user->hasPermission('classaccess delete')) {
      $ops[] = 'delete';
    }

    foreach ($ops as $op) {
      $acl_id = \acl_get_id_by_name('classaccess', $op . '_' . $node->id());
      $form['acl'][$op] = \acl_edit_form($form_state, $acl_id, $this->t('@op permission', ['@op' => ucfirst($op)]));
      $form['acl'][$op]['#open'] = !empty(json_decode($form['acl'][$op]['user_list']['#default_value'] ?? '{}', TRUE));
    }

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Commit updates'),
      '#weight' => 10,
    ];

    if ($current_user->hasPermission('classaccess create acl')) {
      $form['actions']['lock'] = [
        '#type' => 'submit',
        '#value' => $this->t('Lock node (deny all)'),
        '#weight' => 11,
        '#submit' => ['::lockNode'],
        '#limit_validation_errors' => [],
        '#button_type' => 'danger',
      ];
      $form['actions']['reset'] = [
        '#type' => 'submit',
        '#value' => $this->t('Remove ACLs for this node'),
        '#weight' => 12,
        '#submit' => ['::resetAcls'],
        '#limit_validation_errors' => [],
      ];
    }

    if (!$node->isPublished()) {
      \Drupal::messenger()->addWarning($this->t('Warning: Your content is not published, but users listed below still have the access rights shown.'));
    }

    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $node = $form_state->get('node');

    foreach (['view', 'update', 'delete'] as $op) {
      $acl_values = $form_state->getValue(['acl', $op]);
      if ($acl_values !== NULL) {
        \acl_save_form($acl_values);
      }
    }

    $grants = \Drupal::entityTypeManager()->getAccessControlHandler('node')->acquireGrants($node);
    \Drupal::service('node.grant_storage')->write($node, $grants);
    Cache::invalidateTags(['node:' . $node->id()]);
    \Drupal::messenger()->addStatus($this->t('Your changes to the ACL have been saved.'));
  }

  /**
   * Submit handler: create ACLs for the node.
   */
  public function createAcl(array &$form, FormStateInterface $form_state) {
    $node = $form_state->get('node');
    \_classaccess_create_acl_rows($node->id());
    $grants = \Drupal::entityTypeManager()->getAccessControlHandler('node')->acquireGrants($node);
    \Drupal::service('node.grant_storage')->write($node, $grants);
    Cache::invalidateTags(['node:' . $node->id()]);
    \Drupal::messenger()->addStatus($this->t('An ACL for the node has been created.'));
  }

  /**
   * Submit handler: lock node — creates empty ACLs so everyone is denied.
   */
  public function lockNode(array &$form, FormStateInterface $form_state) {
    $node = $form_state->get('node');
    \_classaccess_lock_node($node->id());
    $grants = \Drupal::entityTypeManager()->getAccessControlHandler('node')->acquireGrants($node);
    \Drupal::service('node.grant_storage')->write($node, $grants);
    Cache::invalidateTags(['node:' . $node->id()]);
    \Drupal::messenger()->addWarning($this->t('Node locked: access is now denied to all users. Add users to the view ACL to grant selective access.'));
  }

  /**
   * Submit handler: remove all ACLs for the node.
   */
  public function resetAcls(array &$form, FormStateInterface $form_state) {
    $node = $form_state->get('node');
    \acl_node_clear_acls($node->id(), 'classaccess');
    $grants = \Drupal::entityTypeManager()->getAccessControlHandler('node')->acquireGrants($node);
    \Drupal::service('node.grant_storage')->write($node, $grants);
    Cache::invalidateTags(['node:' . $node->id()]);
    \Drupal::messenger()->addStatus($this->t('The ACL list for the node has been removed.'));
  }

}
