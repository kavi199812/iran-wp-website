<?php
/**
 * Built-in Database Migration Tool (Local <-> Hostinger Live)
 * - Serialization-safe & Elementor JSON-safe URL search-and-replace
 * - Table prefix auto-mapping (e.g. wp_ <-> custom Hostinger prefix)
 * - 3 Modes: Design & Content (safe for live), Full DB, Custom Tables
 * - Automatic Pre-Import Rollback Snapshot (stored in .htaccess-protected folder)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Shok_DB_Migrator {

    const SNAPSHOT_VERSION = '1.0';

    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
        add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
    }

    public static function register_menu() {
        add_submenu_page(
            'shok-raffle',
            'مهاجرت و همگام‌سازی دیتابیس',
            '🔄 مهاجرت دیتابیس',
            'manage_options',
            'shok-db-migrator',
            array( __CLASS__, 'render_page' )
        );
        add_management_page(
            'مهاجرت دیتابیس (قاصدک / شوک)',
            '🔄 مهاجرت دیتابیس',
            'manage_options',
            'shok-db-migrator-tools',
            array( __CLASS__, 'render_page' )
        );
    }

    /**
     * Protected backup directory for automatic pre-import rollbacks.
     */
    public static function backup_dir() {
        $dir = WP_CONTENT_DIR . '/shok-db-backups';
        if ( ! is_dir( $dir ) ) {
            wp_mkdir_p( $dir );
        }
        $ht = $dir . '/.htaccess';
        if ( ! file_exists( $ht ) ) {
            file_put_contents( $ht, "Order allow,deny\nDeny from all\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n" );
        }
        $idx = $dir . '/index.php';
        if ( ! file_exists( $idx ) ) {
            file_put_contents( $idx, "<?php // Silence is golden.\n" );
        }
        return $dir;
    }

    /**
     * List all WP tables matching current $wpdb->prefix.
     */
    public static function get_wp_tables() {
        global $wpdb;
        $like = $wpdb->esc_like( $wpdb->prefix ) . '%';
        $all  = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
        return is_array( $all ) ? $all : array();
    }

    /**
     * Design & Content tables safe to sync from Local -> Live without erasing live users/orders/raffle entries.
     */
    public static function get_design_content_tables() {
        global $wpdb;
        $p = $wpdb->prefix;
        $candidates = array(
            $p . 'posts',
            $p . 'postmeta',
            $p . 'terms',
            $p . 'term_taxonomy',
            $p . 'term_relationships',
            $p . 'termmeta',
        );
        $existing = self::get_wp_tables();
        return array_values( array_intersect( $candidates, $existing ) );
    }

    /**
     * Selected safe design/theme/raffle options synced in "design" mode (preserves live siteurl, users, admin email, etc.).
     */
    public static function get_design_option_names() {
        return array(
            'show_on_front',
            'page_on_front',
            'page_for_posts',
            'permalink_structure',
            'blogname',
            'blogdescription',
            'WPLANG',
            'theme_mods_woodmart',
            'theme_mods_woodmart-child',
            'xts-woodmart-options',
            'whb_saved_headers',
            'whb_main_header',
            'elementor_active_kit',
            'elementor_viewport_lg',
            'elementor_viewport_md',
            'shok_raffle_settings',
        );
    }

    /**
     * Recursively replace old URL with new URL across plain strings, JSON-escaped strings, and PHP serialized structures.
     */
    public static function replace_urls_recursive( $data, $old_url, $new_url ) {
        if ( empty( $old_url ) || empty( $new_url ) || $old_url === $new_url ) {
            return $data;
        }

        if ( is_string( $data ) ) {
            // If serialized PHP string, unserialize -> recurse -> reserialize safely
            if ( is_serialized( $data ) ) {
                $unserialized = @unserialize( $data );
                if ( $unserialized !== false || $data === 'b:0;' ) {
                    $replaced = self::replace_urls_recursive( $unserialized, $old_url, $new_url );
                    return serialize( $replaced );
                }
            }

            $old_trim = rtrim( $old_url, '/' );
            $new_trim = rtrim( $new_url, '/' );

            // 1. Plain URL (http/https variants)
            $data = str_replace( $old_trim, $new_trim, $data );

            // 2. JSON-escaped URL (used inside Elementor _elementor_data!)
            $old_json = str_replace( '/', '\/', $old_trim );
            $new_json = str_replace( '/', '\/', $new_trim );
            $data = str_replace( $old_json, $new_json, $data );

            // 3. URL-encoded URL
            $data = str_replace( rawurlencode( $old_trim ), rawurlencode( $new_trim ), $data );

            return $data;
        }

        if ( is_array( $data ) ) {
            $out = array();
            foreach ( $data as $k => $v ) {
                $nk = is_string( $k ) ? self::replace_urls_recursive( $k, $old_url, $new_url ) : $k;
                $out[ $nk ] = self::replace_urls_recursive( $v, $old_url, $new_url );
            }
            return $out;
        }

        if ( is_object( $data ) ) {
            // Avoid mutating __PHP_Incomplete_Class
            if ( $data instanceof __PHP_Incomplete_Class ) {
                return $data;
            }
            foreach ( get_object_vars( $data ) as $prop => $val ) {
                $data->$prop = self::replace_urls_recursive( $val, $old_url, $new_url );
            }
            return $data;
        }

        return $data;
    }

    /**
     * Build a compressed JSON snapshot of selected tables (+ optional design options).
     */
    public static function create_snapshot( $mode = 'design', $custom_tables = array() ) {
        global $wpdb;
        @set_time_limit( 300 );

        $prefix = $wpdb->prefix;
        $all    = self::get_wp_tables();

        if ( $mode === 'full' ) {
            $tables = $all;
        } elseif ( $mode === 'custom' && ! empty( $custom_tables ) ) {
            $tables = array_values( array_intersect( $custom_tables, $all ) );
        } else {
            $mode   = 'design';
            $tables = self::get_design_content_tables();
        }

        $payload = array(
            'version' => self::SNAPSHOT_VERSION,
            'meta'    => array(
                'mode'         => $mode,
                'source_url'   => untrailingslashit( home_url() ),
                'site_url'     => untrailingslashit( site_url() ),
                'table_prefix' => $prefix,
                'wp_version'   => get_bloginfo( 'version' ),
                'created_at'   => current_time( 'mysql' ),
                'table_count'  => count( $tables ),
            ),
            'tables'  => array(),
            'options' => array(),
        );

        foreach ( $tables as $table ) {
            // Strip prefix so target site can map to its own prefix cleanly!
            $base_name = ( strpos( $table, $prefix ) === 0 ) ? substr( $table, strlen( $prefix ) ) : $table;

            $create_row = $wpdb->get_row( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
            $create_sql = isset( $create_row[1] ) ? $create_row[1] : '';
            // Replace exact prefix in CREATE TABLE with placeholder {{PREFIX}}
            if ( $create_sql ) {
                $create_sql = preg_replace(
                    '/^CREATE TABLE `' . preg_quote( $table, '/' ) . '`/i',
                    'CREATE TABLE `{{PREFIX}}' . $base_name . '`',
                    $create_sql,
                    1
                );
            }

            $rows = $wpdb->get_results( "SELECT * FROM `{$table}`", ARRAY_A );
            $payload['tables'][ $base_name ] = array(
                'create_sql' => $create_sql,
                'rows'       => is_array( $rows ) ? $rows : array(),
            );
        }

        // In design mode, also include curated design/theme options (excluding live-specific credentials)
        if ( $mode === 'design' ) {
            foreach ( self::get_design_option_names() as $opt_name ) {
                $raw = $wpdb->get_row(
                    $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $opt_name ),
                    ARRAY_A
                );
                if ( $raw ) {
                    $payload['options'][ $opt_name ] = $raw;
                }
            }
        }

        $json = wp_json_encode( $payload, JSON_UNESCAPED_UNICODE );
        if ( ! $json ) {
            return new WP_Error( 'json_encode_failed', 'خطا در تبدیل دیتابیس به فایل خروجی.' );
        }

        if ( function_exists( 'gzencode' ) ) {
            return array(
                'binary'   => gzencode( $json, 6 ),
                'ext'      => 'shokdb.gz',
                'is_gzip'  => true,
                'meta'     => $payload['meta'],
            );
        }

        return array(
            'binary'  => $json,
            'ext'     => 'shokdb.json',
            'is_gzip' => false,
            'meta'    => $payload['meta'],
        );
    }

    /**
     * Save an automatic pre-import rollback backup into wp-content/shok-db-backups/.
     */
    public static function save_rollback_backup( $label = 'auto-before-import' ) {
        $snap = self::create_snapshot( 'full' );
        if ( is_wp_error( $snap ) ) {
            return $snap;
        }
        $dir  = self::backup_dir();
        $name = sprintf( 'rollback-%s-%s.%s', sanitize_file_name( $label ), date( 'Ymd-His' ), $snap['ext'] );
        $path = $dir . '/' . $name;
        $ok   = file_put_contents( $path, $snap['binary'] );
        if ( $ok === false ) {
            return new WP_Error( 'write_failed', 'امکان ذخیره نسخه پشتیبان خودکار وجود ندارد.' );
        }
        return $name;
    }

    /**
     * Import a .shokdb.gz or .shokdb.json snapshot into the current WordPress database safely.
     */
    public static function import_snapshot_binary( $binary, $auto_replace_url = true, $create_rollback = true ) {
        global $wpdb;
        @set_time_limit( 300 );

        // Auto-detect gzip header (1f 8b)
        if ( substr( $binary, 0, 2 ) === "\x1f\x8b" ) {
            if ( ! function_exists( 'gzdecode' ) ) {
                return new WP_Error( 'no_gzip', 'افزونه zlib/gzip روی PHP فعال نیست.' );
            }
            $json = @gzdecode( $binary );
        } else {
            $json = $binary;
        }

        $payload = json_decode( (string) $json, true );
        if ( ! is_array( $payload ) || empty( $payload['meta'] ) || ! isset( $payload['tables'] ) ) {
            return new WP_Error( 'invalid_file', 'فایل انتخاب‌شده یک فایل معتبر مهاجرت دیتابیس نیست.' );
        }

        $rollback_file = '';
        if ( $create_rollback ) {
            $rb = self::save_rollback_backup( 'pre-import' );
            if ( ! is_wp_error( $rb ) ) {
                $rollback_file = $rb;
            }
        }

        $source_url = isset( $payload['meta']['source_url'] ) ? untrailingslashit( $payload['meta']['source_url'] ) : '';
        $target_url = untrailingslashit( home_url() );
        $do_replace = $auto_replace_url && ! empty( $source_url ) && $source_url !== $target_url;
        $prefix     = $wpdb->prefix;
        $src_prefix = isset( $payload['meta']['table_prefix'] ) ? $payload['meta']['table_prefix'] : $prefix;

        $wpdb->query( 'SET FOREIGN_KEY_CHECKS = 0;' );
        $wpdb->query( 'SET SQL_MODE = "";' );

        $imported_tables = 0;
        $imported_rows   = 0;

        foreach ( $payload['tables'] as $base_name => $tinfo ) {
            $target_table = $prefix . preg_replace( '/[^a-zA-Z0-9_]/', '', $base_name );
            $create_sql   = isset( $tinfo['create_sql'] ) ? str_replace( '{{PREFIX}}', $prefix, $tinfo['create_sql'] ) : '';
            $rows         = isset( $tinfo['rows'] ) && is_array( $tinfo['rows'] ) ? $tinfo['rows'] : array();

            if ( $create_sql ) {
                $wpdb->query( "DROP TABLE IF EXISTS `{$target_table}`" );
                $wpdb->query( $create_sql );
            } else {
                $wpdb->query( "TRUNCATE TABLE `{$target_table}`" );
            }

            foreach ( $rows as $row ) {
                if ( ! is_array( $row ) || empty( $row ) ) {
                    continue;
                }

                // Adapt table-prefix keys inside wp_options & wp_usermeta (e.g., wp_capabilities -> custom_capabilities)
                if ( $src_prefix !== $prefix ) {
                    if ( $base_name === 'options' && isset( $row['option_name'] ) && strpos( $row['option_name'], $src_prefix ) === 0 ) {
                        $row['option_name'] = $prefix . substr( $row['option_name'], strlen( $src_prefix ) );
                    }
                    if ( $base_name === 'usermeta' && isset( $row['meta_key'] ) && strpos( $row['meta_key'], $src_prefix ) === 0 ) {
                        $row['meta_key'] = $prefix . substr( $row['meta_key'], strlen( $src_prefix ) );
                    }
                }

                // Preserve live siteurl / home explicitly if full options table imported
                if ( $base_name === 'options' && isset( $row['option_name'] ) && in_array( $row['option_name'], array( 'siteurl', 'home' ), true ) ) {
                    $row['option_value'] = $target_url;
                } elseif ( $do_replace ) {
                    foreach ( $row as $col => $val ) {
                        if ( is_string( $val ) && $val !== '' ) {
                            $row[ $col ] = self::replace_urls_recursive( $val, $source_url, $target_url );
                        }
                    }
                }

                $cols         = array_keys( $row );
                $col_sql      = '`' . implode( '`, `', array_map( 'esc_sql', $cols ) ) . '`';
                $placeholders = array();
                $values       = array();

                foreach ( $row as $val ) {
                    if ( is_null( $val ) ) {
                        $placeholders[] = 'NULL';
                    } else {
                        $placeholders[] = '%s';
                        $values[]       = $val;
                    }
                }

                $sql = "INSERT INTO `{$target_table}` ({$col_sql}) VALUES (" . implode( ', ', $placeholders ) . ')';
                if ( ! empty( $values ) ) {
                    $wpdb->query( $wpdb->prepare( $sql, $values ) );
                } else {
                    $wpdb->query( $sql );
                }
                $imported_rows++;
            }
            $imported_tables++;
        }

        // Apply curated design options (in design mode)
        if ( ! empty( $payload['options'] ) && is_array( $payload['options'] ) ) {
            foreach ( $payload['options'] as $opt_name => $odata ) {
                $val      = isset( $odata['option_value'] ) ? $odata['option_value'] : '';
                $autoload = isset( $odata['autoload'] ) ? $odata['autoload'] : 'yes';
                if ( $do_replace && is_string( $val ) && $val !== '' ) {
                    $val = self::replace_urls_recursive( $val, $source_url, $target_url );
                }
                $exists = $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $opt_name ) );
                if ( $exists ) {
                    $wpdb->update( $wpdb->options, array( 'option_value' => $val ), array( 'option_name' => $opt_name ) );
                } else {
                    $wpdb->insert( $wpdb->options, array( 'option_name' => $opt_name, 'option_value' => $val, 'autoload' => $autoload ) );
                }
            }
        }

        $wpdb->query( 'SET FOREIGN_KEY_CHECKS = 1;' );

        // Clear caches & flush rewrite rules automatically!
        wp_cache_flush();
        if ( class_exists( '\Elementor\Plugin' ) ) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        }
        flush_rewrite_rules( false );

        return array(
            'tables'        => $imported_tables,
            'rows'          => $imported_rows,
            'source_url'    => $source_url,
            'target_url'    => $target_url,
            'url_replaced'  => $do_replace,
            'rollback_file' => $rollback_file,
        );
    }

    public static function handle_actions() {
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( empty( $_REQUEST['shok_db_action'] ) ) {
            return;
        }

        $action   = sanitize_key( wp_unslash( $_REQUEST['shok_db_action'] ) );
        check_admin_referer( 'shok_db_' . $action );
        $redirect = admin_url( 'admin.php?page=shok-db-migrator' );

        // 1. Export & Download Snapshot
        if ( $action === 'export_db' ) {
            $mode   = isset( $_POST['export_mode'] ) ? sanitize_key( wp_unslash( $_POST['export_mode'] ) ) : 'design';
            $custom = isset( $_POST['custom_tables'] ) && is_array( $_POST['custom_tables'] )
                ? array_map( 'sanitize_text_field', wp_unslash( $_POST['custom_tables'] ) )
                : array();

            $snap = self::create_snapshot( $mode, $custom );
            if ( is_wp_error( $snap ) ) {
                wp_die( esc_html( $snap->get_error_message() ) );
            }

            $host = preg_replace( '/[^a-zA-Z0-9\-]/', '-', wp_parse_url( home_url(), PHP_URL_HOST ) );
            $filename = sprintf( 'shok-db-%s-%s-%s.%s', $mode, $host, date( 'Ymd-His' ), $snap['ext'] );

            nocache_headers();
            header( 'Content-Type: application/octet-stream' );
            header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
            header( 'Content-Length: ' . strlen( $snap['binary'] ) );
            echo $snap['binary'];
            exit;
        }

        // 2. Import Uploaded Snapshot
        if ( $action === 'import_db' ) {
            if ( empty( $_FILES['snapshot_file']['tmp_name'] ) || ! is_uploaded_file( $_FILES['snapshot_file']['tmp_name'] ) ) {
                wp_safe_redirect( add_query_arg( array( 'db_err' => 'no_file' ), $redirect ) );
                exit;
            }
            $binary  = file_get_contents( $_FILES['snapshot_file']['tmp_name'] );
            $replace = ! empty( $_POST['auto_replace_url'] );
            $res     = self::import_snapshot_binary( $binary, $replace, true );
            if ( is_wp_error( $res ) ) {
                wp_safe_redirect( add_query_arg( array( 'db_err' => urlencode( $res->get_error_message() ) ), $redirect ) );
                exit;
            }
            wp_safe_redirect( add_query_arg( array(
                'db_msg' => 'imported',
                't'      => $res['tables'],
                'r'      => $res['rows'],
            ), $redirect ) );
            exit;
        }

        // 3. One-Click Rollback from Saved Backup
        if ( $action === 'rollback_db' ) {
            $file = isset( $_POST['backup_file'] ) ? basename( sanitize_file_name( wp_unslash( $_POST['backup_file'] ) ) ) : '';
            $path = self::backup_dir() . '/' . $file;
            if ( ! $file || ! file_exists( $path ) ) {
                wp_safe_redirect( add_query_arg( array( 'db_err' => 'missing_backup' ), $redirect ) );
                exit;
            }
            $binary = file_get_contents( $path );
            $res    = self::import_snapshot_binary( $binary, false, false );
            if ( is_wp_error( $res ) ) {
                wp_safe_redirect( add_query_arg( array( 'db_err' => urlencode( $res->get_error_message() ) ), $redirect ) );
                exit;
            }
            wp_safe_redirect( add_query_arg( array( 'db_msg' => 'rolled_back', 't' => $res['tables'], 'r' => $res['rows'] ), $redirect ) );
            exit;
        }

        // 4. Delete Old Rollback File
        if ( $action === 'delete_backup' ) {
            $file = isset( $_POST['backup_file'] ) ? basename( sanitize_file_name( wp_unslash( $_POST['backup_file'] ) ) ) : '';
            $path = self::backup_dir() . '/' . $file;
            if ( $file && file_exists( $path ) ) {
                @unlink( $path );
            }
            wp_safe_redirect( add_query_arg( array( 'db_msg' => 'deleted' ), $redirect ) );
            exit;
        }

        // 5. One-Click Permanent Fix for Leftover Localhost URLs in Live DB
        if ( $action === 'fix_local_urls' ) {
            $old_url = isset( $_POST['old_url'] ) ? untrailingslashit( sanitize_text_field( wp_unslash( $_POST['old_url'] ) ) ) : 'http://localhost:8086';
            $new_url = untrailingslashit( home_url() );
            $fixed   = self::fix_urls_in_live_db( $old_url, $new_url );
            wp_safe_redirect( add_query_arg( array( 'db_msg' => 'urls_fixed', 'r' => $fixed ), $redirect ) );
            exit;
        }
    }

    /**
     * Safely replace old URL (including serialized PHP & Elementor JSON-escaped) across posts, postmeta, options.
     */
    public static function fix_urls_in_live_db( $old_url, $new_url ) {
        global $wpdb;
        if ( empty( $old_url ) || empty( $new_url ) || $old_url === $new_url ) {
            return 0;
        }
        $fixed = 0;
        $needle_plain = '%' . $wpdb->esc_like( preg_replace( '#^https?://#i', '', $old_url ) ) . '%';

        // 1. wp_posts
        $posts = $wpdb->get_results( $wpdb->prepare(
            "SELECT ID, post_content, guid FROM {$wpdb->posts} WHERE post_content LIKE %s OR guid LIKE %s",
            $needle_plain,
            $needle_plain
        ) );
        foreach ( $posts as $p ) {
            $nc = self::replace_urls_recursive( $p->post_content, $old_url, $new_url );
            $ng = self::replace_urls_recursive( $p->guid, $old_url, $new_url );
            if ( $nc !== $p->post_content || $ng !== $p->guid ) {
                $wpdb->update( $wpdb->posts, array( 'post_content' => $nc, 'guid' => $ng ), array( 'ID' => $p->ID ) );
                $fixed++;
            }
        }

        // 2. wp_postmeta (handles _elementor_data JSON \/ and serialized arrays safely!)
        $metas = $wpdb->get_results( $wpdb->prepare(
            "SELECT meta_id, meta_value FROM {$wpdb->postmeta} WHERE meta_value LIKE %s",
            $needle_plain
        ) );
        foreach ( $metas as $m ) {
            $nv = self::replace_urls_recursive( $m->meta_value, $old_url, $new_url );
            if ( $nv !== $m->meta_value ) {
                $wpdb->update( $wpdb->postmeta, array( 'meta_value' => $nv ), array( 'meta_id' => $m->meta_id ) );
                $fixed++;
            }
        }

        // 3. wp_options (serialization-safe!)
        $opts = $wpdb->get_results( $wpdb->prepare(
            "SELECT option_id, option_value FROM {$wpdb->options} WHERE option_value LIKE %s",
            $needle_plain
        ) );
        foreach ( $opts as $o ) {
            $nv = self::replace_urls_recursive( $o->option_value, $old_url, $new_url );
            if ( $nv !== $o->option_value ) {
                $wpdb->update( $wpdb->options, array( 'option_value' => $nv ), array( 'option_id' => $o->option_id ) );
                $fixed++;
            }
        }

        wp_cache_flush();
        if ( class_exists( '\Elementor\Plugin' ) ) {
            \Elementor\Plugin::$instance->files_manager->clear_cache();
        }
        flush_rewrite_rules( false );
        return $fixed;
    }

    public static function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        global $wpdb;
        $tables   = self::get_wp_tables();
        $dir      = self::backup_dir();
        $backups  = glob( $dir . '/rollback-*.shokdb*' );
        if ( is_array( $backups ) ) {
            rsort( $backups );
        } else {
            $backups = array();
        }
        $db_msg = isset( $_GET['db_msg'] ) ? sanitize_key( wp_unslash( $_GET['db_msg'] ) ) : '';
        $db_err = isset( $_GET['db_err'] ) ? sanitize_text_field( wp_unslash( $_GET['db_err'] ) ) : '';
        ?>
        <div class="wrap" dir="rtl" style="font-family:Tahoma,sans-serif;">
            <style>
                .shok-mig-grid { display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-top:18px; }
                .shok-mig-card { background:#fff; border:1px solid #dcdcde; border-radius:12px; padding:22px; }
                .shok-mig-card h2 { margin-top:0; font-size:17px; border-bottom:1px solid #eee; padding-bottom:10px; }
                .shok-mig-opt { display:block; background:#f9f9f9; border:1.5px solid #e2e2e2; border-radius:10px; padding:12px 14px; margin-bottom:10px; cursor:pointer; }
                .shok-mig-opt strong { display:block; font-size:14px; color:#1d2327; }
                .shok-mig-opt small { display:block; color:#646970; margin-top:3px; line-height:1.6; }
                .shok-mig-info { background:#f0f6fc; border:1px solid #c5d9ed; border-radius:10px; padding:12px 16px; margin-top:14px; font-size:13px; }
                .shok-mig-warn { background:#fcf9e8; border:1px solid #f0d78c; border-radius:10px; padding:12px 16px; margin:12px 0; font-size:13px; }
                .shok-tbl-list { max-height:190px; overflow:auto; border:1px solid #ddd; border-radius:8px; padding:10px; background:#fafafa; display:none; margin-bottom:14px; }
                .shok-tbl-list label { display:block; padding:3px 0; font-size:12.5px; direction:ltr; text-align:left; }
                @media(max-width:960px){ .shok-mig-grid { grid-template-columns:1fr; } }
            </style>

            <h1>🔄 سیستم مهاجرت و همگام‌سازی دیتابیس (Local ⇄ Hostinger Live)</h1>

            <div class="shok-mig-info">
                <strong>آدرس فعلی سایت:</strong> <code dir="ltr"><?php echo esc_html( home_url() ); ?></code>
                &nbsp;|&nbsp; <strong>پیشوند جداول:</strong> <code dir="ltr"><?php echo esc_html( $wpdb->prefix ); ?></code>
                &nbsp;|&nbsp; <strong>تعداد جداول وردپرس:</strong> <?php echo count( $tables ); ?>
            </div>

            <?php if ( $db_msg === 'imported' ) : ?>
                <div class="notice notice-success is-dismissible"><p>
                    ✅ <strong>مهاجرت دیتابیس با موفقیت انجام شد!</strong>
                    تعداد <?php echo intval( $_GET['t'] ?? 0 ); ?> جدول (<?php echo intval( $_GET['r'] ?? 0 ); ?> رکورد) وارد شد، آدرس‌ها به‌صورت امن جایگزین شدند و کش المنتور + پیوندهای یکتا پاک‌سازی گردید.
                </p></div>
            <?php elseif ( $db_msg === 'rolled_back' ) : ?>
                <div class="notice notice-success is-dismissible"><p>
                    ↩️ <strong>بازگردانی (Rollback) با موفقیت انجام شد!</strong> (<?php echo intval( $_GET['t'] ?? 0 ); ?> جدول / <?php echo intval( $_GET['r'] ?? 0 ); ?> رکورد)
                </p></div>
            <?php elseif ( $db_msg === 'deleted' ) : ?>
                <div class="notice notice-info is-dismissible"><p>نسخه پشتیبان انتخاب‌شده حذف شد.</p></div>
            <?php elseif ( $db_msg === 'urls_fixed' ) : ?>
                <div class="notice notice-success is-dismissible"><p>✅ تعداد <?php echo intval( $_GET['r'] ?? 0 ); ?> رکورد دارای لینک لوکال (شامل تصاویر المنتور و تنظیمات قالب) به آدرس فعلی سایت اصلاح شد و کش المنتور پاک‌سازی گردید!</p></div>
            <?php endif; ?>

            <?php if ( $db_err ) : ?>
                <div class="notice notice-error is-dismissible"><p>❌ خطا: <?php echo esc_html( $db_err ); ?></p></div>
            <?php endif; ?>

            <div class="shok-mig-grid">
                <!-- EXPORT CARD -->
                <div class="shok-mig-card">
                    <h2>📤 ۱. خروجی گرفتن از دیتابیس (Export Snapshot)</h2>
                    <p style="color:#50575e;">پس از انجام تغییرات در محیط لوکال (یا سرور)، فایل فشرده <code>.shokdb.gz</code> را دانلود کرده و در سایت مقصد وارد کنید.</p>
                    <form method="post">
                        <?php wp_nonce_field( 'shok_db_export_db' ); ?>
                        <input type="hidden" name="shok_db_action" value="export_db">

                        <label class="shok-mig-opt">
                            <input type="radio" name="export_mode" value="design" checked onchange="document.getElementById('shokCustomTbls').style.display='none'">
                            <strong>✨ محتوا و طراحی سایت (پیشنهادی و امن برای سایت لایو)</strong>
                            <small>شامل صفحات المنتور، نوشته‌ها، منوها، تصاویر رسانه، تنظیمات قالب Woodmart و تنظیمات کمپین شوک. <u>کاربران لایو، سفارش‌ها و کارت‌های ثبت‌شده مشتریان را پاک نمی‌کند!</u></small>
                        </label>

                        <label class="shok-mig-opt">
                            <input type="radio" name="export_mode" value="full" onchange="document.getElementById('shokCustomTbls').style.display='none'">
                            <strong>🗄️ دیتابیس کامل (همه جداول)</strong>
                            <small>مناسب برای انتقال اولیه کل سایت بین لوکال و هاستینگ (شامل همه <?php echo count( $tables ); ?> جدول).</small>
                        </label>

                        <label class="shok-mig-opt">
                            <input type="radio" name="export_mode" value="custom" onchange="document.getElementById('shokCustomTbls').style.display='block'">
                            <strong>🧩 انتخاب دستی جداول</strong>
                            <small>فقط جداول دلخواه (مثلاً فقط لیست سریال کارت‌های قرعه‌کشی) را منتقل کنید.</small>
                        </label>

                        <div class="shok-tbl-list" id="shokCustomTbls">
                            <?php foreach ( $tables as $tb ) : ?>
                                <label><input type="checkbox" name="custom_tables[]" value="<?php echo esc_attr( $tb ); ?>"> <?php echo esc_html( $tb ); ?></label>
                            <?php endforeach; ?>
                        </div>

                        <button type="submit" class="button button-primary button-hero" style="width:100%;">📥 دانلود فایل مهاجرت (.shokdb.gz)</button>
                    </form>
                </div>

                <!-- IMPORT CARD -->
                <div class="shok-mig-card">
                    <h2>📥 ۲. درون‌ریزی دیتابیس (Import Snapshot)</h2>
                    <p style="color:#50575e;">فایل <code>.shokdb.gz</code> خروجی‌گرفته‌شده را اینجا آپلود کنید. سیستم به‌طور خودکار:</p>
                    <ul style="list-style:disc;padding-right:20px;color:#50575e;font-size:13px;">
                        <li>قبل از اعمال تغییرات، یک <strong>نسخه پشتیبان اضطراری (Rollback)</strong> ذخیره می‌کند.</li>
                        <li>آدرس دامنه مبدا را با آدرس فعلی سایت (<code dir="ltr"><?php echo esc_html( home_url() ); ?></code>) حتی داخل داده‌های <strong>Serialized</strong> و <strong>JSON المنتور</strong> بدون خراب‌شدن جایگزین می‌کند.</li>
                        <li>پیشوند جداول هاستینگ (Table Prefix) را خودکار تطبیق می‌دهد و کش المنتور را پاک می‌کند.</li>
                    </ul>

                    <form method="post" enctype="multipart/form-data">
                        <?php wp_nonce_field( 'shok_db_import_db' ); ?>
                        <input type="hidden" name="shok_db_action" value="import_db">

                        <div class="shok-mig-warn">
                            <label><strong>انتخاب فایل مهاجرت (.shokdb.gz یا .shokdb.json):</strong></label><br><br>
                            <input type="file" name="snapshot_file" accept=".gz,.json,.shokdb" required>
                        </div>

                        <p>
                            <label>
                                <input type="checkbox" name="auto_replace_url" value="1" checked>
                                <strong>جایگزینی خودکار آدرس سایت مبدا با آدرس فعلی</strong> (توصیه‌شده برای انتقال Local ⇄ Live)
                            </label>
                        </p>

                        <button type="submit" class="button button-primary button-hero" style="width:100%;background:#3F7372;border-color:#2E5453;" onclick="return confirm('آیا از درون‌ریزی این فایل دیتابیس مطمئن هستید؟ (قبل از اعمال، یک بکاپ خودکار برای بازگردانی ذخیره می‌شود)')">
                            🚀 اجرای مهاجرت و همگام‌سازی دیتابیس
                        </button>
                    </form>
                </div>
            </div>

            <!-- QUICK FIX LOCALHOST URLS -->
            <div class="shok-mig-card" style="margin-top:20px;">
                <h2>🔧 اصلاح فوری لینک‌ها و تصاویر لوکال (بدون نیاز به phpMyAdmin)</h2>
                <p style="color:#50575e;font-size:13.5px;">اگر پس از انتقال سایت، بعضی تصاویر یا لینک‌ها هنوز به <code>http://localhost:8086</code> اشاره می‌کنند، با یک کلیک همه آن‌ها را (حتی داخل JSON المنتور و تنظیمات Serialized) به آدرس فعلی (<code dir="ltr"><?php echo esc_html( home_url() ); ?></code>) اصلاح کنید:</p>
                <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
                    <?php wp_nonce_field( 'shok_db_fix_local_urls' ); ?>
                    <input type="hidden" name="shok_db_action" value="fix_local_urls">
                    <input type="text" name="old_url" dir="ltr" value="http://localhost:8086" class="regular-text" required>
                    <button type="submit" class="button button-primary">🔧 اصلاح همه لینک‌ها و تصاویر در دیتابیس</button>
                </form>
            </div>

            <!-- ROLLBACK HISTORY -->
            <div class="shok-mig-card" style="margin-top:20px;">
                <h2>🛡️ پشتیبان‌های اضطراری قبل از مهاجرت (Rollback با یک کلیک)</h2>
                <p style="color:#646970;font-size:13px;">این فایل‌ها در پوشه محافظت‌شده <code>wp-content/shok-db-backups/</code> ذخیره می‌شوند و دسترسی مستقیم اینترنت به آن‌ها مسدود است.</p>
                <table class="widefat striped">
                    <thead><tr><th>نام فایل پشتیبان</th><th>حجم</th><th>زمان ایجاد</th><th>عملیات</th></tr></thead>
                    <tbody>
                        <?php if ( empty( $backups ) ) : ?>
                            <tr><td colspan="4" style="text-align:center;padding:18px;">هنوز نسخه پشتیبان اضطراری ثبت نشده است (در اولین Import به‌صورت خودکار ایجاد می‌شود).</td></tr>
                        <?php else : foreach ( $backups as $bpath ) :
                            $bname = basename( $bpath );
                        ?>
                            <tr>
                                <td dir="ltr"><strong><?php echo esc_html( $bname ); ?></strong></td>
                                <td><?php echo esc_html( size_format( filesize( $bpath ) ) ); ?></td>
                                <td dir="ltr"><?php echo esc_html( date( 'Y-m-d H:i:s', filemtime( $bpath ) ) ); ?></td>
                                <td>
                                    <form method="post" style="display:inline;">
                                        <?php wp_nonce_field( 'shok_db_rollback_db' ); ?>
                                        <input type="hidden" name="shok_db_action" value="rollback_db">
                                        <input type="hidden" name="backup_file" value="<?php echo esc_attr( $bname ); ?>">
                                        <button type="submit" class="button button-secondary" onclick="return confirm('دیتابیس به این نسخه بازگردانی شود؟')">↩️ بازگردانی (Rollback)</button>
                                    </form>
                                    <form method="post" style="display:inline;margin-right:6px;">
                                        <?php wp_nonce_field( 'shok_db_delete_backup' ); ?>
                                        <input type="hidden" name="shok_db_action" value="delete_backup">
                                        <input type="hidden" name="backup_file" value="<?php echo esc_attr( $bname ); ?>">
                                        <button type="submit" class="button button-small" onclick="return confirm('حذف شود؟')">حذف</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }
}
