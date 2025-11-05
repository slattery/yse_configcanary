<?php

/**
 * @file
 * Mail hook implementations for Config Canary.
 */

/**
 * Implements hook_mail().
 */
function yse_configcanary_mail(string $key, array &$message, array $params): void {
  switch ($key) {
    case 'config_changes':
      $message['subject'] = 'Configuration Changes Detected on ' .
        \Drupal::config('system.site')->get('name');
      $message['body'][] = $params['message'];
      break;
  }
}
