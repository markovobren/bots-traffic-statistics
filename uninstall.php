<?php
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

wp_clear_scheduled_hook('bts_daily_email_report_event');

$options = array(
    'bts_stat_start_date',
    'bts_auto_email_enabled',
    'bts_auto_email_time',
    'bts_report_email',
    'bts_stats_total',
    'bts_stats_current_day',
    'bts_stats_last_day',
    'bts_last_sent_day',
);

foreach ($options as $option) {
    delete_option($option);
}
