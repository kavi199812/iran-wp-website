<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Shok_Raffle_Admin {

    public static function init() {
        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
        add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
    }

    public static function register_menu() {
        add_menu_page(
            'مدیریت قرعه‌کشی فروشگاه شوک',
            'قرعه‌کشی شوک',
            'manage_options',
            'shok-raffle',
            array( __CLASS__, 'render_page' ),
            'dashicons-tickets-alt',
            26
        );
    }

    public static function handle_actions() {
        if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
            return;
        }
        if ( empty( $_REQUEST['shok_admin_action'] ) ) {
            return;
        }

        $action = sanitize_key( wp_unslash( $_REQUEST['shok_admin_action'] ) );
        check_admin_referer( 'shok_admin_' . $action );

        global $wpdb;
        $t_entries = Shok_Raffle_DB::table_entries();
        $t_cards   = Shok_Raffle_DB::table_cards();
        $redirect  = admin_url( 'admin.php?page=shok-raffle' );

        // 1. Export Eligible Participants CSV (UTF-8 BOM for Persian Excel)
        if ( $action === 'export_eligible_csv' ) {
            $cat = isset( $_GET['cat'] ) ? sanitize_key( wp_unslash( $_GET['cat'] ) ) : '';
            $where = "WHERE status IN ('registered','verified','winner')";
            $params = array();
            if ( in_array( $cat, array( 'bronze', 'silver', 'gold' ), true ) ) {
                $where .= ' AND card_category = %s';
                $params[] = $cat;
            }
            $sql = "SELECT * FROM {$t_entries} {$where} ORDER BY id DESC";
            $rows = empty( $params ) ? $wpdb->get_results( $sql ) : $wpdb->get_results( $wpdb->prepare( $sql, $params ) );

            header( 'Content-Type: text/csv; charset=UTF-8' );
            header( 'Content-Disposition: attachment; filename="shok-eligible-participants-' . date( 'Y-m-d' ) . '.csv"' );
            echo "\xEF\xBB\xBF";
            $out = fopen( 'php://output', 'w' );
            fputcsv( $out, array( 'شناسه', 'شماره سریال کارت', 'نوع کارت', 'نام و نام خانوادگی', 'شماره موبایل', 'وضعیت', 'جایزه', 'انتشار برنده', 'تاریخ ثبت' ) );
            foreach ( $rows as $r ) {
                fputcsv( $out, array(
                    $r->id,
                    $r->card_serial,
                    shok_category_label( $r->card_category ),
                    $r->full_name,
                    $r->mobile,
                    shok_status_label( $r->status ),
                    $r->prize_awarded,
                    $r->is_published ? 'بله' : 'خیر',
                    $r->created_at,
                ) );
            }
            fclose( $out );
            exit;
        }

        // 2. Export Serial Pool CSV (for card printing)
        if ( $action === 'export_pool_csv' ) {
            $cat = isset( $_GET['cat'] ) ? sanitize_key( wp_unslash( $_GET['cat'] ) ) : '';
            $sql = "SELECT * FROM {$t_cards}";
            if ( in_array( $cat, array( 'bronze', 'silver', 'gold' ), true ) ) {
                $rows = $wpdb->get_results( $wpdb->prepare( $sql . ' WHERE card_category = %s ORDER BY id ASC', $cat ) );
            } else {
                $rows = $wpdb->get_results( $sql . ' ORDER BY card_category ASC, id ASC' );
            }
            header( 'Content-Type: text/csv; charset=UTF-8' );
            header( 'Content-Disposition: attachment; filename="shok-card-serials-' . date( 'Y-m-d' ) . '.csv"' );
            echo "\xEF\xBB\xBF";
            $out = fopen( 'php://output', 'w' );
            fputcsv( $out, array( 'شناسه', 'شماره سریال', 'نوع کارت', 'استفاده شده', 'تاریخ ایجاد' ) );
            foreach ( $rows as $r ) {
                fputcsv( $out, array( $r->id, $r->card_serial, shok_category_label( $r->card_category ), $r->is_used ? 'بله' : 'خیر', $r->created_at ) );
            }
            fclose( $out );
            exit;
        }

        // 3. Entry Status Update / Delete
        if ( $action === 'update_entry' ) {
            $id  = isset( $_POST['entry_id'] ) ? intval( $_POST['entry_id'] ) : 0;
            $sub = isset( $_POST['sub_action'] ) ? sanitize_key( wp_unslash( $_POST['sub_action'] ) ) : '';
            if ( $id > 0 ) {
                if ( $sub === 'verify' ) {
                    $wpdb->update( $t_entries, array( 'status' => 'verified' ), array( 'id' => $id ) );
                } elseif ( $sub === 'invalidate' ) {
                    $wpdb->update( $t_entries, array( 'status' => 'invalid', 'is_published' => 0 ), array( 'id' => $id ) );
                } elseif ( $sub === 'delete' ) {
                    $row = $wpdb->get_row( $wpdb->prepare( "SELECT card_serial FROM {$t_entries} WHERE id = %d", $id ) );
                    $wpdb->delete( $t_entries, array( 'id' => $id ) );
                    if ( $row ) {
                        $wpdb->update( $t_cards, array( 'is_used' => 0 ), array( 'card_serial' => $row->card_serial ) );
                    }
                }
            }
            wp_safe_redirect( add_query_arg( array( 'tab' => 'entries', 'msg' => 'updated' ), $redirect ) );
            exit;
        }

        // 4. Generate Batch Serial Cards
        if ( $action === 'generate_cards' ) {
            $cat    = isset( $_POST['card_category'] ) ? sanitize_key( wp_unslash( $_POST['card_category'] ) ) : 'bronze';
            $count  = isset( $_POST['card_count'] ) ? intval( $_POST['card_count'] ) : 100;
            $prefix = isset( $_POST['card_prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['card_prefix'] ) ) : '';
            $added  = Shok_Raffle_DB::generate_batch_cards( $cat, $count, $prefix );
            wp_safe_redirect( add_query_arg( array( 'tab' => 'cards', 'msg' => 'generated', 'n' => $added ), $redirect ) );
            exit;
        }

        // 5. Bulk Import Serials
        if ( $action === 'import_cards' ) {
            $cat  = isset( $_POST['import_category'] ) ? sanitize_key( wp_unslash( $_POST['import_category'] ) ) : 'bronze';
            $text = isset( $_POST['serials_text'] ) ? wp_unslash( $_POST['serials_text'] ) : '';
            $lines = preg_split( '/[\r\n,;]+/', $text );
            $added = 0;
            foreach ( $lines as $line ) {
                $serial = strtoupper( preg_replace( '/\s+/', '', shok_normalize_digits( sanitize_text_field( $line ) ) ) );
                if ( strlen( $serial ) >= 4 && preg_match( '/^[A-Z0-9\-_]+$/', $serial ) ) {
                    $ok = $wpdb->query(
                        $wpdb->prepare(
                            "INSERT IGNORE INTO {$t_cards} (card_serial, card_category, is_used, created_at) VALUES (%s, %s, 0, %s)",
                            $serial,
                            $cat,
                            current_time( 'mysql' )
                        )
                    );
                    if ( $ok ) $added++;
                }
            }
            wp_safe_redirect( add_query_arg( array( 'tab' => 'cards', 'msg' => 'imported', 'n' => $added ), $redirect ) );
            exit;
        }

        // 6. Pick Random Winner or Record Winner
        if ( $action === 'pick_winner' ) {
            $cat        = isset( $_POST['draw_category'] ) ? sanitize_key( wp_unslash( $_POST['draw_category'] ) ) : 'gold';
            $prize      = isset( $_POST['prize_awarded'] ) ? sanitize_text_field( wp_unslash( $_POST['prize_awarded'] ) ) : '';
            $publish    = ! empty( $_POST['publish_now'] ) ? 1 : 0;
            $send_sms   = ! empty( $_POST['send_winner_sms'] ) ? 1 : 0;
            $manual_id  = isset( $_POST['manual_entry_id'] ) ? intval( $_POST['manual_entry_id'] ) : 0;

            if ( $manual_id > 0 ) {
                $winner = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t_entries} WHERE id = %d", $manual_id ) );
            } else {
                $winner = $wpdb->get_row(
                    $wpdb->prepare(
                        "SELECT * FROM {$t_entries} WHERE card_category = %s AND status IN ('registered','verified') ORDER BY RAND() LIMIT 1",
                        $cat
                    )
                );
            }

            if ( $winner ) {
                $wpdb->update(
                    $t_entries,
                    array(
                        'status'        => 'winner',
                        'prize_awarded' => $prize,
                        'is_published'  => $publish,
                    ),
                    array( 'id' => $winner->id )
                );
                if ( $send_sms ) {
                    $winner->prize_awarded = $prize;
                    Shok_Raffle_SMS::send_winner_notification( $winner );
                }
                wp_safe_redirect( add_query_arg( array( 'tab' => 'winners', 'msg' => 'winner_picked', 'w' => $winner->card_serial ), $redirect ) );
                exit;
            }
            wp_safe_redirect( add_query_arg( array( 'tab' => 'winners', 'msg' => 'no_eligible' ), $redirect ) );
            exit;
        }

        // 7. Manage Existing Winner (update prize / toggle publish / send SMS / revoke)
        if ( $action === 'manage_winner' ) {
            $id  = isset( $_POST['entry_id'] ) ? intval( $_POST['entry_id'] ) : 0;
            $sub = isset( $_POST['sub_action'] ) ? sanitize_key( wp_unslash( $_POST['sub_action'] ) ) : '';
            $row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$t_entries} WHERE id = %d", $id ) );
            if ( $row ) {
                if ( $sub === 'save_prize' ) {
                    $prize = isset( $_POST['prize_awarded'] ) ? sanitize_text_field( wp_unslash( $_POST['prize_awarded'] ) ) : '';
                    $pub   = ! empty( $_POST['is_published'] ) ? 1 : 0;
                    $wpdb->update( $t_entries, array( 'prize_awarded' => $prize, 'is_published' => $pub ), array( 'id' => $id ) );
                } elseif ( $sub === 'send_sms' ) {
                    Shok_Raffle_SMS::send_winner_notification( $row );
                } elseif ( $sub === 'revoke' ) {
                    $wpdb->update( $t_entries, array( 'status' => 'verified', 'prize_awarded' => '', 'is_published' => 0 ), array( 'id' => $id ) );
                }
            }
            wp_safe_redirect( add_query_arg( array( 'tab' => 'winners', 'msg' => 'winner_updated' ), $redirect ) );
            exit;
        }

        // 8. Broadcast Draw Date SMS / Test SMS
        if ( $action === 'broadcast_sms' ) {
            $mode     = isset( $_POST['broadcast_mode'] ) ? sanitize_key( wp_unslash( $_POST['broadcast_mode'] ) ) : 'test';
            $settings = shok_get_settings();
            $sent     = 0;

            if ( $mode === 'test' ) {
                $mobile = preg_replace( '/[^0-9]/', '', shok_normalize_digits( sanitize_text_field( wp_unslash( $_POST['test_mobile'] ?? '' ) ) ) );
                $msg    = sanitize_textarea_field( wp_unslash( $_POST['custom_message'] ?? '' ) );
                if ( preg_match( '/^09\d{9}$/', $mobile ) && ! empty( $msg ) ) {
                    Shok_Raffle_SMS::send( $mobile, $msg, 'test' );
                    $sent = 1;
                }
            } else {
                $cat = isset( $_POST['sms_category'] ) ? sanitize_key( wp_unslash( $_POST['sms_category'] ) ) : 'all';
                $where = "WHERE status IN ('registered','verified')";
                if ( in_array( $cat, array( 'bronze', 'silver', 'gold' ), true ) ) {
                    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$t_entries} {$where} AND card_category = %s", $cat ) );
                } else {
                    $rows = $wpdb->get_results( "SELECT * FROM {$t_entries} {$where}" );
                }
                $tpl = ! empty( $_POST['custom_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['custom_message'] ) ) : $settings['sms_tpl_draw'];
                foreach ( $rows as $r ) {
                    $msg = Shok_Raffle_SMS::render_template( $tpl, array(
                        'name'      => $r->full_name,
                        'serial'    => $r->card_serial,
                        'category'  => shok_category_label( $r->card_category ),
                        'draw_date' => $settings['draw_date_text'],
                    ) );
                    Shok_Raffle_SMS::send( $r->mobile, $msg, 'draw_notice' );
                    $sent++;
                }
            }
            wp_safe_redirect( add_query_arg( array( 'tab' => 'sms', 'msg' => 'sms_sent', 'n' => $sent ), $redirect ) );
            exit;
        }

        // 9. Save Settings
        if ( $action === 'save_settings' ) {
            $new = array(
                'validation_mode'  => in_array( $_POST['validation_mode'] ?? 'open', array( 'open', 'strict' ), true ) ? sanitize_key( $_POST['validation_mode'] ) : 'open',
                'draw_date_text'   => sanitize_text_field( wp_unslash( $_POST['draw_date_text'] ?? '' ) ),
                'store_address'    => sanitize_textarea_field( wp_unslash( $_POST['store_address'] ?? '' ) ),
                'store_map_url'    => esc_url_raw( wp_unslash( $_POST['store_map_url'] ?? '' ) ),
                'store_lat'        => sanitize_text_field( wp_unslash( $_POST['store_lat'] ?? '35.7099817' ) ),
                'store_lng'        => sanitize_text_field( wp_unslash( $_POST['store_lng'] ?? '50.9816503' ) ),
                'sms_gateway'      => sanitize_key( wp_unslash( $_POST['sms_gateway'] ?? 'test' ) ),
                'sms_api_key'      => sanitize_text_field( wp_unslash( $_POST['sms_api_key'] ?? '' ) ),
                'sms_username'     => sanitize_text_field( wp_unslash( $_POST['sms_username'] ?? '' ) ),
                'sms_password'     => sanitize_text_field( wp_unslash( $_POST['sms_password'] ?? '' ) ),
                'sms_sender'       => sanitize_text_field( wp_unslash( $_POST['sms_sender'] ?? '' ) ),
                'sms_tpl_register' => sanitize_textarea_field( wp_unslash( $_POST['sms_tpl_register'] ?? '' ) ),
                'sms_tpl_draw'     => sanitize_textarea_field( wp_unslash( $_POST['sms_tpl_draw'] ?? '' ) ),
                'sms_tpl_winner'   => sanitize_textarea_field( wp_unslash( $_POST['sms_tpl_winner'] ?? '' ) ),
            );
            update_option( 'shok_raffle_settings', $new );
            wp_safe_redirect( add_query_arg( array( 'tab' => 'settings', 'msg' => 'settings_saved' ), $redirect ) );
            exit;
        }
    }

    public static function render_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }
        $tab      = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'entries';
        $stats    = Shok_Raffle_DB::get_stats();
        $settings = shok_get_settings();
        $msg      = isset( $_GET['msg'] ) ? sanitize_key( wp_unslash( $_GET['msg'] ) ) : '';
        $n        = isset( $_GET['n'] ) ? intval( $_GET['n'] ) : 0;
        ?>
        <div class="wrap shok-admin-wrap" dir="rtl">
            <style>
                .shok-admin-wrap { font-family: Tahoma, sans-serif; }
                .shok-kpi-grid { display: grid; grid-template-columns: repeat(6, minmax(0,1fr)); gap: 12px; margin: 16px 0 22px; }
                .shok-kpi { background: #fff; border: 1px solid #ddd; border-radius: 10px; padding: 14px 16px; border-top: 4px solid #3F7372; }
                .shok-kpi.k-bronze { border-top-color: #B86B35; }
                .shok-kpi.k-silver { border-top-color: #6B7785; }
                .shok-kpi.k-gold   { border-top-color: #D99B16; }
                .shok-kpi.k-win    { border-top-color: #15803D; }
                .shok-kpi.k-bad    { border-top-color: #B91C1C; }
                .shok-kpi span { display: block; font-size: 12px; color: #666; }
                .shok-kpi strong { display: block; font-size: 24px; color: #1d2327; margin-top: 4px; }
                .shok-card-box { background: #fff; border: 1px solid #ddd; border-radius: 10px; padding: 20px; margin-bottom: 20px; }
                .shok-badge { display: inline-block; padding: 3px 10px; border-radius: 999px; font-size: 11.5px; font-weight: 700; }
                .shok-b-bronze { background: #F5E1CE; color: #7C3D12; }
                .shok-b-silver { background: #E6EBEF; color: #3D4852; }
                .shok-b-gold   { background: #FEF0C7; color: #92400E; }
                .shok-s-registered, .shok-s-verified { background: #DCFCE7; color: #166534; }
                .shok-s-winner { background: #FEF3C7; color: #92400E; border: 1px solid #F59E0B; }
                .shok-s-invalid { background: #FEE2E2; color: #991B1B; }
                .shok-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
                @media (max-width: 1100px) { .shok-kpi-grid { grid-template-columns: repeat(3, 1fr); } .shok-grid-2 { grid-template-columns: 1fr; } }
            </style>

            <h1>🎟️ پنل مدیریت کمپین و قرعه‌کشی فروشگاه شوک</h1>

            <?php if ( $msg ) : ?>
                <div class="notice notice-success is-dismissible"><p>
                    <?php
                    $msgs = array(
                        'updated'        => 'وضعیت کارت با موفقیت به‌روزرسانی شد.',
                        'generated'      => "تعداد {$n} شماره سریال کارت جدید با موفقیت تولید شد.",
                        'imported'       => "تعداد {$n} شماره سریال کارت با موفقیت وارد شد.",
                        'winner_picked'  => 'برنده با موفقیت ثبت شد! شماره سریال: ' . esc_html( $_GET['w'] ?? '' ),
                        'no_eligible'    => 'هیچ کارت واجد شرایطی در این دسته‌بندی برای قرعه‌کشی یافت نشد.',
                        'winner_updated' => 'اطلاعات برنده با موفقیت ذخیره شد.',
                        'sms_sent'       => "تعداد {$n} پیامک با موفقیت پردازش/ارسال شد.",
                        'settings_saved' => 'تنظیمات کمپین و پنل پیامک با موفقیت ذخیره شد.',
                    );
                    echo esc_html( $msgs[ $msg ] ?? 'عملیات انجام شد.' );
                    ?>
                </p></div>
            <?php endif; ?>

            <div class="shok-kpi-grid">
                <div class="shok-kpi"><span>کل کارت‌های ثبت‌شده</span><strong><?php echo number_format_i18n( $stats['total_entries'] ); ?></strong></div>
                <div class="shok-kpi k-bronze"><span>کارت‌های برنزی</span><strong><?php echo number_format_i18n( $stats['bronze'] ); ?></strong></div>
                <div class="shok-kpi k-silver"><span>کارت‌های نقره‌ای</span><strong><?php echo number_format_i18n( $stats['silver'] ); ?></strong></div>
                <div class="shok-kpi k-gold"><span>کارت‌های طلایی</span><strong><?php echo number_format_i18n( $stats['gold'] ); ?></strong></div>
                <div class="shok-kpi k-win"><span>برندگان (منتشرشده: <?php echo (int) $stats['published_win']; ?>)</span><strong><?php echo number_format_i18n( $stats['winners'] ); ?></strong></div>
                <div class="shok-kpi k-bad"><span>تلاش تکراری / نامعتبر</span><strong><?php echo number_format_i18n( $stats['blocked'] ); ?></strong></div>
            </div>

            <nav class="nav-tab-wrapper">
                <?php
                $tabs = array(
                    'entries'  => '📋 ثبت‌نام‌ها و خروجی اکسل',
                    'cards'    => '🎫 مدیریت سریال کارت‌ها (' . $stats['pool_total'] . ')',
                    'winners'  => '🏆 قرعه‌کشی و برندگان (' . $stats['winners'] . ')',
                    'attempts' => '🚫 تکراری و نامعتبر (' . $stats['blocked'] . ')',
                    'sms'      => '📩 پیامک و گزارش ارسال',
                    'settings' => '⚙️ تنظیمات و درگاه پیامک',
                );
                foreach ( $tabs as $slug => $label ) {
                    $url = admin_url( 'admin.php?page=shok-raffle&tab=' . $slug );
                    $cls = ( $tab === $slug ) ? 'nav-tab nav-tab-active' : 'nav-tab';
                    echo '<a href="' . esc_url( $url ) . '" class="' . esc_attr( $cls ) . '">' . esc_html( $label ) . '</a>';
                }
                ?>
            </nav>

            <div style="margin-top:20px;">
                <?php
                if ( $tab === 'entries' ) {
                    self::render_tab_entries();
                } elseif ( $tab === 'cards' ) {
                    self::render_tab_cards( $settings );
                } elseif ( $tab === 'winners' ) {
                    self::render_tab_winners();
                } elseif ( $tab === 'attempts' ) {
                    self::render_tab_attempts();
                } elseif ( $tab === 'sms' ) {
                    self::render_tab_sms( $settings );
                } elseif ( $tab === 'settings' ) {
                    self::render_tab_settings( $settings );
                }
                ?>
            </div>
        </div>
        <?php
    }

    private static function render_tab_entries() {
        global $wpdb;
        $t_entries = Shok_Raffle_DB::table_entries();
        $cat = isset( $_GET['cat'] ) ? sanitize_key( wp_unslash( $_GET['cat'] ) ) : '';
        $st  = isset( $_GET['st'] ) ? sanitize_key( wp_unslash( $_GET['st'] ) ) : '';
        $q   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';

        $where = array( '1=1' );
        $params = array();
        if ( in_array( $cat, array( 'bronze', 'silver', 'gold' ), true ) ) {
            $where[] = 'card_category = %s';
            $params[] = $cat;
        }
        if ( in_array( $st, array( 'registered', 'verified', 'winner', 'invalid' ), true ) ) {
            $where[] = 'status = %s';
            $params[] = $st;
        }
        if ( $q !== '' ) {
            $like = '%' . $wpdb->esc_like( shok_normalize_digits( $q ) ) . '%';
            $where[] = '(card_serial LIKE %s OR full_name LIKE %s OR mobile LIKE %s)';
            $params[] = $like;
            $params[] = $like;
            $params[] = $like;
        }
        $sql = "SELECT * FROM {$t_entries} WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT 200';
        $rows = empty( $params ) ? $wpdb->get_results( $sql ) : $wpdb->get_results( $wpdb->prepare( $sql, $params ) );

        $export_url = wp_nonce_url(
            admin_url( 'admin.php?page=shok-raffle&shok_admin_action=export_eligible_csv&cat=' . urlencode( $cat ) ),
            'shok_admin_export_eligible_csv'
        );
        ?>
        <div class="shok-card-box">
            <form method="get" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:16px;">
                <input type="hidden" name="page" value="shok-raffle">
                <input type="hidden" name="tab" value="entries">
                <input type="search" name="s" value="<?php echo esc_attr( $q ); ?>" placeholder="جستجو با سریال، نام یا موبایل..." style="min-width:240px;">
                <select name="cat">
                    <option value="">همه کارت‌ها</option>
                    <option value="bronze" <?php selected( $cat, 'bronze' ); ?>>برنزی</option>
                    <option value="silver" <?php selected( $cat, 'silver' ); ?>>نقره‌ای</option>
                    <option value="gold" <?php selected( $cat, 'gold' ); ?>>طلایی</option>
                </select>
                <select name="st">
                    <option value="">همه وضعیت‌ها</option>
                    <option value="registered" <?php selected( $st, 'registered' ); ?>>ثبت‌شده</option>
                    <option value="verified" <?php selected( $st, 'verified' ); ?>>تأییدشده</option>
                    <option value="winner" <?php selected( $st, 'winner' ); ?>>برنده</option>
                    <option value="invalid" <?php selected( $st, 'invalid' ); ?>>نامعتبر</option>
                </select>
                <button type="submit" class="button button-primary">فیلتر</button>
                <a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary" style="margin-right:auto;">📥 خروجی اکسل (CSV) واجدین شرایط</a>
            </form>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>شماره سریال</th>
                        <th>نوع کارت</th>
                        <th>نام و نام خانوادگی</th>
                        <th>شماره موبایل</th>
                        <th>وضعیت</th>
                        <th>پیامک</th>
                        <th>تاریخ ثبت</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ( empty( $rows ) ) : ?>
                        <tr><td colspan="9" style="text-align:center;padding:24px;">هنوز هیچ کارتی ثبت نشده است.</td></tr>
                    <?php else : foreach ( $rows as $r ) : ?>
                        <tr>
                            <td><?php echo (int) $r->id; ?></td>
                            <td><strong dir="ltr"><?php echo esc_html( $r->card_serial ); ?></strong></td>
                            <td><span class="shok-badge shok-b-<?php echo esc_attr( $r->card_category ); ?>"><?php echo esc_html( shok_category_label( $r->card_category ) ); ?></span></td>
                            <td><?php echo esc_html( $r->full_name ); ?></td>
                            <td dir="ltr"><?php echo esc_html( $r->mobile ); ?></td>
                            <td>
                                <span class="shok-badge shok-s-<?php echo esc_attr( $r->status ); ?>"><?php echo esc_html( shok_status_label( $r->status ) ); ?></span>
                                <?php if ( $r->prize_awarded ) echo '<br><small>🎁 ' . esc_html( $r->prize_awarded ) . '</small>'; ?>
                            </td>
                            <td><?php echo $r->sms_sent ? '✅ ارسال شد' : '—'; ?></td>
                            <td dir="ltr"><?php echo esc_html( $r->created_at ); ?></td>
                            <td>
                                <form method="post" style="display:inline-flex;gap:4px;">
                                    <?php wp_nonce_field( 'shok_admin_update_entry' ); ?>
                                    <input type="hidden" name="shok_admin_action" value="update_entry">
                                    <input type="hidden" name="entry_id" value="<?php echo (int) $r->id; ?>">
                                    <?php if ( $r->status !== 'verified' && $r->status !== 'winner' ) : ?>
                                        <button name="sub_action" value="verify" class="button button-small">تأیید</button>
                                    <?php endif; ?>
                                    <?php if ( $r->status !== 'invalid' ) : ?>
                                        <button name="sub_action" value="invalidate" class="button button-small">نامعتبر</button>
                                    <?php endif; ?>
                                    <button name="sub_action" value="delete" class="button button-small" onclick="return confirm('حذف شود؟')">حذف</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function render_tab_cards( $settings ) {
        global $wpdb;
        $t_cards = Shok_Raffle_DB::table_cards();
        $rows = $wpdb->get_results( "SELECT * FROM {$t_cards} ORDER BY id DESC LIMIT 100" );
        $export_url = wp_nonce_url( admin_url( 'admin.php?page=shok-raffle&shok_admin_action=export_pool_csv' ), 'shok_admin_export_pool_csv' );
        ?>
        <div class="shok-card-box">
            <p><strong>حالت اعتبارسنجی فعلی:</strong>
                <?php echo $settings['validation_mode'] === 'strict' ? '🔒 حالت سخت‌گیرانه (فقط سریال‌های موجود در لیست زیر مجاز هستند)' : '🔓 حالت باز (هر سریال یکتا پذیرفته می‌شود و تکراری‌ها مسدود می‌شوند — می‌توانید از تب تنظیمات به حالت سخت‌گیرانه تغییر دهید)'; ?>
            </p>
        </div>

        <div class="shok-grid-2">
            <div class="shok-card-box">
                <h2>تولید دسته‌ای شماره سریال کارت‌ها</h2>
                <form method="post">
                    <?php wp_nonce_field( 'shok_admin_generate_cards' ); ?>
                    <input type="hidden" name="shok_admin_action" value="generate_cards">
                    <table class="form-table">
                        <tr><th>نوع کارت</th><td>
                            <select name="card_category">
                                <option value="bronze">کارت برنزی (۱۰ میلیون)</option>
                                <option value="silver">کارت نقره‌ای (۳۰ میلیون)</option>
                                <option value="gold">کارت طلایی (۵۰ میلیون)</option>
                            </select>
                        </td></tr>
                        <tr><th>تعداد کارت</th><td><input type="number" name="card_count" value="100" min="1" max="1000"></td></tr>
                        <tr><th>پیشوند اختیاری</th><td><input type="text" name="card_prefix" placeholder="مثال: SHOK-G-" dir="ltr"></td></tr>
                    </table>
                    <button type="submit" class="button button-primary">تولید شماره سریال‌ها</button>
                </form>
            </div>

            <div class="shok-card-box">
                <h2>ورود دستی / لیست شماره سریال‌ها</h2>
                <form method="post">
                    <?php wp_nonce_field( 'shok_admin_import_cards' ); ?>
                    <input type="hidden" name="shok_admin_action" value="import_cards">
                    <p>
                        <select name="import_category">
                            <option value="bronze">کارت برنزی</option>
                            <option value="silver">کارت نقره‌ای</option>
                            <option value="gold">کارت طلایی</option>
                        </select>
                    </p>
                    <textarea name="serials_text" rows="5" class="large-text" dir="ltr" placeholder="هر خط یک شماره سریال (مثال: SHOK-B-0001)"></textarea>
                    <p><button type="submit" class="button button-secondary">افزودن به لیست سریال‌های معتبر</button></p>
                </form>
            </div>
        </div>

        <div class="shok-card-box">
            <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
                <h2 style="margin:0;">آخرین سریال‌های تعریف‌شده (۱۰۰ مورد اخیر)</h2>
                <a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary">📥 خروجی CSV سریال‌ها برای چاپ کارت</a>
            </div>
            <table class="widefat striped">
                <thead><tr><th>#</th><th>شماره سریال</th><th>نوع کارت</th><th>وضعیت استفاده</th><th>تاریخ ایجاد</th></tr></thead>
                <tbody>
                    <?php if ( empty( $rows ) ) : ?>
                        <tr><td colspan="5" style="text-align:center;padding:20px;">هنوز سریالی تولید نشده است. می‌توانید با فرم بالا ۱۰۰ کارت برنزی، نقره‌ای یا طلایی بسازید.</td></tr>
                    <?php else : foreach ( $rows as $r ) : ?>
                        <tr>
                            <td><?php echo (int) $r->id; ?></td>
                            <td><strong dir="ltr"><?php echo esc_html( $r->card_serial ); ?></strong></td>
                            <td><span class="shok-badge shok-b-<?php echo esc_attr( $r->card_category ); ?>"><?php echo esc_html( shok_category_label( $r->card_category ) ); ?></span></td>
                            <td><?php echo $r->is_used ? '✅ ثبت شده توسط مشتری' : '⏳ استفاده نشده'; ?></td>
                            <td dir="ltr"><?php echo esc_html( $r->created_at ); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function render_tab_winners() {
        global $wpdb;
        $t_entries = Shok_Raffle_DB::table_entries();
        $winners   = $wpdb->get_results( "SELECT * FROM {$t_entries} WHERE status = 'winner' ORDER BY id DESC" );
        $eligible  = $wpdb->get_results( "SELECT id, card_serial, card_category, full_name FROM {$t_entries} WHERE status IN ('registered','verified') ORDER BY id DESC LIMIT 200" );
        ?>
        <div class="shok-card-box">
            <h2>🎲 اجرای قرعه‌کشی تصادفی / ثبت برنده</h2>
            <form method="post">
                <?php wp_nonce_field( 'shok_admin_pick_winner' ); ?>
                <input type="hidden" name="shok_admin_action" value="pick_winner">
                <table class="form-table">
                    <tr>
                        <th>انتخاب سطح قرعه‌کشی</th>
                        <td>
                            <select name="draw_category">
                                <option value="gold">کارت‌های طلایی (جوایز ۳۰۰ / ۲۰۰ / ۱۰۰ میلیون تومان)</option>
                                <option value="silver">کارت‌های نقره‌ای (مبل با ناهارخوری / ناهارخوری / پک جهیزیه)</option>
                                <option value="bronze">کارت‌های برنزی (مبل ال / پک جهیزیه)</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>انتخاب دستی (اختیاری)</th>
                        <td>
                            <select name="manual_entry_id">
                                <option value="0">— انتخاب تصادفی از بین واجدین شرایط —</option>
                                <?php foreach ( $eligible as $e ) : ?>
                                    <option value="<?php echo (int) $e->id; ?>">
                                        <?php echo esc_html( "{$e->card_serial} — {$e->full_name} (" . shok_category_label( $e->card_category ) . ')' ); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>جایزه اختصاص‌داده‌شده</th>
                        <td>
                            <input type="text" name="prize_awarded" class="regular-text" required placeholder="مثال: پول نقد ۳۰۰٬۰۰۰٬۰۰۰ تومان" list="shokPrizePresets">
                            <datalist id="shokPrizePresets">
                                <option value="پول نقد ۳۰۰٬۰۰۰٬۰۰۰ تومان">
                                <option value="پول نقد ۲۰۰٬۰۰۰٬۰۰۰ تومان">
                                <option value="پول نقد ۱۰۰٬۰۰۰٬۰۰۰ تومان">
                                <option value="یک دست مبل با ناهارخوری">
                                <option value="سرویس ناهارخوری">
                                <option value="یک دست مبل ال">
                                <option value="پک جهیزیه">
                            </datalist>
                        </td>
                    </tr>
                    <tr>
                        <th>گزینه‌های انتشار و اطلاع‌رسانی</th>
                        <td>
                            <label><input type="checkbox" name="publish_now" value="1" checked> نمایش عمومی برنده در وب‌سایت</label><br>
                            <label><input type="checkbox" name="send_winner_sms" value="1" checked> ارسال پیامک تبریک برنده شدن به موبایل مشتری</label>
                        </td>
                    </tr>
                </table>
                <button type="submit" class="button button-primary button-hero">🏆 انتخاب و ثبت برنده</button>
            </form>
        </div>

        <div class="shok-card-box">
            <h2>لیست برندگان ثبت‌شده</h2>
            <table class="widefat striped">
                <thead>
                    <tr><th>شماره سریال</th><th>کارت</th><th>نام برنده</th><th>موبایل</th><th>جایزه و وضعیت انتشار</th><th>عملیات</th></tr>
                </thead>
                <tbody>
                    <?php if ( empty( $winners ) ) : ?>
                        <tr><td colspan="6" style="text-align:center;padding:22px;">هنوز برنده‌ای ثبت نشده است.</td></tr>
                    <?php else : foreach ( $winners as $w ) : ?>
                        <tr>
                            <td><strong dir="ltr"><?php echo esc_html( $w->card_serial ); ?></strong></td>
                            <td><span class="shok-badge shok-b-<?php echo esc_attr( $w->card_category ); ?>"><?php echo esc_html( shok_category_label( $w->card_category ) ); ?></span></td>
                            <td><strong><?php echo esc_html( $w->full_name ); ?></strong></td>
                            <td dir="ltr"><?php echo esc_html( $w->mobile ); ?></td>
                            <td>
                                <form method="post" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;">
                                    <?php wp_nonce_field( 'shok_admin_manage_winner' ); ?>
                                    <input type="hidden" name="shok_admin_action" value="manage_winner">
                                    <input type="hidden" name="entry_id" value="<?php echo (int) $w->id; ?>">
                                    <input type="text" name="prize_awarded" value="<?php echo esc_attr( $w->prize_awarded ); ?>" style="width:200px;">
                                    <label><input type="checkbox" name="is_published" value="1" <?php checked( $w->is_published, 1 ); ?>> منتشر در سایت</label>
                                    <button name="sub_action" value="save_prize" class="button button-small button-primary">ذخیره</button>
                                </form>
                            </td>
                            <td>
                                <form method="post" style="display:inline-flex;gap:4px;">
                                    <?php wp_nonce_field( 'shok_admin_manage_winner' ); ?>
                                    <input type="hidden" name="shok_admin_action" value="manage_winner">
                                    <input type="hidden" name="entry_id" value="<?php echo (int) $w->id; ?>">
                                    <button name="sub_action" value="send_sms" class="button button-small">📩 ارسال پیامک برنده</button>
                                    <button name="sub_action" value="revoke" class="button button-small" onclick="return confirm('لغو برنده؟')">لغو</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function render_tab_attempts() {
        global $wpdb;
        $t_attempts = Shok_Raffle_DB::table_attempts();
        $rows = $wpdb->get_results( "SELECT * FROM {$t_attempts} ORDER BY id DESC LIMIT 150" );
        $reasons = array(
            'duplicate'      => 'تلاش ثبت تکراری',
            'invalid_serial' => 'سریال نامعتبر (خارج از لیست)',
            'wrong_category' => 'عدم تطابق سطح کارت',
        );
        ?>
        <div class="shok-card-box">
            <h2>گزارش تلاش‌های تکراری و کارت‌های نامعتبر</h2>
            <table class="widefat striped">
                <thead><tr><th>شماره سریال</th><th>سطح انتخابی</th><th>نام</th><th>موبایل</th><th>دلیل مسدودسازی</th><th>IP</th><th>زمان</th></tr></thead>
                <tbody>
                    <?php if ( empty( $rows ) ) : ?>
                        <tr><td colspan="7" style="text-align:center;padding:22px;">هیچ تلاش تکراری یا نامعتبری ثبت نشده است.</td></tr>
                    <?php else : foreach ( $rows as $r ) : ?>
                        <tr>
                            <td><strong dir="ltr"><?php echo esc_html( $r->card_serial ); ?></strong></td>
                            <td><?php echo esc_html( shok_category_label( $r->card_category ) ); ?></td>
                            <td><?php echo esc_html( $r->full_name ); ?></td>
                            <td dir="ltr"><?php echo esc_html( $r->mobile ); ?></td>
                            <td><span class="shok-badge shok-s-invalid"><?php echo esc_html( $reasons[ $r->reason ] ?? $r->reason ); ?></span></td>
                            <td dir="ltr"><?php echo esc_html( $r->ip_address ); ?></td>
                            <td dir="ltr"><?php echo esc_html( $r->created_at ); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function render_tab_sms( $settings ) {
        global $wpdb;
        $t_sms = Shok_Raffle_DB::table_sms_log();
        $logs  = $wpdb->get_results( "SELECT * FROM {$t_sms} ORDER BY id DESC LIMIT 100" );
        ?>
        <div class="shok-grid-2">
            <div class="shok-card-box">
                <h2>📢 ارسال پیامک اطلاع‌رسانی زمان قرعه‌کشی</h2>
                <form method="post">
                    <?php wp_nonce_field( 'shok_admin_broadcast_sms' ); ?>
                    <input type="hidden" name="shok_admin_action" value="broadcast_sms">
                    <input type="hidden" name="broadcast_mode" value="draw">
                    <p>
                        <label><strong>گیرندگان (شرکت‌کنندگان واجد شرایط):</strong></label><br>
                        <select name="sms_category">
                            <option value="all">همه شرکت‌کنندگان واجد شرایط</option>
                            <option value="bronze">فقط دارندگان کارت برنزی</option>
                            <option value="silver">فقط دارندگان کارت نقره‌ای</option>
                            <option value="gold">فقط دارندگان کارت طلایی</option>
                        </select>
                    </p>
                    <p>
                        <label><strong>متن پیامک</strong> (متغیرها: <code>{name}</code> <code>{serial}</code> <code>{category}</code> <code>{draw_date}</code>)</label>
                        <textarea name="custom_message" rows="4" class="large-text"><?php echo esc_textarea( $settings['sms_tpl_draw'] ); ?></textarea>
                    </p>
                    <button type="submit" class="button button-primary" onclick="return confirm('پیامک اطلاع‌رسانی به شرکت‌کنندگان ارسال شود؟')">ارسال پیامک گروهی</button>
                </form>
            </div>

            <div class="shok-card-box">
                <h2>🧪 ارسال پیامک تستی</h2>
                <p>درگاه فعال فعلی: <strong><?php echo esc_html( strtoupper( $settings['sms_gateway'] ) ); ?></strong></p>
                <form method="post">
                    <?php wp_nonce_field( 'shok_admin_broadcast_sms' ); ?>
                    <input type="hidden" name="shok_admin_action" value="broadcast_sms">
                    <input type="hidden" name="broadcast_mode" value="test">
                    <p><input type="text" name="test_mobile" class="regular-text" dir="ltr" placeholder="09123456789" required></p>
                    <p><textarea name="custom_message" rows="3" class="large-text" required>پیامک تستی سیستم قرعه‌کشی فروشگاه شوک</textarea></p>
                    <button type="submit" class="button button-secondary">ارسال پیامک تست</button>
                </form>
            </div>
        </div>

        <div class="shok-card-box">
            <h2>گزارش پیامک‌های ارسال‌شده</h2>
            <table class="widefat striped">
                <thead><tr><th>موبایل</th><th>نوع</th><th>درگاه</th><th>وضعیت</th><th>متن پیامک</th><th>پاسخ درگاه</th><th>زمان</th></tr></thead>
                <tbody>
                    <?php if ( empty( $logs ) ) : ?>
                        <tr><td colspan="7" style="text-align:center;padding:20px;">هنوز پیامکی ثبت نشده است.</td></tr>
                    <?php else : foreach ( $logs as $l ) : ?>
                        <tr>
                            <td dir="ltr"><?php echo esc_html( $l->mobile ); ?></td>
                            <td><?php echo esc_html( $l->sms_type ); ?></td>
                            <td><?php echo esc_html( $l->gateway ); ?></td>
                            <td><span class="shok-badge <?php echo $l->status === 'failed' ? 'shok-s-invalid' : 'shok-s-verified'; ?>"><?php echo esc_html( $l->status ); ?></span></td>
                            <td style="max-width:300px;white-space:pre-line;"><?php echo esc_html( $l->message ); ?></td>
                            <td style="max-width:200px;word-break:break-word;"><small><?php echo esc_html( $l->response_text ); ?></small></td>
                            <td dir="ltr"><?php echo esc_html( $l->created_at ); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
        <?php
    }

    private static function render_tab_settings( $settings ) {
        ?>
        <div class="shok-card-box">
            <h2>تنظیمات کمپین، فروشگاه و اتصال به درگاه پیامک ایرانی</h2>
            <form method="post">
                <?php wp_nonce_field( 'shok_admin_save_settings' ); ?>
                <input type="hidden" name="shok_admin_action" value="save_settings">
                <table class="form-table">
                    <tr>
                        <th>نحوه اعتبارسنجی شماره سریال کارت</th>
                        <td>
                            <select name="validation_mode">
                                <option value="open" <?php selected( $settings['validation_mode'], 'open' ); ?>>حالت باز — پذیرش هر سریال یکتا و جلوگیری از ثبت تکراری</option>
                                <option value="strict" <?php selected( $settings['validation_mode'], 'strict' ); ?>>حالت سخت‌گیرانه — فقط سریال‌های تولید/واردشده در تب «مدیریت سریال کارت‌ها»</option>
                            </select>
                        </td>
                    </tr>
                    <tr>
                        <th>متن تاریخ و زمان قرعه‌کشی</th>
                        <td><input type="text" name="draw_date_text" class="large-text" value="<?php echo esc_attr( $settings['draw_date_text'] ); ?>"></td>
                    </tr>
                    <tr>
                        <th>آدرس فروشگاه شوک</th>
                        <td><textarea name="store_address" rows="2" class="large-text"><?php echo esc_textarea( $settings['store_address'] ); ?></textarea></td>
                    </tr>
                    <tr>
                        <th>لینک گوگل مپ و مختصات</th>
                        <td>
                            <input type="url" name="store_map_url" class="regular-text" dir="ltr" value="<?php echo esc_attr( $settings['store_map_url'] ); ?>"><br><br>
                            عرض جغرافیایی (Lat): <input type="text" name="store_lat" dir="ltr" style="width:130px" value="<?php echo esc_attr( $settings['store_lat'] ); ?>">
                            طول جغرافیایی (Lng): <input type="text" name="store_lng" dir="ltr" style="width:130px" value="<?php echo esc_attr( $settings['store_lng'] ); ?>">
                        </td>
                    </tr>
                    <tr><th colspan="2"><hr><h3>تنظیمات درگاه پیامک (SMS Gateway)</h3></th></tr>
                    <tr>
                        <th>درگاه پیامک</th>
                        <td>
                            <select name="sms_gateway">
                                <option value="test" <?php selected( $settings['sms_gateway'], 'test' ); ?>>حالت آزمایشی / Test Mode (ثبت در گزارش بدون ارسال واقعی)</option>
                                <option value="kavenegar" <?php selected( $settings['sms_gateway'], 'kavenegar' ); ?>>کاوه‌نگار (Kavenegar)</option>
                                <option value="melipayamak" <?php selected( $settings['sms_gateway'], 'melipayamak' ); ?>>ملی‌پیامک (Melipayamak)</option>
                                <option value="ippanel" <?php selected( $settings['sms_gateway'], 'ippanel' ); ?>>فرازاس‌ام‌اس / IPPanel</option>
                                <option value="smsir" <?php selected( $settings['sms_gateway'], 'smsir' ); ?>>SMS.ir</option>
                            </select>
                        </td>
                    </tr>
                    <tr><th>API Key (کاوه‌نگار / IPPanel / SMS.ir)</th><td><input type="text" name="sms_api_key" class="regular-text" dir="ltr" value="<?php echo esc_attr( $settings['sms_api_key'] ); ?>"></td></tr>
                    <tr><th>نام کاربری و رمز عبور (ملی‌پیامک)</th><td>
                        <input type="text" name="sms_username" dir="ltr" placeholder="Username" value="<?php echo esc_attr( $settings['sms_username'] ); ?>">
                        <input type="password" name="sms_password" dir="ltr" placeholder="Password" value="<?php echo esc_attr( $settings['sms_password'] ); ?>">
                    </td></tr>
                    <tr><th>شماره خط ارسال‌کننده (Sender)</th><td><input type="text" name="sms_sender" dir="ltr" placeholder="3000xxxx" value="<?php echo esc_attr( $settings['sms_sender'] ); ?>"></td></tr>
                    <tr><th>قالب پیامک تأیید ثبت کارت</th><td><textarea name="sms_tpl_register" rows="3" class="large-text"><?php echo esc_textarea( $settings['sms_tpl_register'] ); ?></textarea></td></tr>
                    <tr><th>قالب پیامک اطلاع‌رسانی زمان قرعه‌کشی</th><td><textarea name="sms_tpl_draw" rows="3" class="large-text"><?php echo esc_textarea( $settings['sms_tpl_draw'] ); ?></textarea></td></tr>
                    <tr><th>قالب پیامک اعلام برنده</th><td><textarea name="sms_tpl_winner" rows="3" class="large-text"><?php echo esc_textarea( $settings['sms_tpl_winner'] ); ?></textarea></td></tr>
                </table>
                <p><button type="submit" class="button button-primary button-large">ذخیره تنظیمات</button></p>
            </form>
        </div>
        <?php
    }
}
