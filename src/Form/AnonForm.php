<?php

namespace Drupal\classaccess\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Anonymous user information form.
 *
 * In Drupal 11, the ACL module identifies users by UID. Anonymous user
 * has UID 0 and can be added to ACLs directly. This form documents that
 * behaviour and, if needed, allows setting a display name for UID 0 in
 * the users_field_data table so that the entity autocomplete can find it.
 */
class AnonForm extends FormBase {

  public function getFormId() {
    return 'classaccess_anon_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $anon = \Drupal\user\Entity\User::load(0);
    $current_name = $anon ? $anon->getDisplayName() : '';

    $form['info'] = [
      '#markup' => '<p>' . $this->t('In Drupal 11, the ACL module identifies users by their UID. The anonymous user has UID 0 and can be added to ACLs from the node or user access forms. No special database change is required.') . '</p>',
    ];

    if (!empty($current_name)) {
      $form['current'] = [
        '#markup' => '<p>' . $this->t('The anonymous account currently has display name: <strong>@name</strong>.', ['@name' => $current_name]) . '</p>',
      ];
    }
    else {
      $form['current'] = [
        '#markup' => '<p>' . $this->t('The anonymous account does not have a display name configured in the database. You may set one below so it appears in the ACL user autocomplete.') . '</p>',
      ];
    }

    $form['anon_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Anonymous user display name'),
      '#default_value' => $current_name,
      '#size' => 40,
      '#description' => $this->t('Optional. Set a name for the anonymous user so it can be found by the ACL user autocomplete. Leave empty to use the Drupal default (empty string).'),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Save'),
    ];

    return $form;
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $new_name = trim($form_state->getValue('anon_name'));
    \Drupal::database()->update('users_field_data')
      ->fields(['name' => $new_name])
      ->condition('uid', 0)
      ->execute();

    \Drupal::messenger()->addStatus($this->t('Anonymous user display name updated to: @name.', [
      '@name' => $new_name !== '' ? $new_name : $this->t('(empty)'),
    ]));
  }

}
