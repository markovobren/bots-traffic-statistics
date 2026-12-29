# Bots Traffic Statistics

WordPress plugin that tracks bot traffic without human visitor or ad-blocker tracking.

## Tracked Categories
- Search engine bots
- AI bots
- Other bots

## Reports & Features
- Dashboard widget with three tables:
  - Midnight to now (server time)
  - Previous day (midnight to midnight, server time)
  - Cumulative records (since start)
- Last report sent and next scheduled cron time shown in the widget
- Manual **Refresh stats** action
- Dismissible dashboard notice with automatic URL cleanup (`history.replaceState`) so notices do not persist across reloads
- Manual report sending and scheduled daily email reports (configurable time, default `00:00`), with duplicate daily auto-send protection
- Configurable report recipient email (defaults to WordPress `admin_email`)
- Full counter reset with `RESET` confirmation input
- Clean uninstall via `uninstall.php`

## Installation
1. Download `bots-traffic-statistics-1.0.5.zip` from the [Releases](https://github.com/markovobren/bots-traffic-statistics/releases) page and upload it in WordPress Admin -> Plugins -> Add New -> Upload Plugin.
2. Activate **Bots Traffic Statistics** in WordPress Admin -> Plugins.
3. Review the widget on Dashboard (`wp-admin/index.php`).

## Changelog
### 1.0.5
- Added word-boundary matching for generic bot/crawl/spider tokens to reduce false positives.
- Added proxy/CDN-aware client IP resolution (`HTTP_CF_CONNECTING_IP`, `X-Forwarded-For`, fallback `REMOTE_ADDR`) with validation.
- Added duplicate-send guard for automatic daily email reports and displayed last sent / next scheduled timestamps.
- Escaped dashboard table titles with `esc_html`.

### 1.0.4
- Added a dismissible `notice-dismiss` button to dashboard notices.
- Cleaned `bts_notice` from the URL via `history.replaceState` after render so notices do not reappear on page reload.

## License
GPL v2 or later. See `LICENSE`.
