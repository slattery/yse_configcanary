<?php

namespace Drupal\yse_configcanary\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use GuzzleHttp\ClientInterface;
use Psr\Log\LoggerInterface;
use Drupal\Core\Mail\MailManagerInterface;
use Drupal\Core\Messenger\MessengerInterface;

/**
 * Service for sending configuration change notifications.
 *
 * Handles email and webhook notifications for configuration changes.
 */
class NotificationService {

  /**
   * The configuration factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * The mail manager.
   *
   * @var \Drupal\Core\Mail\MailManagerInterface
   */
  protected MailManagerInterface $mailManager;

  /**
   * The HTTP client.
   *
   * @var \GuzzleHttp\ClientInterface
   */
  protected ClientInterface $httpClient;

  /**
   * The logger service.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected LoggerInterface $logger;

  /**
   * Constructs a NotificationService object.
   *
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The configuration factory.
   * @param \Drupal\Core\Mail\MailManagerInterface $mail_manager
   *   The mail manager.
   * @param \GuzzleHttp\ClientInterface $http_client
   *   The HTTP client.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger service.
   */
  public function __construct(
    ConfigFactoryInterface $config_factory,
    MailManagerInterface $mail_manager,
    ClientInterface $http_client,
    LoggerInterface $logger
  ) {
    $this->configFactory = $config_factory;
    $this->mailManager = $mail_manager;
    $this->httpClient = $http_client;
    $this->logger = $logger;
  }

  /**
   * Send all configured notifications for configuration changes.
   *
   * @param array $changes
   *   Array of config changes keyed by change type (create, update, delete).
   *   Example: ['create' => ['system.site'], 'update' => ['user.settings']]
   */
  public function notify(array $changes): void {
    $config = $this->configFactory->get('yse_configcanary.settings');

    // Send email notification if configured.
    $email = $config->get('notification_email');
    if (!empty($email)) {
      $this->sendEmailNotification($changes, $email);
    }

    // Send webhook notification if configured.
    $webhook_url = $config->get('webhook_url');
    if (!empty($webhook_url)) {
      $this->sendWebhookNotification($changes, $webhook_url);
    }
  }

  /**
   * Send email notification of configuration changes.
   *
   * @param array $changes
   *   Array of config changes keyed by change type.
   * @param string $email
   *   Email address to send to.
   */
  protected function sendEmailNotification(array $changes, string $email): void {
    // Format the changes for the email.
    $message_body = "Configuration changes have been detected:\n\n";

    foreach ($changes as $change_type => $config_names) {
      $message_body .= strtoupper($change_type) . ":\n";
      foreach ($config_names as $name) {
        $message_body .= "  - $name\n";
      }
      $message_body .= "\n";
    }

    $message_body .= "Please review and import these changes in the Configuration Management interface.\n";
    $message_body .= "URL: " . \Drupal::request()->getSchemeAndHttpHost() .
      "/admin/config/development/configuration\n";

    $module = 'yse_configcanary';
    $key = 'config_changes';
    $langcode = \Drupal::currentUser()->getPreferredLangcode();
    $from = $this->configFactory->get('system.site')->get('mail');

    $params = [
      'message' => $message_body,
    ];

    $result = $this->mailManager->mail($module, $key, $email, $langcode, $params, $from);

    if ($result['result'] !== TRUE) {
      $this->logger->error(
        'Failed to send config change email notification to @email',
        ['@email' => $email]
      );
    } else {
      $this->logger->info(
        'Config change email notification sent to @email',
        ['@email' => $email]
      );
    }
  }

  /**
   * Send webhook notification of configuration changes.
   *
   * @param array $changes
   *   Array of config changes keyed by change type.
   * @param string $webhook_url
   *   URL to POST the webhook to.
   */
  protected function sendWebhookNotification(array $changes, string $webhook_url): void {
    // Format changes as JSON payload.
    $payload = [
      'timestamp' => time(),
      'site_name' => $this->configFactory->get('system.site')->get('name'),
      'site_url' => \Drupal::request()->getSchemeAndHttpHost(),
      'changes' => $changes,
    ];

    try {
      $response = $this->httpClient->post($webhook_url, [
        'json' => $payload,
        'timeout' => 10,
      ]);

      if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
        $this->logger->info(
          'Config change webhook sent successfully to @url',
          ['@url' => $webhook_url]
        );
      } else {
        $this->logger->warning(
          'Webhook returned non-success status @status from @url',
          [
            '@status' => $response->getStatusCode(),
            '@url' => $webhook_url,
          ]
        );
      }
    } catch (\Exception $e) {
      $this->logger->error(
        'Failed to send webhook notification to @url: @message',
        [
          '@url' => $webhook_url,
          '@message' => $e->getMessage(),
        ]
      );
    }
  }

}
