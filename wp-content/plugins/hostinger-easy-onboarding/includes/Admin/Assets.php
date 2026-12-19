<?php

namespace Hostinger\EasyOnboarding\Admin;

use Hostinger\Admin\Menu;
use Hostinger\EasyOnboarding\Helper;
use Hostinger\EasyOnboarding\Rest\StepRoutes;
use Hostinger\WpHelper\Utils;
use Hostinger\WpMenuManager\Menus;

defined( 'ABSPATH' ) || exit;

/**
 * Class Hostinger_Admin_Assets
 *
 * Handles the enqueueing of styles and scripts for the Hostinger admin pages.
 */
class Assets {
    /**
     * Dashboard address that translated sentences linking to it embed verbatim.
     */
    private const TRANSLATED_HPANEL_URL = 'https://hpanel.hostinger.com';

    /**
     * @var Helper Instance of the Hostinger_Helper class.
     */
    private Helper $helper;

    /**
     * @var Utils
     */
    private Utils $utils;

    public function __construct() {
        $this->helper = new Helper();
        $this->utils  = new Utils();

        add_action( 'admin_enqueue_scripts', array( $this, 'admin_styles' ) );
        add_action( 'admin_enqueue_scripts', array( $this, 'admin_scripts' ) );
        add_action( 'enqueue_block_editor_assets', array( $this, 'gutenberg_edit_pages' ) );
        add_filter( 'script_loader_tag', array( $this, 'add_module_type_to_script' ), 10, 2 );
    }

    public function add_module_type_to_script( string $tag, string $handle ): string {
        if ( $handle === 'hostinger_easy_onboarding_main_scripts' ) {
            return str_replace( '<script ', '<script type="module" ', $tag );
        }

        return $tag;
    }

    /**
     * Enqueues styles for the Hostinger admin pages.
     */
    public function admin_styles(): void {
        if ( $this->is_onboarding_admin_page() ) {

            wp_enqueue_style(
                'hostinger_easy_onboarding_main_styles',
                HOSTINGER_EASY_ONBOARDING_ASSETS_URL . '/css/main.min.css',
                array(),
                HOSTINGER_EASY_ONBOARDING_VERSION
            );

            $hide_notices = '.notice { display: none !important; }';
            wp_add_inline_style( 'hostinger_easy_onboarding_main_styles', $hide_notices );
        }

        wp_enqueue_style( 'hostinger_easy_onboarding_global_styles', HOSTINGER_EASY_ONBOARDING_ASSETS_URL . '/css/global.min.css', array(), HOSTINGER_EASY_ONBOARDING_VERSION );

        if ( $this->helper->is_preview_domain() && is_user_logged_in() ) {
            wp_enqueue_style( 'hostinger_easy_onboarding_preview_styles', HOSTINGER_EASY_ONBOARDING_ASSETS_URL . '/css/hts-preview.min.css', array(), HOSTINGER_EASY_ONBOARDING_VERSION );
        }

        if ( is_plugin_active( 'wpforms/wpforms.php' ) ) {
            $hide_wp_forms_counter = '.wp-admin #wpadminbar .wpforms-menu-notification-counter { display: none !important; }';
            wp_add_inline_style( 'hostinger_easy_onboarding_global_styles', $hide_wp_forms_counter );
        }
        if ( is_plugin_active( 'googleanalytics/googleanalytics.php' ) ) {
            $hide_wp_forms_notification = '.wp-admin .monsterinsights-menu-notification-indicator { display: none !important; }';
            wp_add_inline_style( 'hostinger_easy_onboarding_global_styles', $hide_wp_forms_notification );
        }

        if ( is_plugin_active( 'woocommerce/woocommerce.php' ) && ! is_plugin_active( 'woocommerce-payments/woocommerce-payments.php' ) ) {
            $hide_woo_payments_menu = '.wp-admin #toplevel_page_wc-admin-path--payments-connect, .wp-admin #toplevel_page_wc-admin-path--wc-pay-welcome-page { display: none !important; }';
            wp_add_inline_style( 'hostinger_easy_onboarding_global_styles', $hide_woo_payments_menu );
        }

        $this->customize_astra_sites();
    }

