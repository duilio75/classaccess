<?php

namespace Drupal\classaccess\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Bulk operations form: reset ACL priorities or delete all ACLs.
 */
class BulkOpForm extends FormBase {

  public function getFormId() {
    return 'classaccess_bulkop_form';
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $options = [
      0 => $this->t('Reset all ACL priorities'),
      1 => $this->t('Delete all ACLs'),
    ];
    $descriptions = [
      0 => $this->t('Sets the priority of every ACL entry created by Class Access to the value specified on the configuration page.'),
      1 => $this->t('Remove all ACLs created by Class Access.'),
    ];

    $chosen = $form_state->get('action_chosen');

    if ($chosen !== NULL) {
      $form['confirm_text'] = [
        '#markup' => '<p>' . $this->t('You are about to perform: <strong>%operation</strong>. This cannot be reversed and could affect many nodes and users. Are you sure?', [
          '%operation' => $options[$chosen],
        ]) . '</p>',
      ];
      $form['action_chosen'] = [
        '#type' => 'value',
        '#value' => $chosen,
      ];
      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['confirm'] = [
        '#type' => 'submit',
        '#value' => $this->t('Yes, proceed'),
        '#submit' => ['::executeOperation'],
      ];
      $form['actions']['cancel'] = [
        '#type' => 'submit',
        '#value' => $this->t('Cancel'),
        '#submit' => ['::cancelOperation'],
        '#limit_validation_errors' => [],
      ];
    }
    else {
      $form['action_list'] = [
        '#type' => 'radios',
        '#title' => $this->t('Select operation'),
        '#required' => TRUE,
        '#options' => $options,
      ];
      foreach ($options as $key => $label) {
        $form['action_list'][$key]['#description'] = $descriptions[$key];
      }
      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['submit'] = [
        '#type' => 'submit',
        '#value' => $this->t('Proceed'),
        '#submit' => ['::chooseOperation'],
      ];
    }

    return $form;
  }

  /**
   * First step: stores the chosen operation and rebuilds for confirmation.
   */
  public function chooseOperation(array &$form, FormStateInterface $form_state) {
    $form_state->set('action_chosen', (int) $form_state->getValue('action_list'));
    $form_state->setRebuild(TRUE);
  }

  /**
   * Confirmed: execute the chosen bulk operation.
   */
  public function executeOperation(array &$form, FormStateInterface $form_state) {
    switch ($form_state->getValue('action_chosen')) {
      case 0:
        \classaccess_reset_priorities();
        break;
      case 1:
        \classaccess_delete_all();
        break;
    }
  }

  /**
   * Cancel: return to the selection step.
   */
  public function cancelOperation(array &$form, FormStateInterface $form_state) {
    $form_state->set('action_chosen', NULL);
    $form_state->setRebuild(TRUE);
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    // Individual submit handlers above handle all logic.
  }

}
