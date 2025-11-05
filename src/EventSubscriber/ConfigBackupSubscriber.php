<?php

namespace Drupal\yse_configcanary\EventSubscriber;

use Drupal\Core\Config\ConfigCrudEvent;
use Drupal\Core\Config\ConfigEvents;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\yse_configcanary\Service\ConfigStatusManager;
use Drupal\yse_configcanary\Service\NotificationService;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Event subscriber for configuration changes in subscriber mode.
 *
 * Listens to both SAVE and DELETE events to detect configuration changes
 * and trigger notifications in real-time.
 */
class ConfigBackupSubscriber implements EventSubscriberInterface {

  /**
   * The configuration status manager service.
   *
   * @var \Drupal\yse_configcanary\Service\ConfigStatusManager
   */
  protected ConfigStatusManager $statusManager;

  /**
   * The notification service.
   *
   * @var \Drupal\yse_configcanary\Service\NotificationService
   */
  protected NotificationService $notificationService;

  /**
   * The configuration factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * Constructs a ConfigBackupSubscriber object.
   *
   * @param \Drupal\yse_configcanary\Service\ConfigStatusManager $status_manager
   *   The configuration status manager service.
   * @param \Drupal\yse_configcanary\Service\NotificationService $notification_service
   *   The notification service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The configuration factory.
   */
  public function __construct(
    ConfigStatusManager $status_manager,
    NotificationService $notification_service,
    ConfigFactoryInterface $config_factory
  ) {
    $this->statusManager = $status_manager;
    $this->notificationService = $notification_service;
    $this->configFactory = $config_factory;
  }

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    $events[ConfigEvents::SAVE][] = ['onConfigSave', 0];
    $events[ConfigEvents::DELETE][] = ['onConfigDelete', 0];
    return $events;
  }

  /**
   * Handles config save events in subscriber mode.
   *
   * Detects whether the save is a create or update, writes the config
   * snapshot, and sends notifications.
   *
   * @param \Drupal\Core\Config\ConfigCrudEvent $event
   *   The configuration event.
   */
  public function onConfigSave(ConfigCrudEvent $event): void {
    $settings = $this->configFactory->get('yse_configcanary.settings');
    $discovery_mode = $settings->get('discovery_mode');

    // Only process if subscriber-based discovery is enabled.
    if ($discovery_mode !== 'subscriber') {
      return;
    }

    $config = $event->getConfig();
    $config_name = $config->getName();
    $config_data = $config->getRawData();
    $status_folder = $settings->get('status_folder_path');

    if (empty($status_folder)) {
      \Drupal::logger('yse_configcanary')->warning(
        'Status folder path is not configured.'
      );
      return;
    }

    try {
      // Detect if this is a create or update.
      $change_type = $this->statusManager->detectChangeType(
        $config_name,
        $status_folder
      );

      // Write the config snapshot.
      $this->statusManager->writeStatusFile(
        $config_name,
        $config_data,
        $status_folder
      );

      // Send notifications.
      $changes = [
        $change_type => [$config_name],
      ];
      $this->notificationService->notify($changes);

    } catch (\Exception $e) {
      \Drupal::logger('yse_configcanary')->error(
        'Exception in config save event handler: @message',
        ['@message' => $e->getMessage()]
      );
    }
  }

  /**
   * Handles config delete events in subscriber mode.
   *
   * Writes the deleted config with underscore prefix for reference
   * and sends deletion notifications.
   *
   * @param \Drupal\Core\Config\ConfigCrudEvent $event
   *   The configuration event.
   */
  public function onConfigDelete(ConfigCrudEvent $event): void {
    $settings = $this->configFactory->get('yse_configcanary.settings');
    $discovery_mode = $settings->get('discovery_mode');

    // Only process if subscriber-based discovery is enabled.
    if ($discovery_mode !== 'subscriber') {
      return;
    }

    $config = $event->getConfig();
    $config_name = $config->getName();
    $config_data = $config->getRawData();
    $status_folder = $settings->get('status_folder_path');

    if (empty($status_folder)) {
      \Drupal::logger('yse_configcanary')->warning(
        'Status folder path is not configured.'
      );
      return;
    }

    try {
      // Write the deleted config with underscore prefix.
      $this->statusManager->writeDeletedConfig(
        $config_name,
        $config_data,
        $status_folder
      );

      // Send notifications.
      $changes = [
        'delete' => [$config_name],
      ];
      $this->notificationService->notify($changes);

    } catch (\Exception $e) {
      \Drupal::logger('yse_configcanary')->error(
        'Exception in config delete event handler: @message',
        ['@message' => $e->getMessage()]
      );
    }
  }

}
