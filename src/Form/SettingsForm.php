<?php

namespace Drupal\classaccess\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Main settings form: enables content types and configures per-type options.
 */
class SettingsForm extends ConfigFormBase {

  public function getFormId() {
    return 'classaccess_settings_form';
  }

  protected function getEditableConfigNames() {
    return ['classaccess.settings'];
  }

  public function buildForm(array $form, FormStateInterface $form_state) {
    $config = $this->config('classaccess.settings');

    $node_types = \Drupal::entityTypeManager()->getStorage('node_type')->loadMultiple();
    $type_labels = [];
    foreach ($node_types as $type) {
      $type_labels[$type->id()] = $type->label();
    }

    $enabled_types = $config->get('types') ?: [];
    $typesettings = $config->get('typesettings') ?: [];

    $form['types'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Content types'),
      '#default_value' => $enabled_types,
      '#options' => $type_labels,
      '#description' => $this->t('Check the content types you want Class Access to manage, then press "Save configuration".'),
    ];

    $form['typesettings'] = [
      '#type' => 'fieldset',
      '#tree' => TRUE,
      '#title' => $this->t('Per-type settings'),
      '#description' => $this->t('Enable a content type above to configure its settings.'),
    ];

    foreach ($enabled_types as $type_id) {
      if (!isset($type_labels[$type_id])) {
        continue;
      }
      $form['typesettings'][$type_id] = [
        '#type' => 'details',
        '#title' => $type_labels[$type_id],
        '#open' => FALSE,
      ];
      $form['typesettings'][$type_id]['autoACL'] = [
        '#type' => 'checkbox',
        '#title' => $this->t('Automatic ACL creation'),
        '#description' => $this->t('Create an empty ACL for every new node of this type, restricting access to all users by default. Does not affect existing nodes.'),
        '#default_value' => $typesettings[$type_id]['autoACL'] ?? 0,
      ];
    }

    $form['priority'] = [
      '#type' => 'number',
      '#title' => $this->t('Default priority for new ACL entries'),
      '#default_value' => $config->get('priority') ?? 0,
      '#size' => 4,
      '#description' => $this->t('Priority applied to entries in the node_access table. Only change this if integrating Class Access with other access control modules. Changing this value does not update previously created entries.'),
    ];

    return parent::buildForm($form, $form_state);
  }

  public function submitForm(array &$form, FormStateInterface $form_state) {
    $raw_types = $form_state->getValue('types') ?: [];
    $enabled_types = array_values(array_filter($raw_types));

    $raw_typesettings = $form_state->getValue('typesettings') ?: [];
    $typesettings = [];
    foreach ($enabled_types as $type_id) {
      if (isset($raw_typesettings[$type_id])) {
        $typesettings[$type_id] = [
          'autoACL' => (bool) $raw_typesettings[$type_id]['autoACL'],
        ];
      }
    }

    $this->configFactory()->getEditable('classaccess.settings')
      ->set('types', $enabled_types)
      ->set('typesettings', $typesettings)
      ->set('priority', (int) $form_state->getValue('priority'))
      ->save();

    \Drupal\Core\Cache\Cache::invalidateTags(['node_access']);
    parent::submitForm($form, $form_state);
  }

}
