<?php

namespace Drupal\yse_configcanary\Service;

use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Service for managing configuration status files.
 *
 * Handles detection of change types (create/update/delete) and writing
 * configuration snapshots to the status folder.
 */
class ConfigStatusManager {

  /**
   * The file system service.
   *
   * @var \Drupal\Core\File\FileSystemInterface
   */
  protected FileSystemInterface $fileSystem;

  /**
   * The configuration factory.
   *
   * @var \Drupal\Core\Config\ConfigFactoryInterface
   */
  protected ConfigFactoryInterface $configFactory;

  /**
   * The logger service.
   *
   * @var \Psr\Log\LoggerInterface
   */
  protected LoggerInterface $logger;

  /**
   * Constructs a ConfigStatusManager object.
   *
   * @param \Drupal\Core\File\FileSystemInterface $file_system
   *   The file system service.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The configuration factory.
   * @param \Psr\Log\LoggerInterface $logger
   *   The logger service.
   */
  public function __construct(
    FileSystemInterface $file_system,
    ConfigFactoryInterface $config_factory,
    LoggerInterface $logger
  ) {
    $this->fileSystem = $file_system;
    $this->configFactory = $config_factory;
    $this->logger = $logger;
  }

  /**
   * Determine the change type for a configuration.
   *
   * Checks if the configuration already has a status file to distinguish
   * between new (create) and modified (update) configurations.
   *
   * @param string $configName
   *   The configuration name.
   * @param string $statusFolderPath
   *   The path to the status folder.
   *
   * @return string
   *   The change type: 'create' or 'update'.
   */
  public function detectChangeType(string $configName, string $statusFolderPath): string {
    try {
      $real_path = $this->fileSystem->realpath($statusFolderPath);
      if (!$real_path || !is_dir($real_path)) {
        // Folder doesn't exist, so this is definitely a new change.
        return 'create';
      }

      $status_file = $real_path . DIRECTORY_SEPARATOR . $configName . '.yml';

      // If status file exists (not deleted), this is an update.
      if (file_exists($status_file) && !str_starts_with(basename($status_file), '_')) {
        return 'update';
      }

      // No status file exists, so this is a create.
      return 'create';
    } catch (\Exception $e) {
      $this->logger->warning(
        'Error detecting change type for @config: @message',
        [
          '@config' => $configName,
          '@message' => $e->getMessage(),
        ]
      );
      // Default to update if we can't determine.
      return 'update';
    }
  }

  /**
   * Write a configuration snapshot to the status folder.
   *
   * Used for create and update events.
   *
   * @param string $configName
   *   The configuration name.
   * @param array $configData
   *   The configuration data.
   * @param string $statusFolderPath
   *   The path to the status folder.
   *
   * @return bool
   *   TRUE if written successfully, FALSE otherwise.
   */
  public function writeStatusFile(
    string $configName,
    array $configData,
    string $statusFolderPath
  ): bool {
    try {
      // Prepare the status directory.
      $real_path = $this->ensureStatusDirectory($statusFolderPath);
      if (!$real_path) {
        return FALSE;
      }

      $file_path = $real_path . DIRECTORY_SEPARATOR . $configName . '.yml';

      // Convert to YAML format.
      $yaml_content = Yaml::dump($configData, 99);

      // Write the file.
      if (!file_put_contents($file_path, $yaml_content)) {
        $this->logger->error(
          'Failed to write status file for @config_name at @path',
          [
            '@config_name' => $configName,
            '@path' => $file_path,
          ]
        );
        return FALSE;
      }

      return TRUE;
    } catch (\Exception $e) {
      $this->logger->error(
        'Exception while writing status file for @config: @message',
        [
          '@config' => $configName,
          '@message' => $e->getMessage(),
        ]
      );
      return FALSE;
    }
  }

