<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Shok_Raffle_SMS {

    public static function render_template( $template, $vars = array() ) {
        foreach ( $vars as $k => $v ) {
            $template = str_replace( '{' . $k . '}', (string) $v, $template );
        }
        return $template;
    }

    public static function send( $mobile, $message, $type = 'registration' ) {
        global $wpdb;
        $settings = shok_get_settings();
        $gateway  = $settings['sms_gateway'];
        $mobile   = shok_normalize_digits( $mobile );

        $status        = 'logged_test';
        $response_text = 'Test mode active — SMS logged locally without external charge.';
        $ok            = true;

        if ( $gateway === 'kavenegar' && ! empty( $settings['sms_api_key'] ) ) {
            $url = sprintf( 'https://api.kavenegar.com/v1/%s/sms/send.json', rawurlencode( $settings['sms_api_key'] ) );
            $res = wp_remote_post( $url, array(
                'timeout' => 15,
                'body'    => array(
                    'receptor' => $mobile,
                    'sender'   => $settings['sms_sender'],
                    'message'  => $message,
                ),
            ) );
            list( $ok, $status, $response_text ) = self::parse_http_response( $res );
        } elseif ( $gateway === 'melipayamak' && ! empty( $settings['sms_username'] ) ) {
            $url = 'https://rest.payamak-panel.com/api/SendSMS/SendSMS';
            $res = wp_remote_post( $url, array(
                'timeout' => 15,
                'body'    => array(
                    'username' => $settings['sms_username'],
                    'password' => $settings['sms_password'],
                    'to'       => $mobile,
                    'from'     => $settings['sms_sender'],
                    'text'     => $message,
                    'isFlash'  => false,
                ),
            ) );
            list( $ok, $status, $response_text ) = self::parse_http_response( $res );
        } elseif ( $gateway === 'ippanel' && ! empty( $settings['sms_api_key'] ) ) {
            $url = 'https://api2.ippanel.com/api/v1/sms/send/webservice/single';
            $res = wp_remote_post( $url, array(
                'timeout' => 15,
                'headers' => array(
                    'apikey'       => $settings['sms_api_key'],
                    'Content-Type' => 'application/json',
                ),
                'body'    => wp_json_encode( array(
                    'recipient' => array( $mobile ),
                    'sender'    => $settings['sms_sender'],
                    'message'   => $message,
                ) ),
            ) );
            list( $ok, $status, $response_text ) = self::parse_http_response( $res );
        } elseif ( $gateway === 'smsir' && ! empty( $settings['sms_api_key'] ) ) {
            $url = 'https://api.sms.ir/v1/send/bulk';
            $res = wp_remote_post( $url, array(
                'timeout' => 15,
                'headers' => array(
                    'X-API-KEY'    => $settings['sms_api_key'],
                    'Content-Type' => 'application/json',
                    'Accept'       => 'application/json',
                ),
                'body'    => wp_json_encode( array(
                    'lineNumber'  => $settings['sms_sender'],
                    'messageText' => $message,
                    'mobiles'     => array( $mobile ),
                ) ),
            ) );
            list( $ok, $status, $response_text ) = self::parse_http_response( $res );
        } elseif ( $gateway !== 'test' ) {
            $ok            = false;
            $status        = 'failed';
            $response_text = 'تنظیمات درگاه پیامک (API Key / نام کاربری) کامل نیست.';
        }

        $wpdb->insert(
            Shok_Raffle_DB::table_sms_log(),
            array(
                'mobile'        => $mobile,
                'message'       => $message,
                'sms_type'      => $type,
                'gateway'       => $gateway,
                'status'        => $status,
                'response_text' => is_string( $response_text ) ? mb_substr( $response_text, 0, 1000 ) : '',
                'created_at'    => current_time( 'mysql' ),
            ),
            array( '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
        );

        return array(
            'ok'       => $ok,
            'status'   => $status,
            'gateway'  => $gateway,
            'response' => $response_text,
        );
    }

    private static function parse_http_response( $res ) {
        if ( is_wp_error( $res ) ) {
            return array( false, 'failed', $res->get_error_message() );
        }
        $code = wp_remote_retrieve_response_code( $res );
        $body = wp_remote_retrieve_body( $res );
        if ( $code >= 200 && $code < 300 ) {
            return array( true, 'sent', $body );
        }
        return array( false, 'failed', "HTTP {$code}: {$body}" );
    }

    public static function send_registration_confirmation( $entry ) {
        $settings = shok_get_settings();
        $msg      = self::render_template( $settings['sms_tpl_register'], array(
            'name'      => $entry['full_name'],
            'serial'    => $entry['card_serial'],
            'category'  => shok_category_label( $entry['card_category'] ),
            'draw_date' => $settings['draw_date_text'],
        ) );
        return self::send( $entry['mobile'], $msg, 'registration' );
    }

    public static function send_winner_notification( $entry ) {
        $settings = shok_get_settings();
        $msg      = self::render_template( $settings['sms_tpl_winner'], array(
            'name'     => $entry->full_name,
            'serial'   => $entry->card_serial,
            'category' => shok_category_label( $entry->card_category ),
            'prize'    => $entry->prize_awarded ? $entry->prize_awarded : 'جایزه ویژه کمپین',
        ) );
        return self::send( $entry->mobile, $msg, 'winner' );
    }
}