    /**
     * Enqueues scripts for the Hostinger admin pages.
     */
    public function admin_scripts(): void {
        if ( $this->is_onboarding_admin_page() ) {
            wp_enqueue_script(
                'hostinger_easy_onboarding_main_scripts',
                HOSTINGER_EASY_ONBOARDING_ASSETS_URL . '/js/main.min.js',
                array(
                    'jquery',
                    'wp-i18n',
                ),
                HOSTINGER_EASY_ONBOARDING_VERSION,
                false
            );

            $all_plugins = get_plugins();

            $update_plugins = get_site_transient( 'update_plugins' );
            $plugin_updates = ( $update_plugins instanceof \stdClass && ! empty( $update_plugins->response ) )
                ? $update_plugins->response
                : array();

            $edit_site_url = $this->helper->get_edit_site_url();

            $themes = wp_get_themes();

            $active_theme = wp_get_theme();

            $current_user = wp_get_current_user();

            $localize_data = array(
                'current_user'            => array(
                    'first_name' => $current_user->user_firstname,
                ),
                'promotional_link'        => $this->helper->get_promotional_link_url( get_locale() ),
                'completed_steps'         => get_option( 'hostinger_onboarding_steps', array() ),
                'list_visibility'         => get_option( StepRoutes::LIST_VISIBILITY_OPTION, 1 ),
                'site_url'                => get_site_url(),
                'edit_site_url'           => $edit_site_url,
                'cta_site_edit'           => $this->helper->get_edit_site_url(),
                'plugin_url_path'         => HOSTINGER_EASY_ONBOARDING_PLUGIN_URL,
                'admin_url'               => admin_url( 'admin-ajax.php' ),
                'admin_path'              => parse_url( admin_url(), PHP_URL_PATH ),
                'user_locale'             => get_user_locale(),
                'plugin_assets_url'       => HOSTINGER_EASY_ONBOARDING_ASSETS_URL,
                'reseller_domain'         => $this->helper->get_reseller_domain(),
                'plugin_url'              => $this->helper->get_hostinger_plugin_url(),
                'reach_banner'            => $this->helper->get_reach_banner_status(),
                'ai_domain_query'         => $this->helper->get_ai_domain_query(),
                'translations'            => array(
                    'hostinger_easy_onboarding_create_website'                                       => __( 'How to Create a WordPress Website in 10 Minutes Using Hostinger', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_installation_failed'                                  => __( 'Installation failed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_theme_has_been_succesfully_activated'                 => __( 'Theme has been succesfully activated', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_theme_has_been_succesfully_installed'                 => __( 'Theme has been succesfully installed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_theme_has_been_succesfully_installed_and_activated'   => __( 'Theme has been succesfully installed and activated', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_setting_up'                                           => __( 'Setting up...', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_theme_sucessfully_installed'                          => __( 'Theme sucessfully installed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plugin_sucessfully_installed'                         => __( 'Plugin sucessfully installed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_theme_sucessfully_activated'                          => __( 'Theme sucessfully activated', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plugin_sucessfully_activated'                         => __( 'Plugin sucessfully activated', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plugin_has_been_succesfully_installed_and_activated'  => __( 'Plugin has been succesfully installed and activated', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_theme_installation_failed'                            => __( 'Theme installation failed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plugin_installation_failed'                           => __( 'Plugin installation failed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_theme_activation_failed'                              => __( 'Theme activation failed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plugin_activation_failed'                             => __( 'Plugin activation failed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_black_friday_not_interested'                          => __( 'Not interested', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_black_friday_get_deal'                                => __( 'Get deal', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_reach_banner_title'                                   => __( 'Turn site visitors into loyal customers', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_reach_banner_description'                             => __( 'Collect emails from forms on your site and start sending on-brand email campaigns, powered by AI. Start free.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_reach_get_started'                                    => __( 'Install plugin', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_reach_activate_plugin'                                => __( 'Activate plugin', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_reach_not_interested'                                 => __( 'Not interested', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_black_friday_you_will_love_these_deals'               => __( 'You\'ll love these great deals that were handpicked just for you.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_biggest_cyber_monday_sale'                            => __( 'The biggest ever <span style="color: #8C85FF">Cyber Monday</span> sale!', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_biggest_black_friday_sale'                            => __( 'The biggest ever <span style="color: #8C85FF">Black Friday</span> sale!', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_the_biggest_every_white_friday_sale'                  => __( 'The biggest ever <span style="color: #8C85FF">White Friday</span> sale!', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_the_biggest_ever_amazing_friday_sale'                 => __( 'The biggest ever <span style="color: #8C85FF">Amazing Friday</span> sale!', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_the_biggest_ever_blessed_friday_sale'                 => __( 'The biggest ever <span style="color: #8C85FF">Blessed Friday</span> sale!', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_the_biggest_ever_end_of_the_year_sale'                => __( 'The biggest ever <span style="color: #8C85FF">End of the year</span> sale!', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_online_store_setup'                                   => __( 'Online store setup', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_preview_website'                                      => __( 'Preview website', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_continue'                                             => __( 'Continue', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_market_your_business'                                 => __( 'Market your business', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_manage_shipping'                                      => __( 'Manage shipping', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_run_email_marketing_campaigns'                        => __( 'Run email marketing campaigns', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_run_email_marketing_campaigns_description'            => __( 'Expand your audience with the help of Omnisend. Create email campaigns that drive sales.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_ship_products_with_ease'                              => __( 'Ship products with ease', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_shipping_methods'                                     => __( 'Shipping methods', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_try_omnisend'                                         => __( 'Try Omnisend', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_your_store_name'                                      => __( 'Your store name', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_your_business_email'                                  => __( 'Your business email', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_where_is_your_store'                                  => __( 'Where is your store located?', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_what_products_what_do_you_sell'                       => __( 'What type of products or services will you sell?', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_ship_products_with_ease_description'                  => __( 'Choose the ways you\'d like to ship orders to customers. You can always add others later.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_getting_features_ready'                               => __( 'Getting your features ready', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_your_progress'                                        => __( 'Your progress', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_store_info'                                           => __( 'Setup my online store', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_set_up_payment_method'                                => __( 'Set up payment method', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_first_product'                                    => __( 'Add your first product', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_first_product_or_service'                         => __( 'Add your first product or service', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_first_product_or_service_description'             => __( 'Sell products, services, and digital downloads. Set up and customize each item to fit your business needs.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_setup_google_site_kit'                                => __( 'Setup Google Site Kit', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_setup_google_site_kit_description'                    => __( 'Increase your sites visibility by enabling its discoverability in the Google search engine.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_start_earning'                                        => __( 'Start earning', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_connect_your_domain_to_hostinger'                     => __( 'Connect your domain to Hostinger', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_wait_for_domain_propagation'                          => __( 'Wait for domain propagation', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_nameserver'                                           => __( 'Nameserver', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_connect_your_domain_to_hostinger'                     => __( 'Connect your domain to Hostinger', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_connect_your_domain_description_step_one'             => __( 'You can connect a domain to Hostinger by changing the nameservers. Different domain providers are have unique procedures for changing nameservers. Here are Hostinger\'s nameservers:', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_connect_your_domain_description_step_two'             => __( ' Learn how to connect your domain to Hostinger by watching this tutorial on YouTube for a step-by-step guide:', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_how_to_point_domain_nameservers'                      => __( 'How to Point Domain Name to Web Hosting', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_play_on_youtube'                                      => __( 'Play on YouTube', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_share_your_referral_link'                             => __( 'Share your referral link with friends and family and <strong>receive 20% commission</strong> for every successful referral.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_invite_friend'                                        => __( 'Invite a Friend, Earn Up to $100', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_create_a_logo_description'                            => __( 'Adding a logo is a great way to personalize a website or add branding information. You can use your existing logo or create a new one using the <a href="https://logo.hostinger.com/?ref=wordpress-onboarding" style="text-decoration:none; font-weight:bold; color:#673de6">AI Logo Maker.</a>', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_upload_your_logo'                                     => __( 'Upload your logo', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_welcome_to_wordpress_title'                           => __( '👋 Welcome to WordPress', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_website_url'                                          => __( 'Website URL', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_get_domain_description_step_one'                      => __( 'Your website is already published and can be accessed using Hostinger free temporary subdomain right now. Here is the current URL of your website:', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_get_domain_description_step_two'                      => __( 'You need to purchase a domain for your website before the preview domain becomes inaccessible. Find a desired website name using a <a style="text-decoration:none; font-weight:bold; color:#673de6" target="_blank" href="https://hpanel.hostinger.com/domains/domain-checker" >domain name searcher.</a >', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_go_to_customize_page_description'                     => __( 'In the left sidebar, click Appearance to expand the menu. In the Appearance section, click Customize. The Customize page will open.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_edit_post_description'                                => __( 'Edit post description', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_upload_an_image'                                      => __( 'Upload an image', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_edit_site_title'                                      => __( 'Edit site title', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_cancel'                                               => __( 'Cancel', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_a_new_page'                                       => __( 'Add a new page', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_connect_your_domain'                                  => __( 'Connect your domain', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_create_a_logo_title'                                  => __( 'Create a logo', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_go_to_customize_page_title'                           => __( 'Go to the Customize page', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_upload_your_logo_title'                               => __( 'Upload your logo', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_upload_your_logo_description'                         => __( 'In the left sidebar, click Site Identity, then click on the Select Site Icon button. Here, you can upload your brand logo.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_take_me_there'                                        => __( 'Take me there', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_get_started'                                          => __( 'Get started!', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_skip'                                                 => __( 'Skip', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_setup_my_online_store'                                => __( 'Setup my online store', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_setup_my_online_store_description'                    => __( 'Enter your store details so we can help you set up your online store faster.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_your progress'                                        => __( 'Your progress', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_complete'                                             => __( 'Complete', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_congrats_all_completed'                               => __( 'Congrats, you\'re ready to show off your site!', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_customize_your_sites'                                 => __( 'Customize the way your site looks and start welcoming visitors.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_setup_website'                                        => __( 'Setup website', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_online_store_almost_there'                            => __( '<strong>Almost there!</strong> Just a few more steps to get your site ready for online success.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_completed_steps'                                      => __( 'Completed steps', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_onboarding'                                           => __( 'Onboarding', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_show_list'                                            => __( 'Show list', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_tutorials'                                            => __( 'Tutorials', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hide_list'                                            => __( 'Hide list', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_edit_site'                                            => __( 'Edit site', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_installed'                                            => __( 'Installed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_finish_setting_up_plugins'                            => __( 'Now <strong>finish setting up</strong> the plugins you\'ve installed.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_view_plugins'                                         => __( 'View plugins', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_done_setting_up_online_store'                         => __( 'You\'re done setting up your online store!', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_view_completed'                                       => __( 'View completed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hide_completed'                                       => __( 'Hide completed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_connect_domain_now'                                   => __( 'Connect domain now', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_got_it'                                               => __( 'Got it!', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_go_to_posts_title'                                    => __( 'Go to Posts', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_go_to_posts_description'                              => __( 'In the left sidebar, find the Posts button. Click on the All Posts button and find the post for which you want to change the description.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_edit_post_title'                                      => __( 'Edit post', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_edit_post_description'                                => __( 'Hover over the chosen post to see the options menu. Click on the Edit button to open the post editor.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_edit_description_title'                               => __( 'Edit description', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_edit_description_description'                         => __( 'You can see the whole post in the editor. Find the description part and change it to your preferences.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_find_the_media_page_title'                            => __( 'Find the Media page', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_find_the_media_page_description'                      => __( 'In the left sidebar, find the Media button. Click on the Library button to see all the images you have uploaded to your website.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_upload_an_image_title'                                => __( 'Upload an image', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_upload_an_image_description'                          => __( 'To upload a new image, click on Add New button on the Media Library page and select files.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_edit_an_image_title'                                  => __( 'Edit an image', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_edit_an_image_description'                            => __( 'If you wish to edit the image, click on the chosen image and click the Edit Image button. You can now crop, rotate, flip or scale the selected image.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_go_to_the_customize_page_title'                       => __( 'Go to the Customize page', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_go_to_the_customize_page_description'                 => __( 'In the left sidebar, click Appearance to expand the menu. In the Appearance section, click Customize. The Customize page will open.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_access_site_identity_and_edit_title_title'            => __( 'Access site identity and edit title', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_access_site_identity_and_edit_title_description'      => __( 'In the left sidebar, click Site Identity and edit your site title.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_a_new_page_title'                                 => __( 'Add a new page', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_plugin'                                           => __( 'Add plugin', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add'                                                  => __( 'Add', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plugin_added'                                         => __( 'Added', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plugin_configure'                                     => __( 'Configure', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_connect'                                              => __( 'Connect', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_dismiss'                                              => __( 'Dismiss', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_generate_content'                                     => __( 'Generate content', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plugin_installed'                                     => __( 'Installed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_generate_content_with_ai'                             => __( 'Generate content with AI', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_generate_content_with_ai_description'                 => __( 'Get images, text, and SEO keywords created for you instantly – try <strong>AI Content Creator</strong>.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_run_amazon_affiliate_site'                            => __( 'Run an Amazon Affiliate site', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_run_amazon_affiliate_site_description'                => __( 'Connect your <strong>Amazon Associate</strong> account to fetch API details.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plugin_activate'                                      => __( 'Activate', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_a_new_page_description'                           => __( 'In the left sidebar, find the Pages menu and click on Add New button. You will see the WordPress page editor. Each paragraph, image, or video in the WordPress editor is presented as a "block" of content.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_title_title'                                      => __( 'Add a title', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_back'                                                 => __( 'Back', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboaring_payment_plugins'                                       => __( 'Payment plugins', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboaring_shipping_plugins'                                      => __( 'Shipping plugins', 'hostinger-easy-onboarding' ),
                    'hostinger_start_creating_your_site'                                             => __( 'Start creating your site', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_create_with_ai'                                       => __( 'Create a website with AI', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_payment_settings'                                     => __( 'Payment settings', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_set_up_payments'                                      => __( 'Set up payments', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_credit_debit_card'                                    => __( '(Credit/Debit card)', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_recommended_for_you'                                  => __( 'Recommended for you', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_other'                                                => __( 'Other', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_cash_on_delivery'                                     => __( 'Cash on delivery', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_cash_on_delivery_description'                         => __( 'Take payments in cash upon delivery.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_direct_bank_transfer'                                 => __( 'Direct bank transfer', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_direct_bank_transfer_description'                     => __( 'Take payments via bank transfer.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_free_shipping'                                        => __( 'Free shipping', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_free_shipping_description'                            => __( 'Free shipping is a great way to increase conversions.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_flat_rate'                                            => __( 'Flat rate', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_flat_rate_description'                                => __( 'Charge a fixed rate for shipping regardless of the order.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_local_pickup'                                         => __( 'Local pickup', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_local_pickup_description'                             => __( 'Allow customers to pick up orders themselves.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_shipping_settings'                                    => __( 'Shipping settings', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_manage_shipping'                                      => __( 'Manage shipping', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_current_zone'                                         => __( 'Current zone', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_shipping_option'                                      => __( 'Shipping option', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_free_shipping_requires'                               => __( 'Free shipping requires', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_most_popular'                                         => __( 'Most popular', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_are_goods_taxable'                                    => __( 'Is shipping cost taxable?', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_minimum_spend_free_shipping'                          => __( 'Minimum spend for free shipping', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_no_requirement'                                       => __( 'No requirement', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_minimum_order_amount'                                 => __( 'A minimum order amount', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_valid_coupon'                                         => __( 'A valid free shipping coupon', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_min_amount_or_coupon'                                 => __( 'A minimum order amount OR coupon', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_min_amount_and_coupon'                                => __( 'A minimum order amount AND coupon', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_shipping_cost'                                        => __( 'Shipping cost', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_pickup_cost'                                          => __( 'Pickup cost', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_finish'                                               => __( 'Finish', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_view_more'                                            => __( 'View more', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_view_less'                                            => __( 'View less', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_shipping_method'                                  => __( 'Add shipping method', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_shipping_method_saved'                                => __( 'Shipping method saved successfully!', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_set_up_your_site'                                     => __( 'Set up your site', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_shipping_without_additional_plugins'              => __( 'You can also set up a shipping method without installing additional plugins.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_or_use_payment_plugins'                               => __( 'Or use payment plugins', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_or_use_shipping_plugins'                              => __( 'Or use shipping plugins', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_use_built_in_shipping_methods'                        => __( '<strong>Use built-in shipping methods</strong> - no extra plugins needed.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_use_built_in_payment_methods'                         => __( '<strong>Use built-in payment methods</strong> - no extra plugins needed.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_title_description'                                => __( 'Add the title of the page, for example, About. Click the Add Title text to open the text box where you will add your title. The title of your page should be descriptive of the information the page will have.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_content_title'                                    => __( 'Add content', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_content_description'                              => __( 'Content can be anything you wish, for example, text, images, videos, tables, and lots more. Click on a plus sign and choose any block you want to add to the page.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_publish_the_page_title'                               => __( 'Publish the page', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_set_up_site_kit'                                      => __( 'Set up Site Kit', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_set_up_shipping'                                      => __( 'Set up shipping', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_continue_setup'                                       => __( 'Continue setup', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_yes_skip_step'                                        => __( 'Yes, skip step', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_google_site_kit_not_needed'                           => __( 'Google Site Kit is an essential plugin that makes sure that potential visitors can find your site on Google.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_are_you_sure'                                         => __( 'Are you sure?', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_connect_domain_first'                                 => __( 'Connect your domain first', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_publish_the_page_description'                         => __( 'Before publishing, you can preview your created page by clicking on the Preview button. If you are happy with the result, click the Publish button.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_get_a_domain_title'                                   => __( 'Get a domain', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_how_to_build_effective_landing_page'                  => __( 'How to Build an EFFECTIVE Landing Page with WordPress (2024)', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_connect_your_domain_to_hostinger_title'               => __( 'Connect your domain to Hostinger', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_how_to_make_website'                                  => __( 'How to Make a Website (2024): Simple, Quick, & Easy Tutorial', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_wait_for_domain_propagation_description'              => __( 'Domain propagation can take up to 24 hours. Your domain will propagate automatically, and you don\'t need to take any action during this time.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_how_to_create_wordpress_contact_us_page'              => __( 'How to Create a WordPress Contact Us Page', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_i_bought_domain_now_what'                             => __( 'I Bought a Domain, Now What?', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_how_to_create_coming_soon_page'                       => __( 'How to Create Your Coming Soon Page in WordPress (2024)', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_how_to_get_maximum_wordpress_optimization'            => __( 'LiteSpeed Cache: How to Get 100% WordPress Optimization', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_how_to_backup_wordpress_site'                         => __( 'How to Back Up a WordPress Site', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_how_to_import_images_to_wordpress_website'            => __( 'How to Import Images Into WordPress Website', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_how_to_setup_wordpress_smtp'                          => __( 'How to Set Up WordPress SMTP', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_knowledge_base'                                       => __( 'Knowledge Base', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_find_answers_in_knowledge_base'                       => __( 'Find the answers you need in our Knowledge Base', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_help_center'                                          => __( 'Help Center', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_wordpress_tutorials'                                  => __( 'WordPress tutorials', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_learn_wordpress'                                      => __( 'Learn WordPress', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hostinger_academy'                                    => __( 'Hostinger Academy', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hub_footer_title'                                     => __( 'Hostinger Hub', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hub_footer_version'                                   => __( 'Version', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hub_footer_academy'                                   => __( 'Hostinger Academy', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hub_footer_wp_tutorials'                              => __( 'WP tutorials', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hub_footer_knowledge_base'                            => __( 'Knowledge base', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_setup_page_confirmation_text'                         => __( 'Opt-in to receive tips, discounts, and recommendations from the WooCommerce team directly in your inbox.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_tell_us_about_your_business'                          => __( 'Tell us a bit about your business', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_tell_us_about_your_business_description'              => __( 'We\'ll use this information to help you set up your store faster.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_get_in_touch_with_live_specialists'                   => __( 'Get in touch with our live specialists', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_welcome_to_wordpress'                                 => __( 'Welcome to WordPress!', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_follow_steps_complete_setup'                          => __( 'Follow these steps to complete your setup', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_this_field_is_required'                               => __( 'This field is required', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_preview_site_button_title'                            => __( 'Preview site', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_edit_site_button_title'                               => __( 'Edit site', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_how_to_make_website'                                  => __( 'How to Make a Website (2024): Simple, Quick, & Easy Tutorial', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_title'                                        => __( 'Hosting', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_plan'                                         => __( 'Hosting plan', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_expires_on'                                           => __( 'Expires on', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_expired'                                              => __( 'Expired', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_active'                                               => __( 'Active', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_renew'                                                => __( 'Renew', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_manage'                                               => __( 'Manage', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_disk_usage_limit_almost_reached'                      => __( 'Disk usage limit almost reached', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_disk_usage_limit_reached'                             => __( 'Disk usage limit reached', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_inodes_limit_almost_reached'                          => __( 'File limit almost reached', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_inodes_limit_reached'                                 => __( 'File limit reached', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_database_limit_almost_reached'                        => __( 'Database limit almost reached', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_database_limit_reached'                               => __( 'Database limit reached', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain'                                               => __( 'Domain', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_suspended'                                            => __( 'Suspended', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_not_connected'                                        => __( 'Not connected', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_learn_more'                                           => __( 'Learn more', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_temporary'                                            => __( 'Temporary', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_not_purchased'                                        => __( 'Not purchased', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_registered_at_another_provider'                       => __( 'Registered at another provider', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_being_reviewed'                                       => __( 'Being reviewed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_registration_didnt_work'                              => __( 'Registration didn\'t work', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_registering'                                          => __( 'Registering', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_finish_registration'                                  => __( 'Finish registration', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_loading'                                              => __( 'Loading…', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_check_guide'                                          => __( 'Check guide', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_change_domain'                                        => __( 'Connect domain', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_buy_domain'                                           => __( 'Buy domain', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_not_registered'                                       => __( 'Not registered', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_restore'                                              => __( 'Restore', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_needs_setup'                                   => __( 'Domain needs setup', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_transfer'                                             => __( 'Transfer', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_try_again'                                            => __( 'Try again', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_pending_email_verification'                           => __( 'Pending email verification', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_pending_phone_verification'                           => __( 'Pending phone verification', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_verify_phone'                                         => __( 'Verify phone', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_more_info'                                            => __( 'More info', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_something_went_wrong'                                 => __( 'Something went wrong', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_apply_minimum_order_rule_before_discount'             => __( 'Apply minimum order rule before discount', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_continue'                                             => __( 'Continue', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_create_with_ai_description'                           => __( 'Let AI build a website that fit your business needs.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_add_plugins'                                          => __( 'Add plugins to your site', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_recommended_plugins'                                  => __( 'Recommended plugins', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_deselect_all'                                         => __( 'Deselect all', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_select_all'                                           => __( 'Select all', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_selected_plugins_conflict_with_each_other'            => __( 'Selected plugins conflict with each other', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_selected_plugins_conflicts_with'                      => __( 'conflicts with', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_selected_plugins_in_terms_of_functionality'           => __( 'in terms of functionality.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_select_one_for_best_experience'                       => __( 'Select one for best experience', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_nothing_found'                                        => __( 'Nothing found', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_no_plugins_found'                                     => __( 'No plugins found', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_try_another_search_term'                              => __( 'Try another search term.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_no_plugin_image'                                      => __( 'No plugin image', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_search_for_a_plugin'                                  => __( 'Search for a plugin', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_selected_plugin'                                      => __( 'plugin selected', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_selected_plugins'                                     => __( 'plugins selected', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_completed'                                            => __( 'Completed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_skipped'                                              => __( 'Skipped', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_kodee_banner_title'                                   => __( 'Hey,', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_kodee_banner_subtitle'                                => __( 'I’m Hostinger Agent – your AI WordPress assistant', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_kodee_banner_description'                             => __( 'Install me, so I can help you:', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_kodee_banner_description_activate'                    => __( 'Activate me, so I can help you:', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_kodee_banner_hub_title'                               => __( 'Meet Hostinger Agent, the AI WordPress assistant', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_kodee_banner_item_pages_posts'                        => __( 'Create and edit pages or posts', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_kodee_banner_item_users_permissions'                  => __( 'Manage users and permissions', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_kodee_banner_item_performance'                        => __( 'Summarize your store or site performance', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_kodee_banner_item_woocommerce'                        => __( 'Add and manage WooCommerce products', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_kodee_banner_install'                                 => __( 'Install Hostinger Agent', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_kodee_banner_activate'                                => __( 'Activate Hostinger Agent', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_kodee_banner_remind_me_later'                         => __( 'Remind me later', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_confirm'                                              => __( 'Confirm', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plugins_add_new_features_and_functionality'           => __( 'Plugins add new features and functionality to your WordPress site.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_visit_site'                                           => __( 'Visit site', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_dashboard'                                            => __( 'Dashboard', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_install'                                              => __( 'Install', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hub_dismiss_suggestion'                               => __( 'Dismiss suggestion', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_home'                                                 => __( 'Home', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_set_up_your_website'                                  => __( 'Set up your website', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_steps_completed'                                      => __( 'steps completed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_see_all_steps'                                        => __( 'See all steps', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hide_completed_and_skipped_steps'                     => __( 'Hide completed and skipped steps', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_discover'                                             => __( 'Discover', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_welcome_back'                                            => __( 'Welcome back', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_placeholder'                                             => __( 'Type what you’re looking for or ask a question', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_greeting_morning'                                        => __( 'Morning. Good time to check in on your site.', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_greeting_afternoon'                                      => __( 'Afternoon. Good time to check in on your site.', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_greeting_evening'                                        => __( 'Evening. Good time to check in on your site.', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_add_page_title'                            => __( 'Add WordPress page', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_add_page_prompt'                           => __( 'Add a new page to my WordPress website', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_update_page_title'                         => __( 'Update WordPress page', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_update_page_prompt'                        => __( 'Update an existing page on my WordPress website', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_get_site_info_title'                          => __( 'Get WordPress site information', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_get_site_info_prompt'                         => __( 'Retrieve detailed information about my WordPress site', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_users_search_title'                        => __( 'List users with their roles', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_users_search_prompt'                       => __( 'Search WordPress users on my website', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_add_post_title'                            => __( 'Add blog post', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_add_post_prompt'                           => __( 'Add a new post to my WordPress website', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_update_post_title'                         => __( 'Update blog post', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_update_post_prompt'                        => __( 'Update an existing post on my WordPress site', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_posts_search_title'                        => __( 'Search blog posts', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_posts_search_prompt'                       => __( 'Search posts on my WordPress website', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_update_tag_title'                          => __( 'Update post tag', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_update_tag_prompt'                         => __( 'Update a post tag on my WordPress website', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_update_category_title'                     => __( 'Update post category', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wp_update_category_prompt'                    => __( 'Update a post category on my WordPress website', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wc_add_product_title'                         => __( 'Add a product', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wc_add_product_prompt'                        => __( 'Create a new WooCommerce product for my store', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wc_add_product_category_title'                => __( 'Add a product category', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wc_add_product_category_prompt'               => __( 'Create a new WooCommerce product category for my store', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wc_orders_search_title'                       => __( 'Get a list of orders', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wc_orders_search_prompt'                      => __( 'Search WooCommerce orders for my store', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wc_reports_sales_title'                       => __( 'Generate sales report', 'hostinger-easy-onboarding' ),
                    'hostinger_ai_assistant_suggestion_wc_reports_sales_prompt'                      => __( 'Generate WooCommerce sales report for my store', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_see_details'                                          => __( 'See details', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_wordpress_version'                                    => __( 'WordPress version', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_php_version'                                          => __( 'PHP version', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_active_theme'                                         => __( 'Active theme', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_review'                                               => __( 'Review', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plugins'                                              => __( 'Plugins', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_update'                                               => __( 'update', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_updates'                                              => __( 'updates', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_up_to_date'                                           => __( 'Up to date', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_your_website'                                         => __( 'Your website', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_live'                                                 => __( 'Live', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_edit_website'                                         => __( 'Edit website', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_overview'                                             => __( 'Overview', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain'                                               => __( 'Domain', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_plan'                                         => __( 'Hosting plan', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_your_domain'                                          => __( 'Your domain', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_address'                                       => __( 'Domain address', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_expiration_date'                                      => __( 'Expiration date', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_registration'                                         => __( 'Registration', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_another_hostinger_account'                            => __( 'Another Hostinger account', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_resources'                                            => __( 'Resources', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plan_essentials'                                      => __( 'Plan essentials', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_manage_plan'                                          => __( 'Manage plan', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_manage_resources'                                     => __( 'Manage resources', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_plan'                                                 => __( 'Plan', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_storage'                                              => __( 'Storage', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_files'                                                => __( 'Files', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_databases'                                            => __( 'Databases', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_active_title'                           => __( 'Your domain is active', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_active_description'                     => __( 'Your domain is set up and pointing to your website. Visitors can reach your site at this address.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_suspended_title'                        => __( 'Your domain is suspended', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_suspended_description'                  => __( 'Your domain has been temporarily disabled, so your website can’t be reached. This usually happens when required details need to be confirmed. Contact support to get it reactivated.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_not_connected_external_title'           => __( 'Domain not connected yet', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_not_connected_external_description'     => __( 'Your domain is registered with another provider and isn’t pointing to your website yet. Update its nameservers or DNS records to connect it.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_not_connected_internal_title'           => __( 'Domain not connected yet', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_not_connected_internal_description'     => __( 'Your domain isn’t pointing to this website yet. Finish connecting it so visitors can reach your site at this address.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_temporary_title'                        => __( 'Using a temporary domain', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_temporary_description'                  => __( 'Your website is live on a temporary address for now. Connect your own domain to give your site a permanent web address.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_temporary_expired_title'                => __( 'Temporary domain expired', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_temporary_expired_description'          => __( 'The temporary address for your website has expired and is no longer working. Connect your own domain to make your site reachable again.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_not_purchased_title'                    => __( 'No domain yet', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_not_purchased_description'              => __( 'You haven’t added a domain to your website. Buy or connect one to give your site its own web address.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_expired_grace_title'                    => __( 'Your domain has expired', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_expired_grace_description'              => __( 'Your domain expired but can still be renewed at the normal price for a short time. Renew it now to keep your address and avoid losing it.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_expired_restore_title'                  => __( 'Your domain needs to be restored', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_expired_restore_description'            => __( 'The renewal window has passed, but you can still recover your domain for a limited time for an extra fee. Restore it now before it’s released to the public.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_expires_soon_title'                     => __( 'Your domain expires soon', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_expires_soon_description'               => __( 'Your domain is about to expire. Renew it now to keep your website online and avoid any interruption.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_transfer_title'                         => __( 'Domain registered with another provider', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_transfer_description'                   => __( 'Your domain is registered with another provider. Transfer it to Hostinger to manage your domain and website in one place.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_reviewing_title'                        => __( 'Reviewing your domain', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_reviewing_description'                  => __( 'We’re checking the details of your domain registration. This is usually quick, and we’ll let you know once it’s done.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_failed_registration_title'              => __( 'Domain registration failed', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_failed_registration_description'        => __( 'We couldn’t register your domain. Please try again, and contact support if the problem continues.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_registering_title'                      => __( 'Registering your domain', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_registering_description'                => __( 'We’re registering your domain now. This usually takes a few minutes, so no action is needed right now.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_finish_registration_title'              => __( 'Finish registering your domain', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_finish_registration_description'        => __( 'Your domain registration needs a few more details from you to be completed. Finish the remaining steps to activate it.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_loading_title'                          => __( 'Checking your domain', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_loading_description'                    => __( 'We’re loading your domain details. This will only take a moment.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_expired_title'                          => __( 'Your domain has expired', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_expired_description'                    => __( 'Your domain expired and your website can no longer be reached at this address. Renew it to bring your site back online.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_pending_email_verification_title'       => __( 'Verify your email address', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_pending_email_verification_description' => __( 'Your domain can’t go live until you confirm your email address. Check your inbox and click the verification link we sent you.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_pending_phone_verification_title'       => __( 'Verify your phone number', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_pending_phone_verification_description' => __( 'Your domain can’t go live until you confirm your phone number. Follow the verification steps to finish setting it up.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_default_title'                          => __( 'Domain status unavailable', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_domain_status_default_description'                    => __( 'We couldn’t determine the current status of your domain. Refresh the page, or contact support if this keeps happening.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_expiration_normal_title'               => __( 'Your hosting plan expires soon', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_expiration_normal_description'         => __( 'Your hosting plan is approaching its renewal date. Renew it now to keep your website online and avoid any interruption.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_expiration_urgent_title'               => __( 'Your hosting plan expires in a few days', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_expiration_urgent_description'         => __( 'Your hosting plan expires in just a few days. Renew it now so your website stays online without interruption.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_expiration_critical_title'             => __( 'Your hosting plan expires very soon', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_expiration_critical_description'       => __( 'Your hosting plan is about to expire and your website could go offline at any moment. Renew it now to keep your site running.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_expiration_expired_title'              => __( 'Your hosting plan has expired', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_expiration_expired_description'        => __( 'Your hosting plan expired and your website may go offline. Renew it now to bring your site back online and keep it running.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_disk_normal_title'                     => __( 'Storage is almost full', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_disk_normal_description'               => __( 'Your website is close to its storage limit. Free up space or upgrade your plan to keep everything running smoothly.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_disk_limit_reached_title'              => __( 'Storage limit reached', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_disk_limit_reached_description'        => __( 'Your website has used all available storage. Free up space or upgrade your plan so new files can be saved.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_inodes_normal_title'                   => __( 'File limit almost reached', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_inodes_normal_description'             => __( 'Your website is close to its file limit. Remove unused files or upgrade your plan to stay within the limit.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_inodes_limit_reached_title'            => __( 'File limit reached', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_inodes_limit_reached_description'      => __( 'Your website has reached its file limit. Remove unused files or upgrade your plan so new files can be added.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_database_normal_title'                 => __( 'Database limit almost reached', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_database_normal_description'           => __( 'Your database is close to its size limit. Clean up unused data or upgrade your plan to avoid issues.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_database_limit_reached_title'          => __( 'Database limit reached', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_database_limit_reached_description'    => __( 'Your database has reached its size limit. Clean up unused data or upgrade your plan so your website can keep running smoothly.', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_active_title'                          => __( 'Your hosting plan is active', 'hostinger-easy-onboarding' ),
                    'hostinger_easy_onboarding_hosting_status_active_description'                    => __( 'Your hosting plan is running normally. No action is needed right now.', 'hostinger-easy-onboarding' ),
                ),
                'rest_base_url'           => esc_url_raw( rest_url() ),
                'nonce'                   => wp_create_nonce( 'wp_rest' ),
                'ajax_nonce'              => wp_create_nonce( 'updates' ),
                'wc_shipping_zones_nonce' => wp_create_nonce( 'wc_shipping_zones_nonce' ),
                'google_site_kit_state'   => array(
                    'is_installed' => array_key_exists( 'google-site-kit/google-site-kit.php', $all_plugins ),
                    'is_active'    => is_plugin_active( 'google-site-kit/google-site-kit.php' ),
                ),
                'astra_plugin_state'      => array(
                    'is_installed' => array_key_exists( 'astra-sites/astra-sites.php', $all_plugins ),
                    'is_active'    => is_plugin_active( 'astra-sites/astra-sites.php' ),
                ),
                'astra_theme_state'       => array(
                    'is_installed' => array_key_exists( 'astra', $themes ),
                    'is_active'    => ( get_stylesheet() === 'astra' ),
                ),
                'ai_theme_state'          => array(
                    'is_installed' => array_key_exists( 'hostinger-ai-theme', $themes ),
                    'is_active'    => ( get_stylesheet() === 'hostinger-ai-theme' ),
                ),
                'reach_state'             => array(
                    'is_installed' => array_key_exists( 'hostinger-reach/hostinger-reach.php', $all_plugins ),
                    'is_active'    => is_plugin_active( 'hostinger-reach/hostinger-reach.php' ),
                ),
                'ai_plugin_state'         => array(
                    'is_installed' => array_key_exists( 'hostinger-ai-assistant/hostinger-ai-assistant.php', $all_plugins ),
                    'is_active'    => is_plugin_active( 'hostinger-ai-assistant/hostinger-ai-assistant.php' ),
                ),
                'installed_plugins'       => array_map( 'dirname', array_keys( $all_plugins ) ),
                'active_plugins'          => array_values( array_map( 'dirname', array_filter( array_keys( $all_plugins ), 'is_plugin_active' ) ) ),
                'active_plugins_v2'       => array_values(
                    array_map(
                        function ( $plugin ) use ( $all_plugins, $plugin_updates ) {
                            return array(
                                'name'                => $plugin,
                                'slug'                => dirname( $plugin ),
                                'current_version'     => $all_plugins[ $plugin ]['Version'],
                                'update_version'      => isset( $plugin_updates[ $plugin ]->new_version ) ? $plugin_updates[ $plugin ]->new_version : null,
                                'is_update_available' => isset( $plugin_updates[ $plugin ] ),
                            );
                        },
                        array_filter( array_keys( $all_plugins ), 'is_plugin_active' )
                    )
                ),
                'active_theme'            => array(
                    'slug'    => get_stylesheet(),
                    'name'    => $active_theme->get( 'Name' ),
                    'version' => (string) $active_theme->get( 'Version' ),
                ),
                'wordpress_version'       => get_bloginfo( 'version' ),
                'php_version'             => phpversion(),
                'plugin_version'          => HOSTINGER_EASY_ONBOARDING_VERSION,
            );

            $localize_data['translations'] = array_map( array( $this, 'rewrite_dashboard_host' ), $localize_data['translations'] );

            if ( is_plugin_active( 'woocommerce/woocommerce.php' ) ) {

                $currency_code   = get_woocommerce_currency();
                $currency_symbol = html_entity_decode( get_woocommerce_currency_symbol( $currency_code ), ENT_QUOTES, 'UTF-8' );

                $localize_data['woo'] = array(
                    'store_email'      => get_bloginfo( 'admin_email' ),
                    'currency'         => $currency_code,
                    'currency_symbol'  => $currency_symbol,
                    'type_of_products' => array(
                        array(
                            'name'  => 'digital',
                            'label' => __( 'Digital products', 'hostinger-easy-onboarding' ),
                        ),
                        array(
                            'name'  => 'clothing_and_accessories',
                            'label' => __( 'Clothing and accessories', 'woocommerce' ),
                        ),
                        array(
                            'name'  => 'health_and_beauty',
                            'label' => __( 'Health and beauty', 'woocommerce' ),
                        ),
                        array(
                            'name'  => 'food_and_drink',
                            'label' => __( 'Food and drink', 'woocommerce' ),
                        ),
                        array(
                            'name'  => 'home_furniture_and_garden',
                            'label' => __( 'Home, furniture and garden', 'woocommerce' ),
                        ),
                        array(
                            'name'  => 'education_and_learning',
                            'label' => __( 'Education and learning', 'woocommerce' ),
                        ),
                        array(
                            'name'  => 'electronics_and_computers',
                            'label' => __( 'Electronics and computers', 'woocommerce' ),
                        ),
                        array(
                            'name'  => 'other',
                            'label' => __( 'Other', 'woocommerce' ),
                        ),
                    ),
                    'store_countries'  => $this->get_countries_and_states(),
                );
            }

            wp_localize_script(
                'hostinger_easy_onboarding_main_scripts',
                'hostinger_easy_onboarding',
                $localize_data
            );
        }

        wp_enqueue_script(
            'hostinger_easy_onboarding_global_scripts',
            HOSTINGER_EASY_ONBOARDING_ASSETS_URL . '/js/global-scripts.min.js',
            array(
                'jquery',
                'wp-i18n',
            ),
            HOSTINGER_EASY_ONBOARDING_VERSION,
            false
        );

        $global_data = array(
            'rest_base_url'           => esc_url_raw( rest_url() ),
            'nonce'                   => wp_create_nonce( 'wp_rest' ),
            'hostinger_nonce'         => wp_create_nonce( 'hts-ajax-nonce' ),
            'is_onboarding_completed' => $this->helper->is_website_onboarding_completed() ? 'true' : 'false',
            'onboarding_page_url'     => admin_url( 'admin.php?page=hostinger-get-onboarding' ),
        );

        wp_localize_script(
            'hostinger_easy_onboarding_global_scripts',
            'hostinger_easy_onboarding_global',
            $global_data
        );
    }

    private function customize_astra_sites(): void {
        if ( ! is_plugin_active( 'astra-sites/astra-sites.php' ) ) {
            return;
        }

        if ( isset( $_GET['page'] ) && $_GET['page'] === 'starter-templates' ) {

            if ( strpos( $_SERVER['REQUEST_URI'], 'ci=2' ) === false ) {
                $redirect_url = add_query_arg( 'ci', '2', $_SERVER['REQUEST_URI'] );
                wp_redirect( $redirect_url );
                exit;
            }

            $stored_data                         = get_option( 'astra_sites_settings', array() );
            $stored_data['dismiss_ai_promotion'] = 'true';

            update_option( 'astra_sites_settings', $stored_data, 'no' );

            $custom_css = '
            .step-content .shadow-card[tabindex="0"], .st-page-builder-filter {
                display: none !important;
            }
            .step-content .place-content-center {
                grid: none !important;
            }';

            wp_add_inline_style( 'hostinger_easy_onboarding_global_styles', $custom_css );
        }
    }

    public function gutenberg_edit_pages(): void {
        // Automatically load imported dependencies and assets version.
        $asset_file = include HOSTINGER_EASY_ONBOARDING_ABSPATH . 'gutenberg/edit-pages-panel/build/index.asset.php';

        // Enqueue CSS dependencies.
        foreach ( $asset_file['dependencies'] as $style ) {
            wp_enqueue_style( $style );
        }

        wp_enqueue_script(
            'gutenberg_edit_pages_panel',
            HOSTINGER_EASY_ONBOARDING_GUTENBERG_URL . '/edit-pages-panel/build/index.js',
            $asset_file['dependencies'],
            $asset_file['version'],
            false
        );

        wp_enqueue_style(
            'gutenberg_edit_pages_panel',
            HOSTINGER_EASY_ONBOARDING_GUTENBERG_URL . '/edit-pages-panel/build/style-index.css',
            array(),
            $asset_file['version']
        );
    }

    private function get_countries_and_states() {
        $countries = WC()->countries->get_countries();
        if ( ! $countries ) {
            return array();
        }
        $output = array();
        foreach ( $countries as $key => $value ) {
            $states = WC()->countries->get_states( $key );

            if ( $states ) {
                foreach ( $states as $state_key => $state_value ) {
                    $output[ $key . ':' . $state_key ] = $value . ' - ' . $state_value;
                }
            } else {
                $output[ $key ] = $value;
            }
        }

        return $output;
    }

    /**
     * Points a dashboard address baked into a translated sentence at the dashboard this site
     * belongs to. Every translation of such a sentence embeds the .com address verbatim, so
     * rewriting the host keeps all of them in use; retiring the msgid instead would drop each
     * language back to English until translators catch up.
     */
    private function rewrite_dashboard_host( string $text ): string {
        return str_replace( self::TRANSLATED_HPANEL_URL, $this->helper->get_hpanel_url(), $text );
    }

    private function is_onboarding_admin_page(): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';

        return in_array(
            $page,
            array(
                'hostinger-get-onboarding',
                Menus::MENU_SLUG,
                'hostinger-full-screen-onboarding',
                'hostinger-hub',
            ),
            true
        );
    }
}
