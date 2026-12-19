<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Shok_Raffle_DB {

    const DB_VERSION = '1.0.0';

    public static function table_cards() {
        global $wpdb;
        return $wpdb->prefix . 'shok_raffle_cards';
    }

    public static function table_entries() {
        global $wpdb;
        return $wpdb->prefix . 'shok_raffle_entries';
    }

    public static function table_attempts() {
        global $wpdb;
        return $wpdb->prefix . 'shok_raffle_attempts';
    }

    public static function table_sms_log() {
        global $wpdb;
        return $wpdb->prefix . 'shok_raffle_sms_log';
    }

    public static function activate() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();

        $t_cards    = self::table_cards();
        $t_entries  = self::table_entries();
        $t_attempts = self::table_attempts();
        $t_sms      = self::table_sms_log();

        $sql_cards = "CREATE TABLE {$t_cards} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            card_serial VARCHAR(64) NOT NULL,
            card_category VARCHAR(20) NOT NULL DEFAULT 'bronze',
            is_used TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_card_serial (card_serial),
            KEY idx_category (card_category),
            KEY idx_used (is_used)
        ) {$charset};";

        $sql_entries = "CREATE TABLE {$t_entries} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            card_serial VARCHAR(64) NOT NULL,
            card_category VARCHAR(20) NOT NULL DEFAULT 'bronze',
            full_name VARCHAR(150) NOT NULL,
            mobile VARCHAR(20) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'registered',
            prize_awarded VARCHAR(255) NOT NULL DEFAULT '',
            draw_round VARCHAR(100) NOT NULL DEFAULT '',
            is_published TINYINT(1) NOT NULL DEFAULT 0,
            sms_sent TINYINT(1) NOT NULL DEFAULT 0,
            ip_address VARCHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY uniq_entry_serial (card_serial),
            KEY idx_mobile (mobile),
            KEY idx_category (card_category),
            KEY idx_status (status),
            KEY idx_published (is_published)
        ) {$charset};";

        $sql_attempts = "CREATE TABLE {$t_attempts} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            card_serial VARCHAR(64) NOT NULL,
            card_category VARCHAR(20) NOT NULL DEFAULT '',
            full_name VARCHAR(150) NOT NULL DEFAULT '',
            mobile VARCHAR(20) NOT NULL DEFAULT '',
            reason VARCHAR(40) NOT NULL,
            ip_address VARCHAR(64) NOT NULL DEFAULT '',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_serial (card_serial),
            KEY idx_reason (reason)
        ) {$charset};";

        $sql_sms = "CREATE TABLE {$t_sms} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            mobile VARCHAR(20) NOT NULL,
            message TEXT NOT NULL,
            sms_type VARCHAR(30) NOT NULL DEFAULT 'registration',
            gateway VARCHAR(30) NOT NULL DEFAULT 'test',
            status VARCHAR(30) NOT NULL DEFAULT 'logged_test',
            response_text TEXT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_mobile (mobile),
            KEY idx_type (sms_type)
        ) {$charset};";

        dbDelta( $sql_cards );
        dbDelta( $sql_entries );
        dbDelta( $sql_attempts );
        dbDelta( $sql_sms );

        update_option( 'shok_raffle_db_version', self::DB_VERSION );
    }

    public static function maybe_upgrade() {
        if ( get_option( 'shok_raffle_db_version' ) !== self::DB_VERSION ) {
            self::activate();
        }
    }

    public static function log_attempt( $serial, $category, $name, $mobile, $reason, $ip = '' ) {
        global $wpdb;
        $wpdb->insert(
            self::table_attempts(),
            array(
                'card_serial'   => $serial,
                'card_category' => $category,
                'full_name'     => $name,
                'mobile'        => $mobile,
                'reason'        => $reason,
                'ip_address'    => $ip,
                'created_at'    => current_time( 'mysql' ),
            ),
            array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
        );
    }

    public static function generate_batch_cards( $category, $count = 100, $prefix = '' ) {
        global $wpdb;
        $valid_cats = array( 'bronze', 'silver', 'gold' );
        if ( ! in_array( $category, $valid_cats, true ) ) {
            return 0;
        }
        $count = max( 1, min( 1000, intval( $count ) ) );
        if ( empty( $prefix ) ) {
            $prefix = 'SHOK-' . strtoupper( substr( $category, 0, 1 ) ) . '-';
        }
        $prefix = strtoupper( sanitize_text_field( $prefix ) );

        $t_cards = self::table_cards();
        $inserted = 0;
        $existing_count = (int) $wpdb->get_var(
            $wpdb->prepare( "SELECT COUNT(*) FROM {$t_cards} WHERE card_category = %s", $category )
        );

        for ( $i = 1; $i <= $count; $i++ ) {
            $num    = $existing_count + $i;
            $rand   = strtoupper( substr( md5( wp_generate_password( 12, false ) . $num ), 0, 4 ) );
            $serial = sprintf( '%s%04d-%s', $prefix, $num, $rand );
            $ok = $wpdb->query(
                $wpdb->prepare(
                    "INSERT IGNORE INTO {$t_cards} (card_serial, card_category, is_used, created_at) VALUES (%s, %s, 0, %s)",
                    $serial,
                    $category,
                    current_time( 'mysql' )
                )
            );
            if ( $ok ) {
                $inserted++;
            }
        }
        return $inserted;
    }

    public static function get_stats() {
        global $wpdb;
        $t_entries  = self::table_entries();
        $t_cards    = self::table_cards();
        $t_attempts = self::table_attempts();

        return array(
            'total_entries' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_entries}" ),
            'eligible'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_entries} WHERE status IN ('registered','verified')" ),
            'bronze'        => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_entries} WHERE card_category = 'bronze' AND status != 'invalid'" ),
            'silver'        => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_entries} WHERE card_category = 'silver' AND status != 'invalid'" ),
            'gold'          => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_entries} WHERE card_category = 'gold' AND status != 'invalid'" ),
            'winners'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_entries} WHERE status = 'winner'" ),
            'published_win' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_entries} WHERE status = 'winner' AND is_published = 1" ),
            'pool_total'    => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_cards}" ),
            'pool_used'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_cards} WHERE is_used = 1" ),
            'blocked'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$t_attempts}" ),
        );
    }

    public static function get_published_winners() {
        global $wpdb;
        $t_entries = self::table_entries();
        return $wpdb->get_results(
            "SELECT * FROM {$t_entries} WHERE status = 'winner' AND is_published = 1 ORDER BY FIELD(card_category,'gold','silver','bronze'), id DESC"
        );
    }
}
