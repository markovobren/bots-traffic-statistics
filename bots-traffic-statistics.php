<?php
/**
 * Plugin Name:       Bots Traffic Statistics
 * Plugin URI:        https://github.com/markovobren/bots-traffic-statistics
 * Description:       Tracks search engine bots, AI crawlers, and other bots in WordPress with daily (midnight-to-midnight) and cumulative reports.
 * Version:           1.0.5
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Obren Markov
 * Author URI:        https://sitedevelopment4you.com/
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bots-traffic-statistics
 * Domain Path:       /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

final class Bots_Traffic_Statistics {

    const CRON_HOOK = 'bts_daily_email_report_event';

    const OPTION_START_DATE      = 'bts_stat_start_date';
    const OPTION_AUTO_EMAIL      = 'bts_auto_email_enabled';
    const OPTION_EMAIL_TIME      = 'bts_auto_email_time';
    const OPTION_REPORT_EMAIL    = 'bts_report_email';
    const OPTION_TOTAL_STATS     = 'bts_stats_total';
    const OPTION_CURRENT_DAY     = 'bts_stats_current_day';
    const OPTION_LAST_DAY_STATS  = 'bts_stats_last_day';
    const OPTION_LAST_SENT_DAY   = 'bts_last_sent_day';

    const CATEGORIES = array(
        'search' => 'Search engine bots',
        'ai'     => 'AI bots',
        'other'  => 'Other bots',
    );

    public static function init() {
        register_activation_hook(__FILE__, array(__CLASS__, 'activate'));
        register_deactivation_hook(__FILE__, array(__CLASS__, 'deactivate'));

        add_action('init', array(__CLASS__, 'maybe_rollover_day'), 5);
        add_action('init', array(__CLASS__, 'ensure_schedule'), 20);

        add_action(self::CRON_HOOK, array(__CLASS__, 'automatic_report'));
        add_action('template_redirect', array(__CLASS__, 'track_bot_pageview'), 1);

        add_action('wp_dashboard_setup', array(__CLASS__, 'register_dashboard_widget'));
        add_action('admin_post_bts_settings', array(__CLASS__, 'handle_settings'));
    }

    public static function activate() {
        if (!get_option(self::OPTION_START_DATE)) {
            update_option(self::OPTION_START_DATE, current_time('mysql'), false);
        }

        if (get_option(self::OPTION_AUTO_EMAIL, null) === null) {
            update_option(self::OPTION_AUTO_EMAIL, 1, false);
        }

        if (!get_option(self::OPTION_EMAIL_TIME)) {
            update_option(self::OPTION_EMAIL_TIME, '00:00', false);
        }

        if (!is_array(get_option(self::OPTION_TOTAL_STATS, null))) {
            update_option(self::OPTION_TOTAL_STATS, self::empty_counts(), false);
        }

        $today   = self::server_date_key();
        $current = get_option(self::OPTION_CURRENT_DAY, null);
        if (!is_array($current) || empty($current['date'])) {
            update_option(self::OPTION_CURRENT_DAY, array(
                'date'   => $today,
                'counts' => self::empty_counts(),
            ), false);
        }

        self::reschedule_cron();
    }

    public static function deactivate() {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    private static function empty_counts() {
        $counts = array();
        foreach (array_keys(self::CATEGORIES) as $cat) {
            $counts[$cat] = array(
                'sessions' => 0,
                'pv'       => 0,
            );
        }
        return $counts;
    }

    private static function server_timezone() {
        if (function_exists('wp_timezone')) {
            return wp_timezone();
        }
        $tz_string = get_option('timezone_string');
        if ($tz_string) {
            return new DateTimeZone($tz_string);
        }
        $offset = (float) get_option('gmt_offset', 0);
        $hours  = (int) $offset;
        $mins   = (int) round(($offset - $hours) * 60);
        $sign   = $offset >= 0 ? '+' : '-';
        return new DateTimeZone(sprintf('%s%02d:%02d', $sign, abs($hours), abs($mins)));
    }

    private static function server_date_key($timestamp = null) {
        $tz = self::server_timezone();
        $dt = new DateTimeImmutable('@' . ($timestamp ?? time()));
        return $dt->setTimezone($tz)->format('Y-m-d');
    }

    private static function next_timestamp_for_time($hhmm) {
        $tz  = self::server_timezone();
        $now = new DateTimeImmutable('now', $tz);

        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', (string) $hhmm, $m)) {
            $hhmm = '00:00';
            preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $m);
        }

        $target = $now->setTime((int) $m[1], (int) $m[2], 0);
        if ($target <= $now) {
            $target = $target->modify('+1 day');
        }

        return $target->getTimestamp();
    }

    public static function ensure_schedule() {
        $enabled = (bool) get_option(self::OPTION_AUTO_EMAIL, 1);
        if (!$enabled) {
            if (wp_next_scheduled(self::CRON_HOOK)) {
                wp_clear_scheduled_hook(self::CRON_HOOK);
            }
            return;
        }

        if (!wp_next_scheduled(self::CRON_HOOK)) {
            $time = get_option(self::OPTION_EMAIL_TIME, '00:00');
            wp_schedule_event(self::next_timestamp_for_time($time), 'daily', self::CRON_HOOK);
        }
    }

    private static function reschedule_cron() {
        wp_clear_scheduled_hook(self::CRON_HOOK);

        if (!(bool) get_option(self::OPTION_AUTO_EMAIL, 1)) {
            return;
        }

        $time = get_option(self::OPTION_EMAIL_TIME, '00:00');
        wp_schedule_event(self::next_timestamp_for_time($time), 'daily', self::CRON_HOOK);
    }

    public static function maybe_rollover_day() {
        $today   = self::server_date_key();
        $current = get_option(self::OPTION_CURRENT_DAY, null);

        if (!is_array($current) || empty($current['date'])) {
            update_option(self::OPTION_CURRENT_DAY, array(
                'date'   => $today,
                'counts' => self::empty_counts(),
            ), false);
            return;
        }

        if ($current['date'] !== $today) {
            update_option(self::OPTION_LAST_DAY_STATS, array(
                'date'   => $current['date'],
                'counts' => isset($current['counts']) && is_array($current['counts'])
                    ? $current['counts']
                    : self::empty_counts(),
            ), false);

            update_option(self::OPTION_CURRENT_DAY, array(
                'date'   => $today,
                'counts' => self::empty_counts(),
            ), false);
        }
    }

    private static function matches_any_token($ua, array $tokens) {
        foreach ($tokens as $token) {
            if (strpos($ua, $token) !== false) {
                return true;
            }
        }
        return false;
    }

    private static function classify_bot() {
        $ua = strtolower(
            isset($_SERVER['HTTP_USER_AGENT'])
                ? wp_unslash($_SERVER['HTTP_USER_AGENT'])
                : ''
        );

        if ($ua === '') {
            return 'other';
        }

        $ai_tokens = array(
            'gptbot',
            'chatgpt-user',
            'oai-searchbot',
            'claudebot',
            'claude-user',
            'claude-searchbot',
            'anthropic-ai',
            'perplexitybot',
            'perplexity-user',
            'google-extended',
            'googleother',
            'google-cloudvertexbot',
            'bytespider',
            'amazonbot',
            'applebot-extended',
            'meta-externalagent',
            'meta-externalfetcher',
            'cohere-ai',
            'cohere-training-data-crawler',
            'ai2bot',
            'allenai',
            'diffbot',
            'timpibot',
            'omgili',
            'img2dataset',
            'ccbot',
            'duckassistbot',
            'youbot',
            'petalbot',
            'kagibot',
            'mistralai-user',
            'cursor',
            'genspark',
            'manus',
        );

        if (self::matches_any_token($ua, $ai_tokens)) {
            return 'ai';
        }

        $search_tokens = array(
            'googlebot',
            'storebot-google',
            'google-inspectiontool',
            'bingbot',
            'bingpreview',
            'yandexbot',
            'duckduckbot',
            'baiduspider',
            'slurp',
            'applebot',
            'naverbot',
            'seznambot',
            'sogou',
            'qwantify',
            'mojeekbot',
        );

        if (self::matches_any_token($ua, $search_tokens)) {
            return 'search';
        }

        $other_exact_tokens = array(
            'mediapartners',
            'lighthouse',
            'facebookexternalhit',
            'facebookbot',
            'whatsapp',
            'twitterbot',
            'telegrambot',
            'linkedinbot',
            'discordbot',
            'slackbot',
            'headlesschrome',
            'puppeteer',
            'playwright',
            'selenium',
            'ahrefsbot',
            'semrushbot',
            'mj12bot',
            'dotbot',
            'python-requests',
            'python-urllib',
            'curl/',
            'wget/',
            'go-http-client',
            'axios/',
            'node-fetch',
            'httpclient',
        );

        if (self::matches_any_token($ua, $other_exact_tokens)) {
            return 'other';
        }

        if (preg_match('/(?:^|[^a-z0-9])(bot|bots|crawl|crawler|crawling|spider|spiders)(?:[^a-z0-9]|$)/', $ua)) {
            return 'other';
        }

        return null;
    }

    private static function client_ip() {
        $candidates = array();

        if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
            $candidates[] = wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP']);
        }

        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $parts        = explode(',', (string) wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
            $candidates[] = trim($parts[0]);
        }

        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $candidates[] = wp_unslash($_SERVER['REMOTE_ADDR']);
        }

        foreach ($candidates as $raw_ip) {
            $ip = sanitize_text_field($raw_ip);
            if (filter_var($ip, FILTER_VALIDATE_IP) !== false) {
                return $ip;
            }
        }

        return '';
    }

    public static function track_bot_pageview() {
        if (
            is_admin()
            || wp_doing_ajax()
            || wp_doing_cron()
            || is_feed()
            || is_robots()
            || is_trackback()
            || current_user_can('manage_options')
            || !isset($_SERVER['REQUEST_METHOD'])
            || $_SERVER['REQUEST_METHOD'] !== 'GET'
        ) {
            return;
        }

        $category = self::classify_bot();
        if ($category === null) {
            return;
        }

        self::maybe_rollover_day();

        if (!get_option(self::OPTION_START_DATE)) {
            update_option(self::OPTION_START_DATE, current_time('mysql'), false);
        }

        $ua = isset($_SERVER['HTTP_USER_AGENT'])
            ? wp_unslash($_SERVER['HTTP_USER_AGENT'])
            : '';

        $remote_addr = self::client_ip();

        $session_key    = 'bts_sess_' . hash('sha256', $category . '|' . $remote_addr . '|' . $ua);
        $is_new_session = (get_transient($session_key) === false);

        if ($is_new_session) {
            set_transient($session_key, 1, 30 * MINUTE_IN_SECONDS);
        }

        $total = get_option(self::OPTION_TOTAL_STATS, self::empty_counts());
        if (!is_array($total)) {
            $total = self::empty_counts();
        }

        $current = get_option(self::OPTION_CURRENT_DAY, array(
            'date'   => self::server_date_key(),
            'counts' => self::empty_counts(),
        ));

        $total[$category]['pv']              = (int) ($total[$category]['pv'] ?? 0) + 1;
        $current['counts'][$category]['pv'] = (int) ($current['counts'][$category]['pv'] ?? 0) + 1;

        if ($is_new_session) {
            $total[$category]['sessions']              = (int) ($total[$category]['sessions'] ?? 0) + 1;
            $current['counts'][$category]['sessions'] = (int) ($current['counts'][$category]['sessions'] ?? 0) + 1;
        }

        update_option(self::OPTION_TOTAL_STATS, $total, false);
        update_option(self::OPTION_CURRENT_DAY, $current, false);
    }

    private static function report_recipient() {
        $custom = (string) get_option(self::OPTION_REPORT_EMAIL, '');
        if ($custom !== '' && is_email($custom)) {
            return $custom;
        }

        return (string) get_option('admin_email');
    }

    private static function get_last_completed_day_payload() {
        self::maybe_rollover_day();
        $today = self::server_date_key();
        $last  = get_option(self::OPTION_LAST_DAY_STATS, null);

        if (is_array($last) && !empty($last['date']) && $last['date'] !== $today) {
            return array(
                'date'   => $last['date'],
                'counts' => isset($last['counts']) && is_array($last['counts'])
                    ? $last['counts']
                    : self::empty_counts(),
            );
        }

        $current = get_option(self::OPTION_CURRENT_DAY, array(
            'date'   => $today,
            'counts' => self::empty_counts(),
        ));

        return array(
            'date'   => $current['date'] . ' (in progress)',
            'counts' => isset($current['counts']) && is_array($current['counts'])
                ? $current['counts']
                : self::empty_counts(),
        );
    }

    private static function format_counts_lines($counts) {
        $lines  = array();
        $sum_s  = 0;
        $sum_pv = 0;

        foreach (self::CATEGORIES as $key => $label) {
            $s       = (int) ($counts[$key]['sessions'] ?? 0);
            $pv      = (int) ($counts[$key]['pv'] ?? 0);
            $sum_s  += $s;
            $sum_pv += $pv;
            $lines[] = sprintf('  - %s: %d sessions, %d pageviews', $label, $s, $pv);
        }

        $lines[] = sprintf('  - Total bots: %d sessions, %d pageviews', $sum_s, $sum_pv);

        return implode("\n", $lines);
    }

    private static function send_report_email($mode = 'manual') {
        $start_date = get_option(self::OPTION_START_DATE) ?: 'Not recorded';
        $sent_at    = wp_date('Y-m-d H:i:s T', time(), self::server_timezone());
        $recipient  = self::report_recipient();
        $total      = get_option(self::OPTION_TOTAL_STATS, self::empty_counts());
        $current    = get_option(self::OPTION_CURRENT_DAY, array(
            'date'   => self::server_date_key(),
            'counts' => self::empty_counts(),
        ));
        $last_day   = self::get_last_completed_day_payload();

        $body  = "Bots Traffic Report - " . get_bloginfo('name') . "\n";
        $body .= "Report type: " . ($mode === 'auto' ? 'Automatic daily report' : 'Manual report') . "\n";
        $body .= "Tracking started: " . $start_date . "\n";
        $body .= "Sent at: " . $sent_at . "\n\n";

        $body .= "FROM MIDNIGHT TO NOW (" . ($current['date'] ?? self::server_date_key()) . ", server time)\n";
        $body .= self::format_counts_lines($current['counts'] ?? self::empty_counts()) . "\n\n";

        $body .= "PREVIOUS DAY (" . $last_day['date'] . ", server midnight-to-midnight)\n";
        $body .= self::format_counts_lines($last_day['counts']) . "\n\n";

        $body .= "CUMULATIVE RECORDS (from start to now)\n";
        $body .= self::format_counts_lines($total) . "\n";

        $sent = wp_mail(
            $recipient,
            'Bots Traffic Report - ' . get_bloginfo('name'),
            $body
        );

        if ($sent) {
            update_option(self::OPTION_LAST_SENT_DAY, self::server_date_key(), false);
        }

        return $sent;
    }

    public static function automatic_report() {
        if (!(bool) get_option(self::OPTION_AUTO_EMAIL, 1)) {
            return;
        }

        $today    = self::server_date_key();
        $last_day = (string) get_option(self::OPTION_LAST_SENT_DAY, '');
        if ($last_day === $today) {
            return;
        }

        self::send_report_email('auto');
    }

    public static function register_dashboard_widget() {
        if (!current_user_can('manage_options')) {
            return;
        }

        wp_add_dashboard_widget(
            'bts_dashboard_widget',
            'Bots Traffic Statistics',
            array(__CLASS__, 'render_dashboard_widget')
        );
    }

    public static function render_dashboard_widget() {
        if (!current_user_can('manage_options')) {
            return;
        }

        self::maybe_rollover_day();

        $start_date   = get_option(self::OPTION_START_DATE) ?: 'Not recorded';
        $last_sent    = (string) get_option(self::OPTION_LAST_SENT_DAY, '') ?: 'Never';
        $next_cron    = wp_next_scheduled(self::CRON_HOOK);
        $next_label   = $next_cron ? wp_date('Y-m-d H:i T', $next_cron, self::server_timezone()) : 'Disabled';
        $auto_email   = (bool) get_option(self::OPTION_AUTO_EMAIL, 1);
        $email_time   = (string) get_option(self::OPTION_EMAIL_TIME, '00:00');
        $admin_email  = (string) get_option('admin_email');
        $report_email = (string) get_option(self::OPTION_REPORT_EMAIL, '');
        $active_email = self::report_recipient();
        $total        = get_option(self::OPTION_TOTAL_STATS, self::empty_counts());
        $current      = get_option(self::OPTION_CURRENT_DAY, array(
            'date'   => self::server_date_key(),
            'counts' => self::empty_counts(),
        ));
        $last_day     = self::get_last_completed_day_payload();

        if (isset($_GET['bts_notice'])) {
            $notice = sanitize_key(wp_unslash($_GET['bts_notice']));
            $map = array(
                'refreshed'       => array('notice-info', 'Statistics refreshed.'),
                'sent'            => array('notice-success', 'Report email sent.'),
                'failed'          => array('notice-error', 'Could not send report email.'),
                'saved'           => array('notice-success', 'Email settings saved.'),
                'invalid_email'   => array('notice-error', 'Invalid report email address; previous setting kept.'),
                'reset_done'      => array('notice-success', 'All bot counters have been reset.'),
                'reset_cancelled' => array('notice-warning', 'Reset cancelled: type RESET to confirm.'),
            );
            if (isset($map[$notice])) {
                printf(
                    '<div id="bts-admin-notice" class="notice %s inline is-dismissible"><p>%s</p><button type="button" class="notice-dismiss" aria-label="Dismiss this notice"><span class="screen-reader-text">Dismiss this notice.</span></button></div>',
                    esc_attr($map[$notice][0]),
                    esc_html($map[$notice][1])
                );
                echo '<script>(function(){if(window.history&&window.history.replaceState){var u=new URL(window.location.href);u.searchParams.delete("bts_notice");window.history.replaceState({},document.title,u.toString());}var el=document.getElementById("bts-admin-notice");if(el){var btn=el.querySelector(".notice-dismiss");if(btn){btn.addEventListener("click",function(){el.remove();});}}})();</script>';
            }
        }

        echo '<p><strong>Tracking started:</strong> ' . esc_html($start_date) . '</p>';
        echo '<p><strong>Server timezone:</strong> ' . esc_html(self::server_timezone()->getName()) . '</p>';
        echo '<p><strong>Last report sent:</strong> ' . esc_html($last_sent) . ' &middot; <strong>Next scheduled:</strong> ' . esc_html($next_label) . '</p>';

        self::render_stats_table(
            'Midnight to now (' . $current['date'] . ', server time)',
            $current['counts']
        );

        self::render_stats_table(
            'Previous day (' . $last_day['date'] . ', midnight to midnight)',
            $last_day['counts']
        );

        self::render_stats_table(
            'Cumulative records (since start)',
            $total
        );

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('bts_settings_action');
        echo '<input type="hidden" name="action" value="bts_settings">';

        echo '<p><button type="submit" class="button" name="task" value="refresh">Refresh stats</button></p>';

        echo '<hr><h4>Email Reports & Reset</h4>';

        echo '<p><label>';
        echo '<input type="checkbox" name="auto_email" value="1" ' . checked($auto_email, true, false) . '> ';
        echo 'Enable automatic daily email reports';
        echo '</label></p>';

        echo '<p><label for="bts_email_time">Daily send time (server time): </label>';
        echo '<input type="time" id="bts_email_time" name="email_time" value="' . esc_attr($email_time) . '">';
        echo '</p>';

        echo '<p><label for="bts_report_email">Report email address: </label><br>';
        echo '<input type="email" id="bts_report_email" name="report_email" value="' . esc_attr($report_email) . '" placeholder="' . esc_attr($admin_email) . '" class="regular-text"><br>';
        echo '<span class="description">Leave empty to use the current admin email (' . esc_html($admin_email) . '). Active recipient: ' . esc_html($active_email) . '</span>';
        echo '</p>';

        echo '<p>';
        echo '<button type="submit" class="button button-primary" name="task" value="save">Save settings</button> ';
        echo '<button type="submit" class="button" name="task" value="send_now">Send report now</button>';
        echo '</p>';

        echo '<hr>';
        echo '<p><label for="bts_confirm_reset">Type <strong>RESET</strong> to confirm wiping all counters:</label><br>';
        echo '<input type="text" id="bts_confirm_reset" name="confirm_reset" placeholder="RESET" autocomplete="off"> ';
        echo '<button type="submit" class="button" name="task" value="reset" onclick="return confirm(\'Reset ALL daily and cumulative bot counters?\');">Reset counters</button>';
        echo '</p>';

        echo '</form>';
    }

    private static function render_stats_table($title, $counts) {
        echo '<h4>' . esc_html($title) . '</h4>';
        echo '<table class="widefat striped" style="margin-bottom:12px;">';
        echo '<thead><tr><th>Bot category</th><th>Sessions</th><th>Pageviews</th></tr></thead><tbody>';

        $sum_s  = 0;
        $sum_pv = 0;

        foreach (self::CATEGORIES as $key => $label) {
            $s       = (int) ($counts[$key]['sessions'] ?? 0);
            $pv      = (int) ($counts[$key]['pv'] ?? 0);
            $sum_s  += $s;
            $sum_pv += $pv;

            echo '<tr>';
            echo '<td>' . esc_html($label) . '</td>';
            echo '<td>' . esc_html(number_format_i18n($s)) . '</td>';
            echo '<td>' . esc_html(number_format_i18n($pv)) . '</td>';
            echo '</tr>';
        }

        echo '<tr>';
        echo '<td><strong>Total</strong></td>';
        echo '<td><strong>' . esc_html(number_format_i18n($sum_s)) . '</strong></td>';
        echo '<td><strong>' . esc_html(number_format_i18n($sum_pv)) . '</strong></td>';
        echo '</tr>';

        echo '</tbody></table>';
    }

    public static function handle_settings() {
        if (!current_user_can('manage_options')) {
            wp_die('Access denied.');
        }

        check_admin_referer('bts_settings_action');

        $task     = isset($_POST['task']) ? sanitize_key(wp_unslash($_POST['task'])) : '';
        $redirect = admin_url('index.php');
        $notice   = 'saved';

        if ($task === 'refresh') {
            self::maybe_rollover_day();
            self::ensure_schedule();
            $notice = 'refreshed';
        } elseif ($task === 'save') {
            $enabled  = isset($_POST['auto_email']) ? 1 : 0;
            $raw_time = isset($_POST['email_time']) ? sanitize_text_field(wp_unslash($_POST['email_time'])) : '00:00';
            if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $raw_time)) {
                $raw_time = '00:00';
            }

            $raw_email = isset($_POST['report_email']) ? sanitize_email(wp_unslash($_POST['report_email'])) : '';
            $email_ok  = true;

            if ($raw_email === '') {
                delete_option(self::OPTION_REPORT_EMAIL);
            } elseif (is_email($raw_email)) {
                update_option(self::OPTION_REPORT_EMAIL, $raw_email, false);
            } else {
                $email_ok = false;
            }

            update_option(self::OPTION_AUTO_EMAIL, $enabled, false);
            update_option(self::OPTION_EMAIL_TIME, $raw_time, false);
            self::reschedule_cron();

            $notice = $email_ok ? 'saved' : 'invalid_email';
        } elseif ($task === 'send_now') {
            $notice = self::send_report_email('manual') ? 'sent' : 'failed';
        } elseif ($task === 'reset') {
            $confirm = isset($_POST['confirm_reset']) ? trim(wp_unslash($_POST['confirm_reset'])) : '';
            if ($confirm !== 'RESET') {
                $notice = 'reset_cancelled';
            } else {
                $today = self::server_date_key();
                update_option(self::OPTION_TOTAL_STATS, self::empty_counts(), false);
                update_option(self::OPTION_CURRENT_DAY, array(
                    'date'   => $today,
                    'counts' => self::empty_counts(),
                ), false);
                delete_option(self::OPTION_LAST_DAY_STATS);
                update_option(self::OPTION_START_DATE, current_time('mysql'), false);
                $notice = 'reset_done';
            }
        }

        wp_safe_redirect(add_query_arg('bts_notice', $notice, $redirect));
        exit;
    }
}

Bots_Traffic_Statistics::init();
