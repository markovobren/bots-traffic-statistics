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
- Manual **Refresh stats** action
- Manual report sending and scheduled daily email reports (configurable time, default `00:00`)
- Configurable report recipient email (defaults to WordPress `admin_email`)
- Full counter reset with `RESET` confirmation input
- Clean uninstall via `uninstall.php`

## Installation
1. Download `bots-traffic-statistics-1.0.3.zip` from the [Releases](https://github.com/markovobren/bots-traffic-statistics/releases) page and upload it in WordPress Admin -> Plugins -> Add New -> Upload Plugin.
2. Activate **Bots Traffic Statistics** in WordPress Admin -> Plugins.
3. Review the widget on Dashboard (`wp-admin/index.php`).

## License
GPL v2 or later. See `LICENSE`.
