# Config Canary

Config Canary monitors Drupal configuration changes and maintains a live status folder showing which configurations have diverged between active and sync storage. It provides flexible detection methods (cron or event subscriber) and can send email/webhook notifications when changes are detected.

## Overview

This module solves the problem of tracking configuration drift in Drupal. Instead of manually checking the Configuration Management UI, Config Canary continuously monitors your configuration and:

1. **Detects changes** between active and sync configuration storage
2. **Maintains a status folder** with YAML snapshots of changed configs
3. **Sends notifications** via email and/or webhook when changes occur
4. **Offers flexible detection** through cron-based or real-time event monitoring

The status folder acts as a live indicator of configuration divergence, check which files exist there to know what needs attention.

## Features

- **Dual Discovery Modes**: Choose between daily cron checks or real-time event subscriber monitoring
- **Live Status Tracking**: Single configurable folder containing YAML files for all changed configs
- **Email Notifications**: Formatted email alerts with change details and link to config management UI
- **Webhook Support**: JSON POST payloads for integration with external systems
- **Selective Notifications**: Configure email, webhook, both, or neither independently
- **Drupal 10/11 Compatible**: Built for modern Drupal versions

## Installation

### Prerequisites
- Drupal 10 or 11
- Private files configured (for status folder storage)

### Steps

1. **Enable the module**:
   ```bash
   drush en yse_configcanary
   ```

2. **Configure settings**:
   Navigate to `/admin/config/development/config-status-check` or use Drush:
   ```bash
   drush config:set yse_configcanary.settings discovery_mode cron
   drush config:set yse_configcanary.settings status_folder_path 'private://config_canary'
   drush config:set yse_configcanary.settings notification_email admin@example.com
   drush config:set yse_configcanary.settings webhook_url 'https://your-service.com/webhook'
   ```

3. **(If using subscriber mode)** No additional setup needed—the event subscriber is automatically registered.

4. **(If using cron mode)** Ensure cron is running:
   ```bash
   drush cron
   ```

## Configuration

### Settings

All settings are stored in `yse_configcanary.settings` config object:

| Setting | Type | Default | Description |
|---------|------|---------|-------------|
| `discovery_mode` | string | `cron` | `cron` or `subscriber` - How changes are detected |
| `status_folder_path` | string | `private://config_canary` | Path to status folder (must be writable) |
| `notification_email` | string | Empty | Email for change notifications (leave empty to disable) |
| `webhook_url` | string | Empty | Webhook URL for notifications (leave empty to disable) |

### Discovery Modes

#### Cron Mode (Default)
- Configuration is checked once per day (86400 seconds)
- Last check timestamp stored in Drupal state
- Good for most sites; lower server overhead
- Check is triggered by `drush cron` or system cron job

#### Subscriber Mode
- Real-time detection via Symfony event subscriber
- Triggered immediately when any config is saved
- Higher overhead but instant notifications
- Best for critical configs that need immediate alerts

## Usage

### Web UI
Navigate to `/admin/config/development/config-status-check` to:
- Select discovery mode
- Set status folder path
- Configure email/webhook recipients
- View webhook payload format example

### Status Folder Contents

The status folder (default: `private://config_canary/`) contains YAML files representing changed configs:

```
config_canary/
├── system.site.yml              (updated config)
├── views.view.frontpage.yml     (created config)
├── user.settings.yml            (updated config)
```

**File Lifecycle**:
- **Created/Updated configs**: File written to status folder with current YAML content
- **Deleted configs**: File removed from status folder
- **Overwritten**: Files are overwritten on each change (no history kept)

### Email Notifications

When email is configured, admins receive messages like:

```
Subject: Configuration Changes Detected on My Site

Configuration changes have been detected:

CREATE:
  - views.view.custom_view

UPDATE:
  - system.site
  - user.settings

DELETE:
  - contrib.old_config

Please review and import these changes in the Configuration Management interface.
URL: https://example.com/admin/config/development/configuration
```

### Webhook Notifications

Webhooks receive POST requests with JSON payload:

```json
{
  "timestamp": 1698765432,
  "site_name": "My Site",
  "site_url": "https://example.com",
  "changes": {
    "create": ["views.view.custom"],
    "update": ["system.site", "user.settings"],
    "delete": ["old.config"]
  }
}
```

**Webhook Configuration**:
- Timeout: 10 seconds
- Content-Type: application/json
- Method: POST
- Success codes: 200-299

## Architecture

### Key Components

1. **yse_configcanary.module** - Cron hook and config comparison logic
2. **ConfigStatusCheckForm** - Admin settings UI
3. **ConfigBackupSubscriber** - Event-based detection (subscriber mode only)
4. **yse_configcanary.mail.inc** - Email formatting

### Data Flow

**Cron Mode**:
```
hook_cron() → discovery_mode == 'cron'? → check_config_changes()
  → compare storage → write_status_files() → send_notifications()
```

**Subscriber Mode**:
```
ConfigEvents::SAVE → EventSubscriber → discovery_mode == 'subscriber'?
  → write_status_files() → send_notifications()
```

### State Management

- **Cron Mode**: Uses `yse_configcanary.last_config_check` state key to track last execution
- **Subscriber Mode**: No state tracking (triggered on every save)

## Troubleshooting

### Status folder not created
- Verify private files path is configured in `settings.php`
- Check folder permissions (must be writable by web server)
- Confirm path format (e.g., `private://config_canary`)

### Notifications not sending
- **Email**: Verify site mail system is configured (`system.site` config)
- **Webhook**: Check webhook URL is valid and endpoint is accessible
- Review Drupal logs: `drush watchdog:show --type=yse_configcanary`

### Changes not detected
- **Cron mode**: Ensure cron is running (`drush cron` or system cron)
- **Subscriber mode**: Changes must be saved through Drupal config APIs (not direct filesystem edits)
- Check discovery_mode setting matches intended mode

### File operations failing
- Check private folder exists and is writable
- Verify YAML library is available (part of Symfony)
- Check disk space and permissions

## For Developers

For information on modifying or extending this module, see [IMPLEMENTATION.md](IMPLEMENTATION.md).

## License

This module is part of the Yale School of the Environment project.

## Support

For issues or modifications, refer to IMPLEMENTATION.md or contact the development team.
