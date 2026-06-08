<?php

namespace Drupal\classaccess\Form;

use Drupal\Core\Cache\Cache;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\node\Entity\Node;
use Drupal\user\UserInterface;

/**
 * Per-user ACL management form: shows all nodes the user can access.
 */
class UserAccessForm extends FormBase {

  public function getFormId() {
    return 'classaccess_user_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state, ?UserInterface $user = NULL) {
    if ($user === NULL || !\Drupal::moduleHandler()->moduleExists('acl')) {
      return $form;
    }

    $form_state->set('user', $user);

    // Query all nodes this user has ACL entries for.
    $query = \Drupal::database()->select('acl_user', 'u');
    $query->join('acl', 'a', 'a.acl_id = u.acl_id');
    $query->join('acl_node', 'n', 'a.acl_id = n.acl_id');
    $query->join('node_field_data', 'nfd', 'n.nid = nfd.nid');
    $query->fields('n', ['nid'])
      ->fields('nfd', ['title'])
      ->addExpression('SUM(n.grant_view)', 'grant_view');
    $query->addExpression('SUM(n.grant_update)', 'grant_update');
    $query->addExpression('SUM(n.grant_delete)', 'grant_delete');
    $query->condition('a.module', 'classaccess')
      ->condition('u.uid', $user->id())
      ->groupBy('n.nid')
      ->groupBy('nfd.title');
    $existing_rows = $query->execute()->fetchAllAssoc('nid');

    $form['#prefix'] = '<div id="classaccess-user-acl-table">';
    $form['#suffix'] = '</div>';

    $form['acl'] = [
      '#type' => 'table',
      '#caption' => $this->t('Manage the nodes this user has access to. Press "Commit updates" when done.'),
      '#header' => [
        $this->t('Node'),
        $this->t('View'),
        $this->t('Update'),
        $this->t('Delete'),
      ],
      '#empty' => $this->t('No node ACLs are configured for this user.'),
      '#tree' => TRUE,
    ];

    // Build rows from existing DB data.
    foreach ($existing_rows as $nid => $row) {
      $this->addTableRow($form, (int) $nid, $row->title, (bool) $row->grant_view, (bool) $row->grant_update, (bool) $row->grant_delete);
    }

    // Add uncommitted rows accumulated via AJAX.
    $uncommitted = $form_state->get('uncommitted') ?: [];
    foreach ($uncommitted as $nid) {
      if (!isset($existing_rows[$nid])) {
        $node = Node::load($nid);
        if ($node) {
          $this->addTableRow($form, $nid, $node->label(), FALSE, FALSE, FALSE);
        }
      }
    }

    $form['add'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Add node'),
      '#size' => 60,
      '#autocomplete_route_name' => 'classaccess.node_autocomplete',
      '#description' => $this->t('Type a node title or NID to search.'),
    ];

    $form['add_button'] = [
      '#type' => 'button',
      '#value' => $this->t('Add Node'),
      '#ajax' => [
        'callback' => '::ajaxAddNode',
        'wrapper' => 'classaccess-user-acl-table',
        'method' => 'replace',
        'effect' => 'fade',
      ],
      '#limit_validation_errors' => [['add']],
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Commit updates'),
      '#weight' => 10,
    ];

    return $form;
  }

  /**
   * AJAX callback: returns the rebuilt form wrapper after adding a node row.
   */
  public function ajaxAddNode(array &$form, FormStateInterface $form_state): array {
    return $form;
  }

  /**
   * {@inheritdoc}
   */
  public function validateForm(array &$form, FormStateInterface $form_state) {
    $trigger = $form_state->getTriggeringElement();
    if ($trigger && $trigger['#value'] == $this->t('Add Node')) {
      $raw = trim($form_state->getValue('add') ?? '');
      // Accept either a plain NID or the "NID : Title" format from autocomplete.
      $nid = (int) strtok($raw, ':');
      if ($nid && Node::load($nid)) {
        $uncommitted = $form_state->get('uncommitted') ?: [];
        if (!in_array($nid, $uncommitted)) {
          $uncommitted[] = $nid;
        }
        $form_state->set('uncommitted', $uncommitted);
      }
      else {
        $this->messenger()->addWarning($this->t('Node not found.'));
      }
      $form_state->setRebuild(TRUE);
    }
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $user = $form_state->get('user');
    $uncommitted = $form_state->get('uncommitted') ?: [];

    foreach ($form_state->getValue('acl') ?: [] as $nid => $row) {
      if (in_array((int) $nid, $uncommitted)) {
        \_classaccess_create_acl_rows((int) $nid);
      }

      foreach (['view', 'update', 'delete'] as $op) {
        $acl_id = \acl_get_id_by_name('classaccess', $op . '_' . $nid);
        if (!$acl_id) {
          continue;
        }
        if (!empty($row[$op])) {
          \acl_add_user($acl_id, $user->id());
        }
        else {
          \acl_remove_user($acl_id, $user->id());
        }
      }

      $node = Node::load((int) $nid);
      if ($node) {
        $grants = \Drupal::entityTypeManager()->getAccessControlHandler('node')->acquireGrants($node);
        \Drupal::service('node.grant_storage')->write($node, $grants);
      }
    }

    Cache::invalidateTags(['user:' . $user->id()]);
    \Drupal::messenger()->addStatus($this->t('Your changes to the ACL have been saved.'));
  }

  /**
   * Appends a row to the ACL table.
   */
  protected function addTableRow(array &$form, int $nid, string $title, bool $view, bool $update, bool $delete) {
    $form['acl'][$nid]['node'] = [
      '#markup' => '<strong>#' . $nid . ': ' . \Drupal\Component\Utility\Html::escape($title) . '</strong>',
    ];
    $form['acl'][$nid]['view'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('View'),
      '#title_display' => 'invisible',
      '#default_value' => $view,
    ];
    $form['acl'][$nid]['update'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Update'),
      '#title_display' => 'invisible',
      '#default_value' => $update,
    ];
    $form['acl'][$nid]['delete'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Delete'),
      '#title_display' => 'invisible',
      '#default_value' => $delete,
    ];
  }

}
