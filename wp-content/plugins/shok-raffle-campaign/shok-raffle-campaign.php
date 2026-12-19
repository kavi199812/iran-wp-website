<?php
/**
 * Plugin Name:       کمپین و قرعه‌کشی فروشگاه شوک (Shok Store Raffle Campaign)
 * Description:       سیستم کامل کمپین خرید حضوری، ثبت آنلاین کارت‌های قرعه‌کشی (برنزی، نقره‌ای، طلایی)، جلوگیری از ثبت تکراری، پنل مدیریت، خروجی اکسل، مدیریت برندگان و اتصال به پنل پیامک ایرانی.
 * Version:           1.0.0
 * Author:            Ghasedak / Shok Store
 * Text Domain:       shok-raffle
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'SHOK_RAFFLE_VERSION', '1.0.0' );
define( 'SHOK_RAFFLE_DIR', plugin_dir_path( __FILE__ ) );
define( 'SHOK_RAFFLE_URL', plugin_dir_url( __FILE__ ) );

require_once SHOK_RAFFLE_DIR . 'includes/class-shok-db.php';
require_once SHOK_RAFFLE_DIR . 'includes/class-shok-sms.php';
require_once SHOK_RAFFLE_DIR . 'includes/class-shok-ajax.php';
require_once SHOK_RAFFLE_DIR . 'includes/class-shok-shortcodes.php';
require_once SHOK_RAFFLE_DIR . 'includes/class-shok-admin.php';
require_once SHOK_RAFFLE_DIR . 'includes/class-shok-db-migrator.php';

register_activation_hook( __FILE__, array( 'Shok_Raffle_DB', 'activate' ) );

add_action( 'plugins_loaded', function() {
    Shok_Raffle_DB::maybe_upgrade();
    Shok_Raffle_Ajax::init();
    Shok_Raffle_Shortcodes::init();
    if ( is_admin() ) {
        Shok_Raffle_Admin::init();
        Shok_DB_Migrator::init();
    }
} );

add_action( 'wp_enqueue_scripts', function() {
    wp_register_style(
        'shok-vazirmatn-font',
        'https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;700;800;900&display=swap',
        array(),
        null
    );
    wp_register_style(
        'shok-raffle-css',
        SHOK_RAFFLE_URL . 'assets/shok-raffle.css',
        array( 'shok-vazirmatn-font' ),
        SHOK_RAFFLE_VERSION
    );
    wp_register_script(
        'shok-raffle-js',
        SHOK_RAFFLE_URL . 'assets/shok-raffle.js',
        array(),
        SHOK_RAFFLE_VERSION,
        true
    );
    wp_localize_script( 'shok-raffle-js', 'ShokRaffle', array(
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce'   => wp_create_nonce( 'shok_raffle_nonce' ),
    ) );
} );

/**
 * Helper: Normalize Persian/Arabic digits to Latin digits.
 */
function shok_normalize_digits( $str ) {
    $persian = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
    $arabic  = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
    $latin   = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
    $str     = str_replace( $persian, $latin, (string) $str );
    $str     = str_replace( $arabic, $latin, $str );
    return trim( $str );
}

/**
 * Helper: Persian labels for categories and statuses.
 */
function shok_category_label( $cat ) {
    $map = array(
        'bronze' => 'برنزی',
        'silver' => 'نقره‌ای',
        'gold'   => 'طلایی',
    );
    return isset( $map[ $cat ] ) ? $map[ $cat ] : $cat;
}

function shok_status_label( $status ) {
    $map = array(
        'registered' => 'ثبت‌شده (واجد شرایط)',
        'verified'   => 'تأییدشده (واجد شرایط)',
        'invalid'    => 'نامعتبر',
        'winner'     => 'برنده شده 🎉',
    );
    return isset( $map[ $status ] ) ? $map[ $status ] : $status;
}

function shok_get_settings() {
    $defaults = array(
        'validation_mode'  => 'open', // 'open' or 'strict'
        'draw_date_text'   => 'اعلام از طریق پیامک و سایت فروشگاه شوک',
        'store_address'    => 'استان البرز، فردیس، فلکه پنجم، بیات غربی، جنب کوی گل‌ها، در مسیر امیران و شهرکتاب، فروشگاه شوک.',
        'store_map_url'    => 'https://maps.app.goo.gl/2wQGMsUnTreRCcyo6',
        'store_lat'        => '35.7099817',
        'store_lng'        => '50.9816503',
        'sms_gateway'      => 'test', // test | kavenegar | melipayamak | ippanel | smsir
        'sms_api_key'      => '',
        'sms_username'     => '',
        'sms_password'     => '',
        'sms_sender'       => '',
        'sms_tpl_register' => "سلام {name} عزیز\nکارت قرعه‌کشی {category} شما با شماره سریال {serial} در کمپین بزرگ فروشگاه شوک با موفقیت ثبت شد.\nزمان قرعه‌کشی: {draw_date}",
        'sms_tpl_draw'     => "سلام {name} عزیز\nیادآوری قرعه‌کشی کمپین بزرگ فروشگاه شوک:\nزمان برگزاری: {draw_date}\nشماره سریال کارت شما: {serial} ({category})\nبا آرزوی موفقیت برای شما!",
        'sms_tpl_winner'   => "تبریک {name} عزیز!\nکارت {category} شما با سریال {serial} برنده جایزه «{prize}» در کمپین بزرگ فروشگاه شوک شد.\nبرای دریافت جایزه با فروشگاه شوک تماس بگیرید.",
    );
    $saved = get_option( 'shok_raffle_settings', array() );
    if ( ! is_array( $saved ) ) {
        $saved = array();
    }
    return wp_parse_args( $saved, $defaults );
}