  /**
   * Write a deleted configuration with underscore prefix.
   *
   * Preserves the deleted configuration snapshot for reference/recovery.
   *
   * @param string $configName
   *   The configuration name.
   * @param array $configData
   *   The configuration data (from the delete event).
   * @param string $statusFolderPath
   *   The path to the status folder.
   *
   * @return bool
   *   TRUE if written successfully, FALSE otherwise.
   */
  public function writeDeletedConfig(
    string $configName,
    array $configData,
    string $statusFolderPath
  ): bool {
    try {
      // Prepare the status directory.
      $real_path = $this->ensureStatusDirectory($statusFolderPath);
      if (!$real_path) {
        return FALSE;
      }

      // Use underscore prefix to indicate deletion.
      $deleted_file_path = $real_path . DIRECTORY_SEPARATOR . '_' . $configName . '.yml';

      // Remove the non-deleted version if it exists.
      $normal_file_path = $real_path . DIRECTORY_SEPARATOR . $configName . '.yml';
      if (file_exists($normal_file_path)) {
        unlink($normal_file_path);
      }

      // Convert to YAML format.
      $yaml_content = Yaml::dump($configData, 99);

      // Write the deleted file.
      if (!file_put_contents($deleted_file_path, $yaml_content)) {
        $this->logger->error(
          'Failed to write deleted config file for @config_name at @path',
          [
            '@config_name' => $configName,
            '@path' => $deleted_file_path,
          ]
        );
        return FALSE;
      }

      return TRUE;
    } catch (\Exception $e) {
      $this->logger->error(
        'Exception while writing deleted config for @config: @message',
        [
          '@config' => $configName,
          '@message' => $e->getMessage(),
        ]
      );
      return FALSE;
    }
  }

  /**
   * Mark a local status file as deleted by renaming it with underscore prefix.
   *
   * Used by cron mode when the config is already deleted from active storage
   * but the status file still exists from a previous check.
   *
   * @param string $configName
   *   The configuration name.
   * @param string $statusFolderPath
   *   The path to the status folder.
   *
   * @return bool
   *   TRUE if marked successfully, FALSE otherwise.
   */
  public function markDeletedLocally(
    string $configName,
    string $statusFolderPath
  ): bool {
    try {
      $real_path = $this->fileSystem->realpath($statusFolderPath);
      if (!$real_path || !is_dir($real_path)) {
        $this->logger->warning(
          'Status folder does not exist for marking @config as deleted',
          ['@config' => $configName]
        );
        return FALSE;
      }

      $normal_file_path = $real_path . DIRECTORY_SEPARATOR . $configName . '.yml';
      $deleted_file_path = $real_path . DIRECTORY_SEPARATOR . '_' . $configName . '.yml';

      // If the normal file exists, rename it to deleted version.
      if (file_exists($normal_file_path)) {
        if (!rename($normal_file_path, $deleted_file_path)) {
          $this->logger->error(
            'Failed to rename status file for deleted @config from @old to @new',
            [
              '@config' => $configName,
              '@old' => $normal_file_path,
              '@new' => $deleted_file_path,
            ]
          );
          return FALSE;
        }
        return TRUE;
      }

      // If the file doesn't exist, warn but don't fail.
      // The deletion might have been detected after the config was already gone.
      $this->logger->warning(
        'Status file for @config not found when marking as deleted (may have been deleted before check)',
        ['@config' => $configName]
      );
      return TRUE;
    } catch (\Exception $e) {
      $this->logger->error(
        'Exception while marking @config as deleted: @message',
        [
          '@config' => $configName,
          '@message' => $e->getMessage(),
        ]
      );
      return FALSE;
    }
  }

  /**
   * Ensure the status directory exists and is writable.
   *
   * @param string $statusFolderPath
   *   The path to the status folder.
   *
   * @return string|false
   *   The real path if successful, FALSE otherwise.
   */
  protected function ensureStatusDirectory(string $statusFolderPath): string|false {
    try {
      $real_path = $this->fileSystem->realpath($statusFolderPath);
      if (!$real_path) {
        return FALSE;
      }

      if (!is_dir($real_path)) {
        $this->fileSystem->prepareDirectory(
          $real_path,
          FileSystemInterface::CREATE_DIRECTORY |
          FileSystemInterface::MODIFY_PERMISSIONS
        );
      }

      return $real_path;
    } catch (\Exception $e) {
      $this->logger->error(
        'Failed to prepare status directory @path: @message',
        [
          '@path' => $statusFolderPath,
          '@message' => $e->getMessage(),
        ]
      );
      return FALSE;
    }
  }

}
