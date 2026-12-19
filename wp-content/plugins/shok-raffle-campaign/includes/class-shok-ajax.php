<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Shok_Raffle_Ajax {

    public static function init() {
        add_action( 'wp_ajax_shok_register_card', array( __CLASS__, 'handle_register' ) );
        add_action( 'wp_ajax_nopriv_shok_register_card', array( __CLASS__, 'handle_register' ) );

        add_action( 'wp_ajax_shok_check_status', array( __CLASS__, 'handle_status' ) );
        add_action( 'wp_ajax_nopriv_shok_check_status', array( __CLASS__, 'handle_status' ) );
    }

    private static function client_ip() {
        return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
    }

    public static function handle_register() {
        check_ajax_referer( 'shok_raffle_nonce', 'nonce' );

        global $wpdb;
        $settings = shok_get_settings();
        $ip       = self::client_ip();

        $raw_serial = isset( $_POST['card_serial'] ) ? wp_unslash( $_POST['card_serial'] ) : '';
        $serial     = strtoupper( preg_replace( '/\s+/', '', shok_normalize_digits( sanitize_text_field( $raw_serial ) ) ) );
        $full_name  = isset( $_POST['full_name'] ) ? sanitize_text_field( wp_unslash( $_POST['full_name'] ) ) : '';
        $raw_mobile = isset( $_POST['mobile'] ) ? wp_unslash( $_POST['mobile'] ) : '';
        $mobile     = preg_replace( '/[^0-9]/', '', shok_normalize_digits( $raw_mobile ) );
        $category   = isset( $_POST['card_category'] ) ? sanitize_key( wp_unslash( $_POST['card_category'] ) ) : '';
        $consent    = ! empty( $_POST['consent'] ) && $_POST['consent'] === '1';

        // 1. Validate inputs
        if ( strlen( $serial ) < 4 || strlen( $serial ) > 40 || ! preg_match( '/^[A-Z0-9\-_]+$/', $serial ) ) {
            wp_send_json_error( array( 'message' => 'شماره سریال کارت نامعتبر است. لطفاً سریال روی کارت را دقیق (به انگلیسی و عدد) وارد کنید.' ), 400 );
        }
        if ( mb_strlen( trim( $full_name ) ) < 3 ) {
            wp_send_json_error( array( 'message' => 'لطفاً نام و نام خانوادگی خود را کامل وارد کنید.' ), 400 );
        }
        if ( ! preg_match( '/^09\d{9}$/', $mobile ) ) {
            wp_send_json_error( array( 'message' => 'شماره موبایل معتبر نیست. شماره باید ۱۱ رقم و با ۰۹ شروع شود (مثال: 09123456789).' ), 400 );
        }
        if ( ! in_array( $category, array( 'bronze', 'silver', 'gold' ), true ) ) {
            wp_send_json_error( array( 'message' => 'لطفاً نوع کارت قرعه‌کشی (برنزی، نقره‌ای یا طلایی) را انتخاب کنید.' ), 400 );
        }
        if ( ! $consent ) {
            wp_send_json_error( array( 'message' => 'برای ثبت کارت باید شرایط شرکت در قرعه‌کشی را بپذیرید.' ), 400 );
        }

        $t_entries = Shok_Raffle_DB::table_entries();
        $t_cards   = Shok_Raffle_DB::table_cards();

        // 2. Prevent duplicate serial registration
        $existing = $wpdb->get_row(
            $wpdb->prepare( "SELECT id, created_at FROM {$t_entries} WHERE card_serial = %s LIMIT 1", $serial )
        );
        if ( $existing ) {
            Shok_Raffle_DB::log_attempt( $serial, $category, $full_name, $mobile, 'duplicate', $ip );
            wp_send_json_error( array(
                'code'    => 'duplicate',
                'message' => 'این شماره سریال کارت قبلاً ثبت شده است! هر کارت قرعه‌کشی فقط یک بار قابل ثبت می‌باشد.',
            ), 409 );
        }

        // 3. Optional Strict Whitelist Validation
        if ( $settings['validation_mode'] === 'strict' ) {
            $pool_card = $wpdb->get_row(
                $wpdb->prepare( "SELECT * FROM {$t_cards} WHERE card_serial = %s LIMIT 1", $serial )
            );
            if ( ! $pool_card ) {
                Shok_Raffle_DB::log_attempt( $serial, $category, $full_name, $mobile, 'invalid_serial', $ip );
                wp_send_json_error( array(
                    'code'    => 'invalid_serial',
                    'message' => 'شماره سریال واردشده در لیست کارت‌های معتبر فروشگاه شوک یافت نشد. لطفاً سریال روی کارت را مجدداً بررسی کنید.',
                ), 404 );
            }
            if ( $pool_card->card_category !== $category ) {
                Shok_Raffle_DB::log_attempt( $serial, $category, $full_name, $mobile, 'wrong_category', $ip );
                wp_send_json_error( array(
                    'code'    => 'wrong_category',
                    'message' => sprintf(
                        'این شماره سریال مربوط به کارت «%s» است. لطفاً نوع کارت را صحیح انتخاب کنید.',
                        shok_category_label( $pool_card->card_category )
                    ),
                ), 400 );
            }
        }

        // 4. Save registration
        $now = current_time( 'mysql' );
        $inserted = $wpdb->insert(
            $t_entries,
            array(
                'card_serial'   => $serial,
                'card_category' => $category,
                'full_name'     => $full_name,
                'mobile'        => $mobile,
                'status'        => 'registered',
                'sms_sent'      => 0,
                'ip_address'    => $ip,
                'created_at'    => $now,
            ),
            array( '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
        );

        if ( ! $inserted ) {
            Shok_Raffle_DB::log_attempt( $serial, $category, $full_name, $mobile, 'duplicate', $ip );
            wp_send_json_error( array( 'message' => 'خطا در ثبت کارت (احتمال ثبت تکراری). لطفاً دوباره بررسی کنید.' ), 409 );
        }

        $entry_id = (int) $wpdb->insert_id;

        // Mark pool card used if present in whitelist
        $wpdb->update( $t_cards, array( 'is_used' => 1 ), array( 'card_serial' => $serial ), array( '%d' ), array( '%s' ) );

        // 5. Trigger Confirmation SMS
        $sms_res = Shok_Raffle_SMS::send_registration_confirmation( array(
            'full_name'     => $full_name,
            'card_serial'   => $serial,
            'card_category' => $category,
            'mobile'        => $mobile,
        ) );
        if ( ! empty( $sms_res['ok'] ) ) {
            $wpdb->update( $t_entries, array( 'sms_sent' => 1 ), array( 'id' => $entry_id ), array( '%d' ), array( '%d' ) );
        }

        wp_send_json_success( array(
            'message'       => 'کارت قرعه‌کشی شما با موفقیت ثبت شد و پیامک تأیید به شماره موبایل شما ارسال گردید.',
            'entry_id'      => $entry_id,
            'card_serial'   => $serial,
            'card_category' => $category,
            'category_fa'   => shok_category_label( $category ),
            'full_name'     => $full_name,
            'mobile'        => $mobile,
            'draw_date'     => $settings['draw_date_text'],
            'sms_status'    => $sms_res['status'],
            'registered_at' => $now,
        ) );
    }

    public static function handle_status() {
        check_ajax_referer( 'shok_raffle_nonce', 'nonce' );

        global $wpdb;
        $raw_query = isset( $_POST['query'] ) ? wp_unslash( $_POST['query'] ) : '';
        $q         = strtoupper( preg_replace( '/\s+/', '', shok_normalize_digits( sanitize_text_field( $raw_query ) ) ) );

        if ( strlen( $q ) < 4 ) {
            wp_send_json_error( array( 'message' => 'لطفاً شماره سریال کارت یا شماره موبایل ۱۱ رقمی خود را وارد کنید.' ), 400 );
        }

        $t_entries = Shok_Raffle_DB::table_entries();
        if ( preg_match( '/^09\d{9}$/', $q ) ) {
            $rows = $wpdb->get_results(
                $wpdb->prepare( "SELECT * FROM {$t_entries} WHERE mobile = %s ORDER BY id DESC LIMIT 20", $q )
            );
        } else {
            $rows = $wpdb->get_results(
                $wpdb->prepare( "SELECT * FROM {$t_entries} WHERE card_serial = %s LIMIT 1", $q )
            );
        }

        if ( empty( $rows ) ) {
            wp_send_json_error( array( 'message' => 'هیچ کارتی با این شماره سریال یا شماره موبایل ثبت نشده است.' ), 404 );
        }

        $items = array();
        foreach ( $rows as $r ) {
            $masked_mobile = substr( $r->mobile, 0, 4 ) . '***' . substr( $r->mobile, -4 );
            $items[] = array(
                'card_serial'   => $r->card_serial,
                'card_category' => $r->card_category,
                'category_fa'   => shok_category_label( $r->card_category ),
                'full_name'     => $r->full_name,
                'mobile_masked' => $masked_mobile,
                'status'        => $r->status,
                'status_fa'     => shok_status_label( $r->status ),
                'prize_awarded' => ( $r->status === 'winner' ) ? $r->prize_awarded : '',
                'created_at'    => $r->created_at,
            );
        }

        wp_send_json_success( array( 'items' => $items ) );
    }
}
