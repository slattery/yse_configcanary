<?php

namespace Drupal\yse_configcanary\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configuration form for Config Canary.
 */
class ConfigStatusCheckForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  protected function getEditableConfigNames(): array {
    return ['yse_configcanary.settings'];
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'yse_configcanary_config_status_check_form';
  }

  /**
   * {@inheritdoc}
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('yse_configcanary.settings');

    $form['discovery_mode'] = [
      '#type' => 'radios',
      '#title' => $this->t('Discovery Mode'),
      '#description' => $this->t('Choose how Config Canary detects configuration changes.'),
      '#options' => [
        'cron' => $this->t('Cron-based (daily check)'),
        'subscriber' => $this->t('Event Subscriber (real-time)'),
      ],
      '#default_value' => $config->get('discovery_mode') ?? 'cron',
      '#required' => TRUE,
    ];

    $form['status_folder_path'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Status Folder Path'),
      '#description' => $this->t('Path to the private folder where config change status files will be stored. Example: private://config_canary'),
      '#default_value' => $config->get('status_folder_path'),
      '#required' => TRUE,
    ];

    $form['notification_email'] = [
      '#type' => 'email',
      '#title' => $this->t('Notification Email'),
      '#description' => $this->t('Email address to receive configuration change notifications. Leave empty to disable email notifications.'),
      '#default_value' => $config->get('notification_email'),
    ];

    $form['webhook_url'] = [
      '#type' => 'url',
      '#title' => $this->t('Webhook URL'),
      '#description' => $this->t('URL to POST configuration change notifications to. Leave empty to disable webhook notifications. Example: https://your-service.com/webhook'),
      '#default_value' => $config->get('webhook_url'),
    ];

    $form['webhook_info'] = [
      '#type' => 'details',
      '#title' => $this->t('Webhook Payload Format'),
      '#open' => FALSE,
      'content' => [
        '#markup' => '<pre>' . htmlspecialchars(json_encode([
          'timestamp' => 1234567890,
          'site_name' => 'My Site',
          'site_url' => 'https://example.com',
          'changes' => [
            'create' => ['system.site', 'user.settings'],
            'update' => ['views.view.frontpage'],
            'delete' => ['custom.old_config'],
          ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)) . '</pre>',
      ],
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('yse_configcanary.settings')
      ->set('discovery_mode', $form_state->getValue('discovery_mode'))
      ->set('status_folder_path', $form_state->getValue('status_folder_path'))
      ->set('notification_email', $form_state->getValue('notification_email'))
      ->set('webhook_url', $form_state->getValue('webhook_url'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
