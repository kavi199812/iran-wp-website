<?php
/**
 * Plugin Name:       Hostinger Preview Domain
 * Plugin URI:        https://www.hostinger.com
 * Description:       Enable access to the website through a temporary domain while the main domain is not yet configured.
 * Version:           1.4.4
 * Author:            Hostinger
 * Author URI:        https://www.hostinger.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       hostinger-preview-domain
 * Domain Path:       /languages
 * Requires at least: 5.0
 * Requires PHP:      7.0
 * MU Plugin:         Yes
 */

if ( ! class_exists( 'Hostinger_Temporary_Domain_Handler' ) ) {
    class Hostinger_Temporary_Domain_Handler {
        const MAX_RECURSION_DEPTH      = 50;
        const MAX_FILTER_CONTENT_BYTES = 5242880;  // 5 MB
        const MAX_FILTER_QUERY_BYTES   = 1048576;  // 1 MB

        /**
         * Upper bound on nodes (container elements) a single walk of a
         * structure may visit. Unserialized input can point many slots at the
         * same child, so depth alone does not bound the work (WRDP-7830).
         */
        const MAX_WALK_NODES = 10000;

        /**
         * Connection charsets in which 0x5C (\) and quote bytes can never be
         * the trail byte of a multi-byte character, so the Layer 2 tokenizer
         * lexes literals exactly like the server does (WRDP-7829).
         */
        const SQL_SAFE_CHARSETS = array( 'utf8', 'utf8mb3', 'utf8mb4', 'latin1', 'ascii' );

        const HOST_ALNUM = 'abcdefghijklmnopqrstuvwxyz0123456789';

        /**
         * Hostinger-owned preview domain suffixes. Only hosts that are a
         * subdomain of one of these are accepted as the preview domain.
         * Everything else in HTTP_HOST is untrusted.
         */
        const PREVIEW_DOMAIN_SUFFIXES = array(
            'hostingersite.com',
            'preview-domain.com',
        );

        private $site_domain;
        private $current_domain;
        private $db_site_url;
        private static $meta_filter_in_progress = array();
        private static $query_filter_in_progress = false;

        public function __construct() {
            $this->initialize_domains();
            $this->setup_hooks();
        }

        /**
         * Initialize the handler if the preview indicator is present.
         *
         * @return self|null Returns a new instance if preview indicator is found, otherwise null.
         */
        public static function init() {
            if ( function_exists( 'getallheaders' ) ) {
                $headers = getallheaders();
                if ( isset( $headers['X-Preview-Indicator'] ) && $headers['X-Preview-Indicator'] ) {
                    return new self();
                }
            }

            if ( isset( $_SERVER['HTTP_X_PREVIEW_INDICATOR'] ) && $_SERVER['HTTP_X_PREVIEW_INDICATOR'] ) {
                return new self();
            }

            return null;
        }

        /**
         * Filter and rewrite the URL if necessary.
         *
         * @param string      $url     The original URL.
         * @param mixed       $path    Optional. Path relative to the URL.
         * @param string|null $scheme  Optional. Scheme to give the URL context.
         * @param int|null    $blog_id Optional. Blog ID.
         *
         * @return string The filtered URL.
         */
        public function filter_url( $url, $path = '', $scheme = null, $blog_id = null ) {
            if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
                return $url;
            }

            // Rewrite only when the URL's host is exactly site_domain. A single
            // anchored pass keeps the rewrite idempotent: an already rewritten
            // URL never matches again, even when current_domain starts with
            // site_domain (WRDP-7827).
            $pattern = '#^https?://' . preg_quote( $this->site_domain, '#' ) . '(?=[/:?\#]|$)#i';

            $filtered_url = preg_replace( $pattern, 'https://' . $this->current_domain, $url, 1 );
            if ( ! is_string( $filtered_url ) ) {
                return $url;
            }

            return filter_var( $filtered_url, FILTER_SANITIZE_URL ) ?: '';
        }

        /**
         * Filter site icon URL to remove www prefix
         *
         * @param string $url The site icon URL
         * @return string The filtered URL
         */
        public function filter_site_icon_url( $url ) {
            if ( empty( $url ) ) {
                return $url;
            }

            $url = $this->filter_url( $url );

            $url = preg_replace( '/https?:\/\/www\./i', 'https://', $url );

            return $url;
        }

        /**
         * Filter and rewrite the content if necessary.
         *
         * @param string $content The original content.
         *
         * @return string The filtered content.
         */
        public function filter_content( $content ) {
            // Bail on huge responses — keeps regex cost / memory blow-up bounded.
            if ( strlen( $content ) > self::MAX_FILTER_CONTENT_BYTES ) {
                return $content;
            }

            // Bail when the response declared a non-HTML content type by now —
            // CSV exports, file downloads, JSON, XML, etc. don't need attribute rewriting.
            if ( ! $this->response_is_html() ) {
                return $content;
            }

            $patterns = [
                '/(href|src|action|srcset|data-img-url)\s*=\s*[\'"]https?:\/\/' . preg_quote( $this->site_domain, '/' ) . '[^\s\'"<>]*/i',
                '/(@import\s+["\']|url\(["\']?)https?:\/\/' . preg_quote( $this->site_domain, '/' ) . '[^\s\'"<>)]*/i',
            ];

            foreach ( $patterns as $pattern ) {
                $rewritten = preg_replace_callback( $pattern, function ( $matches ) {
                    $url = substr( $matches[0], strpos( $matches[0], 'http' ) );

                    return str_replace( $url, $this->filter_url( $url ), $matches[0] );
                }, $content );

                // PCRE error (backtrack limit etc.) — keep the unmodified content
                // for this pattern so we never emit NULL into the response.
                if ( is_string( $rewritten ) ) {
                    $content = $rewritten;
                }
            }

            return $content ?: '';
        }

        /**
         * Whether the current response is (so far) declared as HTML/XHTML.
         * If no Content-Type has been emitted yet, assume HTML — that's WP's
         * default for template responses.
         *
         * @return bool
         */
        private function response_is_html() {
            foreach ( headers_list() as $header ) {
                if ( stripos( $header, 'content-type:' ) !== 0 ) {
                    continue;
                }
                return stripos( $header, 'text/html' ) !== false
                    || stripos( $header, 'application/xhtml' ) !== false;
            }
            return true;
        }

        /**
         * Prevent any shared/page cache from storing the preview response.
         */
        public function prevent_caching() {
            if ( ! defined( 'DONOTCACHEPAGE' ) ) {
                define( 'DONOTCACHEPAGE', true );
            }

            if ( function_exists( 'do_action' ) ) {
                do_action( 'litespeed_control_set_nocache', 'hostinger preview domain rewrite' );
            }

            if ( ! headers_sent() ) {
                header( 'X-LiteSpeed-Cache-Control: no-cache' );
                header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0' );
            }
        }

        /**
         * Handle CORS headers.
         *
         * @return void
         */
        public function handle_cors() {
            $allowed_origin = 'https://' . filter_var( $this->current_domain, FILTER_SANITIZE_URL );

            if ( isset( $_SERVER['HTTP_ORIGIN'] ) && $_SERVER['HTTP_ORIGIN'] === $allowed_origin ) {
                header( 'Access-Control-Allow-Origin: ' . $allowed_origin );
                header( 'Access-Control-Allow-Methods: GET, POST, OPTIONS' );
                header( 'Access-Control-Allow-Credentials: true' );
                header( 'Access-Control-Allow-Headers: Origin, X-Requested-With, Content-Type, Accept' );
                header( 'Access-Control-Max-Age: 86400' );

                if ( $_SERVER['REQUEST_METHOD'] === 'OPTIONS' ) {
                    header( 'HTTP/1.1 204 No Content' );
                    exit();
                }
            }
        }

        /**
         * Start output buffering if URL rewriting is needed.
         *
         * Skips request contexts that cannot produce HTML or could cause
         * unbounded memory growth: AJAX, cron, XML-RPC, sitemap/feed/file URIs.
         * (REST_REQUEST is not yet defined at `init` time, so the second-pass
         * content-type check inside filter_content() catches REST responses.)
         *
         * @return void
         */
        public function start_output_buffer() {
            if ( $this->should_skip_output_buffer() ) {
                return;
            }
            ob_start( [ $this, 'filter_content' ] );
        }

        /**
         * Whether to skip output buffering entirely for this request.
         *
         * @return bool
         */
        private function should_skip_output_buffer() {
            if ( ( defined( 'DOING_AJAX' ) && DOING_AJAX )
                || ( defined( 'DOING_CRON' ) && DOING_CRON )
                || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
                return true;
            }

            $uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '';
            $path = $uri === '' ? '' : (string) parse_url( $uri, PHP_URL_PATH );

            if ( $path === '' ) {
                return false;
            }

            if ( strpos( $path, 'wp-sitemap' ) !== false || strpos( $path, '/feed' ) !== false ) {
                return true;
            }

            // Static / binary file extensions that WP or plugins may serve via PHP.
            return (bool) preg_match(
                '/\.(xml|json|csv|pdf|zip|tar|gz|jpe?g|png|gif|webp|svg|ico|woff2?|ttf|mp[34]|webm|wav|ogg|mov|avi)$/i',
                $path
            );
        }

        /**
         * Initialize site and current domains.
         *
         * @return void
         */
        private function initialize_domains() {
            $this->site_domain = $this->extract_url_host( get_site_url() );
            $this->current_domain = $this->get_trusted_preview_host();
            $this->db_site_url = $this->get_site_url_from_db();
        }

        /**
         * Return the bare, lowercase host of a site URL, or '' when that host
         * cannot be used as a rewrite target as-is.
         *
         * Only the host is used: a path ("example.com/blog") or a port must
         * never end up in the replacement. A host that sanitize_domain() would
         * change (e.g. an unencoded IDN) is rejected instead of being stripped
         * into a different hostname, which would then be written into the
         * database (WRDP-8116). An empty result disables the handler (see
         * should_rewrite_url()).
         *
         * @param string $url A URL, with or without a scheme.
         *
         * @return string
         */
        private function extract_url_host( $url ) {
            $url = trim( (string) $url );
            if ( $url === '' ) {
                return '';
            }

            if ( ! preg_match( '#^[a-z][a-z0-9+.-]*://#i', $url ) ) {
                $url = 'http://' . $url;
            }

            $parts = parse_url( $url );
            if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['port'] ) ) {
                return '';
            }

            $host = strtolower( $parts['host'] );

            return $this->sanitize_domain( $host ) === $host ? $host : '';
        }

        /**
         * Return the request host only if it is a valid hostname under one of
         * the Hostinger preview domain suffixes, otherwise an empty string.
         *
         * HTTP_HOST is client-controlled (e.g. absolute-form request targets let
         * it differ from the vhost that served the request), so it must never
         * be used as a URL host without validation.
         *
         * @return string The trusted preview host, or '' when untrusted.
         */
        private function get_trusted_preview_host() {
            $host = isset( $_SERVER['HTTP_HOST'] ) ? strtolower( trim( (string) $_SERVER['HTTP_HOST'] ) ) : '';

            // Strip an optional port.
            $host = preg_replace( '/:\d+$/', '', $host );

            if ( $host === '' || strlen( $host ) > 253 ) {
                return '';
            }

            // Strict hostname syntax: dot-separated labels of [a-z0-9-], no leading/trailing hyphen.
            if ( ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/', $host ) ) {
                return '';
            }

            foreach ( self::PREVIEW_DOMAIN_SUFFIXES as $suffix ) {
                $needle = '.' . $suffix;
                if ( strlen( $host ) > strlen( $needle ) && substr( $host, -strlen( $needle ) ) === $needle ) {
                    return $host;
                }
            }

            return '';
        }

        /**
         * Get site URL from database directly without WordPress functions
         *
         * @return string The host of the stored siteurl, or '' if unusable.
         */
        private function get_site_url_from_db() {
            global $wpdb;

            $site_url = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT option_value
                    FROM {$wpdb->options}
                    WHERE option_name = %s
                    LIMIT 1",
                    'siteurl'
                )
            );

            return $this->extract_url_host( is_string( $site_url ) ? $site_url : '' );
        }

        /**
         * Setup hooks for URL and content filtering.
         *
         * @return void
         */
        private function setup_hooks() {
            if ( $this->should_skip_hooks() ) {
                return;
            }

            // Preview output varies on untrusted, uncached inputs; never let a
            // shared cache store and replay it to real visitors (WRDP-7461).
            $this->prevent_caching();
            add_action( 'send_headers', [ $this, 'prevent_caching' ], PHP_INT_MAX );

            add_filter( 'home_url', [ $this, 'filter_url' ], 10, 4 );
            add_filter( 'site_url', [ $this, 'filter_url' ], 10, 4 );
            add_filter( 'wp_redirect', [ $this, 'filter_url' ], 10 );

            add_filter( 'get_site_icon_url', [ $this, 'filter_site_icon_url' ], 10, 1 );

            $content_filters = [ 'the_content', 'widget_text', 'wp_nav_menu_items' ];
            foreach ( $content_filters as $filter ) {
                add_filter( $filter, [ $this, 'filter_content' ], 999 );
            }

            add_filter( 'wp_get_attachment_url', [ $this, 'filter_url' ] );
            add_filter( 'wp_mail', [ $this, 'filter_mail' ], PHP_INT_MAX );
            add_filter( 'wp_mail_from', [ $this, 'filter_mail_from' ], PHP_INT_MAX );

            if ( is_admin() ) {
                $this->setup_admin_filters();
            }

            add_action( 'init', [ $this, 'start_output_buffer' ], 0 );
            add_action( 'init', [ $this, 'handle_cors' ], 0 );

            add_filter( 'wp_insert_post_data', [ $this, 'replace_host_in_content' ], 10, 2 );
            add_filter( 'content_save_pre', [ $this, 'replace_host_in_content_simple' ], 10, 1 );
            add_filter( 'pre_update_option', [ $this, 'replace_host_in_option' ], 10, 3 );

            foreach ( array( 'post', 'term', 'user', 'comment' ) as $meta_type ) {
                add_filter(
                    "update_{$meta_type}_metadata",
                    function ( $check, $object_id, $meta_key, $meta_value, $prev_value ) use ( $meta_type ) {
                        return $this->filter_meta_save( $check, $object_id, $meta_key, $meta_value, $prev_value, $meta_type, false );
                    },
                    10,
                    5
                );
                add_filter(
                    "add_{$meta_type}_metadata",
                    function ( $check, $object_id, $meta_key, $meta_value, $unique ) use ( $meta_type ) {
                        return $this->filter_meta_save( $check, $object_id, $meta_key, $meta_value, $unique, $meta_type, true );
                    },
                    10,
                    5
                );
            }

            // Run after kses (priority 10) so we clean the final sanitised value (WRDP-7849).
            foreach ( array( 'pre_comment_content', 'pre_comment_author_name', 'pre_comment_author_url' ) as $comment_filter ) {
                add_filter( $comment_filter, [ $this, 'replace_host_in_comment_field' ], PHP_INT_MAX );
            }

            if ( is_multisite() ) {
                add_filter( 'pre_update_site_option', [ $this, 'replace_host_in_site_option' ], 10, 1 );
                add_filter( 'pre_add_site_option',    [ $this, 'replace_host_in_site_option' ], 10, 1 );
            }

            add_filter( 'query', [ $this, 'filter_query' ], 999 );
        }

        /**
         * Setup filters for admin URLs.
         *
         * @return void
         */
        private function setup_admin_filters() {
            $admin_filters = [
                'admin_url',
                'plugins_url',
                'theme_file_uri',
                'includes_url',
                'content_url',
                'style_loader_src',
                'script_loader_src',
                'preview_post_link',
            ];

            foreach ( $admin_filters as $filter ) {
                add_filter( $filter, [ $this, 'filter_url' ], 10, 3 );
            }
        }

        /**
         * Sanitize a domain name.
         *
         * @param string $domain The domain name to sanitize.
         *
         * @return string The sanitized domain name.
         */
        private function sanitize_domain( $domain ) {
            return preg_replace( '/[^a-z0-9\-\.]/', '', strtolower( trim( $domain ) ) );
        }

        /**
         * Check if we should skip applying hooks for this request.
         *
         * @return bool True if hooks should be skipped
         */
        private function should_skip_hooks() {
            if ( php_sapi_name() === 'cli' ) {
                if ( $this->is_litespeed_command() ) {
                    return true;
                }
            }

            if ( ! $this->should_rewrite_url() ) {
                return true;
            }

            $script_name = isset( $_SERVER['SCRIPT_FILENAME'] ) ? basename( $_SERVER['SCRIPT_FILENAME'] ) : '';
            if ( strpos( $script_name, 'autologin' ) !== false || isset( $_GET['platform'] ) ) {
                return true;
            }

            return false;
        }

        /**
         * Simple check if current command contains LiteSpeed references
         *
         * @return bool True if litespeed command detected
         */
        private function is_litespeed_command() {
            global $argv;

            if ( ! empty( $argv ) ) {
                $command = implode( ' ', $argv );
                if ( stripos( $command, 'litespeed' ) !== false || stripos( $command, 'lscache' ) !== false ) {
                    return true;
                }
            }

            return false;
        }

        /**
         * Determine if the URL should be rewritten.
         *
         * @return bool True if the URL should be rewritten, false otherwise.
         */
        private function should_rewrite_url() {
            if ( $this->current_domain === '' || $this->site_domain === '' || $this->db_site_url === '' ) {
                return false;
            }

            // Refuse a preview host that is (a substring of) the site's own
            // host, e.g. m.hostingersite.com vs victim.hostingersite.com —
            // rewriting it would corrupt the real hostname (WRDP-7789).
            if ( strpos( $this->site_domain, $this->current_domain ) !== false ) {
                return false;
            }
            if ( $this->db_site_url && strpos( $this->db_site_url, $this->current_domain ) !== false ) {
                return false;
            }

            // Refuse a preview host that contains the site's host as whole
            // labels, e.g. Host: example.com.attacker.hostingersite.com for a
            // site on example.com. Such a host overlaps the site host and a
            // rewrite of it could not be reliably reverted (WRDP-7827).
            foreach ( array( $this->site_domain, $this->db_site_url, $this->strip_www( $this->site_domain ) ) as $site_host ) {
                if ( $site_host !== '' && $this->host_contains_labels( $this->current_domain, $site_host ) ) {
                    return false;
                }
            }

            return true;
        }

        /**
         * Whether $labels occurs in $host as a run of complete DNS labels.
         *
         * @param string $host
         * @param string $labels
         *
         * @return bool
         */
        private function host_contains_labels( $host, $labels ) {
            return (bool) preg_match( '/(?:^|\.)' . preg_quote( $labels, '/' ) . '(?:\.|$)/', $host );
        }

        /**
         * Revert any preview-host references in an outgoing email back to the
         * site's own domain. Covers links built via home_url()/site_url()
         * (e.g. the password reset link) which our URL filters rewrote.
         *
         * @param array $atts wp_mail() arguments.
         *
         * @return array
         */
        public function filter_mail( $atts ) {
            if ( ! is_array( $atts ) ) {
                return $atts;
            }

            foreach ( array( 'subject', 'message', 'headers' ) as $field ) {
                if ( isset( $atts[ $field ] ) && is_string( $atts[ $field ] ) ) {
                    $atts[ $field ] = $this->revert_preview_hosts_in_mail( $atts[ $field ] );
                } elseif ( isset( $atts[ $field ] ) && is_array( $atts[ $field ] ) ) {
                    foreach ( $atts[ $field ] as $key => $item ) {
                        if ( is_string( $item ) ) {
                            $atts[ $field ][ $key ] = $this->revert_preview_hosts_in_mail( $item );
                        }
                    }
                }
            }

            return $atts;
        }

        /**
         * Replace every hostname derived from the request host with the
         * site's host: current_domain itself and any hostname that starts
         * with current_domain followed by further labels (the shape a
         * repeated forward rewrite would produce). Mail must never carry a
         * request-derived host, so this does not rely on the forward rewrite
         * being perfectly reversible (WRDP-7827).
         *
         * Uses a plain string scan instead of a regex so it can't fail on
         * PCRE limits and leave the host in the mail (WRDP-7847).
         *
         * @param string $text
         *
         * @return string
         */
        private function revert_preview_hosts_in_mail( $text ) {
            $needle = $this->current_domain;
            if ( $needle === '' || ! is_string( $text ) || stripos( $text, $needle ) === false ) {
                return $text;
            }

            $lower  = strtolower( $text );
            $needle = strtolower( $needle );
            $nlen   = strlen( $needle );
            $len    = strlen( $text );
            $output = '';
            $pos    = 0;
            $from   = 0;

            while ( ( $hit = strpos( $lower, $needle, $from ) ) !== false ) {
                $end = $hit + $nlen;

                if ( ! $this->is_mail_host_start( $lower, $hit ) || ( $end < $len && $this->is_host_char( $lower[ $end ] ) ) ) {
                    $from = $hit + 1;
                    continue;
                }

                // Also replace any trailing ".label" parts.
                while ( $end + 1 < $len && $lower[ $end ] === '.' && strspn( $lower[ $end + 1 ], self::HOST_ALNUM ) === 1 ) {
                    $end += 1 + strspn( $lower, self::HOST_ALNUM . '-', $end + 1 );
                }

                $output .= substr( $text, $pos, $hit - $pos ) . $this->site_domain;
                $pos     = $end;
                $from    = $end;
            }

            return $output . substr( $text, $pos );
        }

        /**
         * Whether the host found at $offset is not part of a longer hostname.
         *
         * @param string $lower
         * @param int    $offset
         *
         * @return bool
         */
        private function is_mail_host_start( $lower, $offset ) {
            if ( $offset === 0 ) {
                return true;
            }

            $prev = $lower[ $offset - 1 ];
            if ( $prev === '.' || ! $this->is_host_char( $prev ) ) {
                return true;
            }

            if ( $offset >= 3 ) {
                $encoded = substr( $lower, $offset - 3, 3 );
                return $encoded === '%2f' || $encoded === '%40';
            }

            return false;
        }

        /**
         * @param string $char
         *
         * @return bool
         */
        private function is_host_char( $char ) {
            return strspn( $char, self::HOST_ALNUM . '-_' ) === 1;
        }

        /**
         * Whether a hostname was derived from the request host: equal to
         * current_domain (or its www-stripped form), or current_domain
         * followed by further labels.
         *
         * @param string $host
         *
         * @return bool
         */
        private function is_preview_derived_host( $host ) {
            $preview_hosts = array( $this->current_domain, $this->strip_www( $this->current_domain ) );

            foreach ( array_unique( $preview_hosts ) as $preview_host ) {
                if ( $preview_host === '' ) {
                    continue;
                }
                if ( $host === $preview_host || strpos( $host, $preview_host . '.' ) === 0 ) {
                    return true;
                }
            }

            return false;
        }

        /**
         * Strip a leading "www." label.
         *
         * @param string $host
         *
         * @return string
         */
        private function strip_www( $host ) {
            return strpos( $host, 'www.' ) === 0 ? substr( $host, 4 ) : $host;
        }

        /**
         * Core derives the default sender (wordpress@host) from
         * network_home_url(), which our home_url filter rewrites. Core strips
         * a leading "www." from that host first, so both forms of the preview
         * host are reverted (WRDP-7788).
         *
         * @param string $from_email
         *
         * @return string
         */
        public function filter_mail_from( $from_email ) {
            if ( ! is_string( $from_email ) ) {
                return $from_email;
            }

            $at = strrpos( $from_email, '@' );
            if ( $at === false ) {
                return $from_email;
            }

            $domain = strtolower( substr( $from_email, $at + 1 ) );

            if ( ! $this->is_preview_derived_host( $domain ) ) {
                return $from_email;
            }

            // Mirror core: the default sender domain has "www." stripped.
            return substr( $from_email, 0, $at + 1 ) . $this->strip_www( $this->site_domain );
        }

        /**
         * Replace current host with site URL in post content during save
         *
         * @param array $data    Post data array
         * @param array $postarr Original post array
         *
         * @return array Modified post data
         */
        public function replace_host_in_content( $data, $postarr ) {
            if ( ! $this->current_domain || ! $this->db_site_url || $this->current_domain === $this->db_site_url ) {
                return $data;
            }

            $fields = array( 'post_content', 'post_title', 'post_excerpt', 'guid' );

            foreach ( $fields as $field ) {
                if ( isset( $data[ $field ] ) && is_string( $data[ $field ] ) ) {
                    $data[ $field ] = $this->replace_host( $data[ $field ], $this->current_domain, $this->db_site_url );
                }
            }

            return $data;
        }

        /**
         * Replace current host with site URL in regular content during save
         *
         * @param string $content The content being saved
         *
         * @return string Modified content
         */
        public function replace_host_in_content_simple( $content ) {
            if ( $this->current_domain && $this->db_site_url && $this->current_domain !== $this->db_site_url ) {
                $content = $this->replace_host( $content, $this->current_domain, $this->db_site_url );
            }

            return $content;
        }

        /**
         * Replace current host with site URL in options
         *
         * @param mixed  $value     The new option value
         * @param string $option    Option name
         * @param mixed  $old_value The old option value
         *
         * @return mixed Modified option value
         */
        public function replace_host_in_option( $value, $option, $old_value ) {
            // Skip siteurl/home — they legitimately store the real domain.
            if ( in_array( $option, array( 'siteurl', 'home' ) ) ) {
                return $value;
            }

            if ( $this->current_domain && $this->db_site_url && $this->current_domain !== $this->db_site_url ) {
                if ( is_string( $value ) ) {
                    $value = $this->replace_host( $value, $this->current_domain, $this->db_site_url );
                } elseif ( is_array( $value ) ) {
                    $value = $this->replace_in_value( $value, $this->current_domain, $this->db_site_url );
                }
            }

            return $value;
        }

        /**
         * Generic add/update meta filter callback.
         *
         * Re-entry guard is per meta_type so that, while we're processing
         * post-meta, an unrelated user-meta save in the same request still
         * gets cleaned.
         *
         * @param null|bool $check
         * @param int       $object_id
         * @param string    $meta_key
         * @param mixed     $meta_value
         * @param mixed     $extra      $prev_value for update, $unique for add
         * @param string    $meta_type  'post'|'term'|'user'|'comment'
         * @param bool      $is_add     true for add_metadata, false for update_metadata
         *
         * @return null|bool|int
         */
        private function filter_meta_save( $check, $object_id, $meta_key, $meta_value, $extra, $meta_type, $is_add ) {
            if ( ! $this->meta_value_needs_replacement( $meta_value ) ) {
                return $check;
            }

            if ( ! empty( self::$meta_filter_in_progress[ $meta_type ] ) ) {
                return $check;
            }

            $cleaned = $this->replace_in_value( $meta_value, $this->current_domain, $this->db_site_url );
            $cleaned = wp_slash( $cleaned );
            $key     = wp_slash( $meta_key );

            self::$meta_filter_in_progress[ $meta_type ] = true;
            try {
                if ( $is_add ) {
                    $result = add_metadata( $meta_type, $object_id, $key, $cleaned, (bool) $extra );
                } else {
                    $result = update_metadata( $meta_type, $object_id, $key, $cleaned, $extra );
                }
            } finally {
                self::$meta_filter_in_progress[ $meta_type ] = false;
            }

            return $result;
        }

        /**
         * Replace current host in a comment field.
         *
         * @param mixed $value
         *
         * @return mixed
         */
        public function replace_host_in_comment_field( $value ) {
            if ( ! $this->current_domain || ! $this->db_site_url || $this->current_domain === $this->db_site_url ) {
                return $value;
            }

            return $this->replace_host( $value, $this->current_domain, $this->db_site_url );
        }

        /**
         * Replace current host inside a network (multisite) option value.
         *
         * @param mixed $value
         *
         * @return mixed
         */
        public function replace_host_in_site_option( $value ) {
            if ( ! $this->current_domain || ! $this->db_site_url || $this->current_domain === $this->db_site_url ) {
                return $value;
            }

            if ( is_string( $value ) ) {
                return $this->replace_host( $value, $this->current_domain, $this->db_site_url );
            }

            if ( is_array( $value ) || is_object( $value ) ) {
                return $this->replace_in_value( $value, $this->current_domain, $this->db_site_url );
            }

            return $value;
        }

        /**
         * Determine whether a meta value contains the preview domain and is
         * worth walking. Fast path for the common no-leak case.
         *
         * @param mixed $value
         *
         * @return bool
         */
        private function meta_value_needs_replacement( $value ) {
            if ( ! $this->current_domain || ! $this->db_site_url || $this->current_domain === $this->db_site_url ) {
                return false;
            }

            if ( is_string( $value ) ) {
                return strpos( $value, $this->current_domain ) !== false;
            }

            if ( is_array( $value ) || is_object( $value ) ) {
                try {
                    return strpos( serialize( $value ), $this->current_domain ) !== false;
                } catch ( \Throwable $e ) {
                    return false;
                }
            }

            return false;
        }

        /**
         * Recursively replace values inside arrays or objects.
         *
         * Each object is processed at most once ($seen), so objects shared
         * by several slots are not walked again.
         *
         * @param array|object $value   The structure to walk.
         * @param string       $search  The search string.
         * @param string       $replace The replacement string.
         * @param int          $depth   Current recursion depth.
         * @param array        $seen    spl_object_hash() of processed objects.
         *
         * @return array|object The processed structure.
         */
        private function replace_in_array_recursive( $value, $search, $replace, $depth, array &$seen ) {
            if ( is_array( $value ) ) {
                $result = array();
                foreach ( $value as $key => $item ) {
                    $result[ $key ] = $this->replace_in_node( $item, $search, $replace, $depth, $seen );
                }
                return $result;
            }

            if ( is_object( $value ) ) {
                $hash = spl_object_hash( $value );
                if ( isset( $seen[ $hash ] ) ) {
                    return $value;
                }
                $seen[ $hash ] = true;

                foreach ( get_object_vars( $value ) as $key => $item ) {
                    $value->$key = $this->replace_in_node( $item, $search, $replace, $depth, $seen );
                }
                return $value;
            }

            return $value;
        }

        /**
         * Whether walking $value stays within MAX_WALK_NODES. Mirrors the
         * traversal of replace_in_node() (same depth cap, objects counted
         * once) without modifying anything, so callers can refuse oversized
         * or reference-amplified input before touching it (WRDP-7830).
         *
         * When $bytes is given, string sizes are also counted, so strings
         * shared by many references can't blow up the output (WRDP-7848).
         *
         * @param mixed    $value
         * @param int      $depth
         * @param int      $remaining Node budget left; decremented in place.
         * @param array    $seen      spl_object_hash() of counted objects.
         * @param int|null $bytes     Byte budget left, null for no limit.
         *
         * @return bool False once a budget is exhausted.
         */
        private function walk_within_budget( $value, $depth, &$remaining, array &$seen, &$bytes = null ) {
            if ( ! is_array( $value ) && ! is_object( $value ) ) {
                return true;
            }
            if ( $depth >= self::MAX_RECURSION_DEPTH ) {
                return true;
            }

            if ( is_object( $value ) ) {
                $hash = spl_object_hash( $value );
                if ( isset( $seen[ $hash ] ) ) {
                    return true;
                }
                $seen[ $hash ] = true;
                $items         = get_object_vars( $value );
            } else {
                $items = $value;
            }

            foreach ( $items as $key => $item ) {
                if ( --$remaining < 0 ) {
                    return false;
                }
                if ( $bytes !== null ) {
                    $bytes -= ( is_string( $key ) ? strlen( $key ) : 0 ) + ( is_string( $item ) ? strlen( $item ) : 0 );
                    if ( $bytes < 0 ) {
                        return false;
                    }
                }
                if ( ! $this->walk_within_budget( $item, $depth + 1, $remaining, $seen, $bytes ) ) {
                    return false;
                }
            }

            return true;
        }

        /**
         * Replace $search with $replace only where $search appears as a whole
         * hostname, never inside a longer one (WRDP-7789). With
         * $search = m.hostingersite.com, "victim.hostingersite.com" and
         * "www.m.hostingersite.com" are left alone while
         * "https://m.hostingersite.com/x", "user@m.hostingersite.com",
         * "https:\/\/m.hostingersite.com" and "https%3A%2F%2Fm.hostingersite.com"
         * are rewritten.
         *
         * @param string $value
         * @param string $search
         * @param string $replace
         *
         * @return string
         */
        private function replace_host( $value, $search, $replace ) {
            if ( ! is_string( $value ) || $search === '' || strpos( $value, $search ) === false ) {
                return $value;
            }

            $result = preg_replace_callback(
                $this->whole_host_pattern( $search ),
                function () use ( $replace ) {
                    return $replace;
                },
                $value
            );

            return is_string( $result ) ? $result : $value;
        }

        /**
         * Whether replace_host() would rewrite at least one occurrence of
         * $search in $value.
         *
         * @param string $value
         * @param string $search
         *
         * @return bool
         */
        private function contains_host( $value, $search ) {
            if ( ! is_string( $value ) || $search === '' || strpos( $value, $search ) === false ) {
                return false;
            }

            return preg_match( $this->whole_host_pattern( $search ), $value ) === 1;
        }

        /**
         * Regex matching $host only as a whole hostname (see replace_host()).
         *
         * @param string $host
         *
         * @return string
         */
        private function whole_host_pattern( $host ) {
            return '/(?:(?<![A-Za-z0-9._-])|(?<=%2[Ff])|(?<=%40))'
                . preg_quote( $host, '/' )
                . '(?![A-Za-z0-9_-]|\.[A-Za-z0-9])/';
        }

        /**
         * Replace inside a value of any supported type.
         *
         * Work is bounded: a structure whose walk would exceed MAX_WALK_NODES
         * (e.g. unserialized data where many slots share one child) is
         * returned unmodified (WRDP-7830). Descending also stops after
         * MAX_RECURSION_DEPTH to guard against circular references.
         *
         * @param mixed  $value
         * @param string $search
         * @param string $replace
         *
         * @return mixed
         */
        private function replace_in_value( $value, $search, $replace ) {
            try {
                return $this->replace_in_value_or_fail( $value, $search, $replace );
            } catch ( \OverflowException $e ) {
                return $value;
            }
        }

        /**
         * Like replace_in_value(), but throws when the walk budget would be
         * exceeded, so callers can abandon a larger operation (a whole SQL
         * statement) instead of just this value.
         *
         * @param mixed    $value
         * @param string   $search
         * @param string   $replace
         * @param int|null $max_bytes Max string bytes to walk, null for no limit.
         *
         * @return mixed
         *
         * @throws \OverflowException When the walk would exceed MAX_WALK_NODES or $max_bytes.
         */
        private function replace_in_value_or_fail( $value, $search, $replace, $max_bytes = null ) {
            if ( is_string( $value ) ) {
                return $this->replace_host( $value, $search, $replace );
            }
            if ( ! is_array( $value ) && ! is_object( $value ) ) {
                return $value;
            }

            $remaining = self::MAX_WALK_NODES;
            $seen      = array();
            $bytes     = $max_bytes;
            if ( ! $this->walk_within_budget( $value, 0, $remaining, $seen, $bytes ) ) {
                throw new \OverflowException( 'Structure too large to walk.' );
            }

            $seen = array();
            return $this->replace_in_node( $value, $search, $replace, 0, $seen );
        }

        /**
         * Replace inside a single node of a structure already checked by
         * walk_within_budget().
         *
         * @param mixed  $value
         * @param string $search
         * @param string $replace
         * @param int    $depth Current recursion depth.
         * @param array  $seen  spl_object_hash() of processed objects.
         *
         * @return mixed
         */
        private function replace_in_node( $value, $search, $replace, $depth, array &$seen ) {
            if ( is_string( $value ) ) {
                return $this->replace_host( $value, $search, $replace );
            }
            if ( is_array( $value ) || is_object( $value ) ) {
                if ( $depth >= self::MAX_RECURSION_DEPTH ) {
                    return $value;
                }
                return $this->replace_in_array_recursive( $value, $search, $replace, $depth + 1, $seen );
            }
            return $value;
        }

        /**
         *
         * Last-resort filter applied to every SQL statement before execution.
         *
         * @param string $query
         *
         * @return string
         */
        public function filter_query( $query ) {
            if ( ! $this->current_domain || ! $this->db_site_url || $this->current_domain === $this->db_site_url ) {
                return $query;
            }

            // Fast path: no preview domain anywhere in the query.
            if ( strpos( $query, $this->current_domain ) === false ) {
                return $query;
            }

            if ( self::$query_filter_in_progress ) {
                return $query;
            }

            if ( ! preg_match( '/^\s*(?:INSERT|UPDATE|REPLACE)\s/i', $query ) ) {
                return $query;
            }

            // Never touch siteurl/home option writes — those legitimately store a domain.
            if ( preg_match( "/option_name\s*=\s*'(?:siteurl|home)'/i", $query ) ) {
                return $query;
            }

            self::$query_filter_in_progress = true;
            try {
                // Only rewrite when our tokenizer is known to lex literals
                // exactly like the server for this connection (WRDP-7829).
                $rewritten = $this->connection_lexing_is_supported()
                    ? $this->rewrite_query_string_literals( $query )
                    : $query;
            } catch ( \Throwable $e ) {
                // Failsafe — any parsing error, or a structure too large to
                // walk, returns the original query so we never break a save.
                $rewritten = $query;
            } finally {
                self::$query_filter_in_progress = false;
            }

            return $rewritten;
        }

        /**
         * Whether the current connection uses the lexical rules the Layer 2
         * tokenizer and mysql_unescape() implement: backslash escapes enabled
         * (no NO_BACKSLASH_ESCAPES), " delimiting strings (no ANSI_QUOTES)
         * and a charset in which \ and quote bytes cannot be multi-byte trail
         * bytes. In any other state, or if it cannot be determined, Layer 2
         * leaves the statement untouched (WRDP-7829).
         *
         * The state is read on every call rather than cached, because a
         * plugin or a reconnect can change sql_mode or the charset mid-request
         * without going through the query filter. Only INSERT/UPDATE/REPLACE
         * statements that contain the preview host get this far, which is
         * rare.
         *
         * The lookup goes straight to the mysqli handle, not through $wpdb,
         * because a nested $wpdb->query() inside the query filter would reset
         * wpdb's per-query state for the statement being filtered. Any other
         * database driver (drop-ins) is treated as unsupported.
         *
         * @return bool
         */
        private function connection_lexing_is_supported() {
            global $wpdb;

            if ( ! is_object( $wpdb ) || ! class_exists( 'mysqli' ) ) {
                return false;
            }

            $dbh = $wpdb->dbh;
            if ( ! ( $dbh instanceof \mysqli ) ) {
                return false;
            }

            $result = @mysqli_query( $dbh, 'SELECT @@SESSION.sql_mode, @@SESSION.character_set_client, @@SESSION.character_set_connection' );
            if ( ! ( $result instanceof \mysqli_result ) ) {
                return false;
            }
            $state = mysqli_fetch_row( $result );
            mysqli_free_result( $result );

            if ( ! is_array( $state ) || count( $state ) < 3 ) {
                return false;
            }

            // Server-side lexing charsets, plus the client-side charset that
            // mysqli_real_escape_string() uses when the literal is re-escaped.
            return $this->lexing_state_is_supported(
                (string) $state[0],
                array( $state[1], $state[2], mysqli_character_set_name( $dbh ) )
            );
        }

        /**
         * Decide from a session sql_mode and the relevant charsets whether
         * the Layer 2 tokenizer matches the server's lexer.
         *
         * @param string $sql_mode Comma-separated @@SESSION.sql_mode.
         * @param array  $charsets Charset names in effect for the connection.
         *
         * @return bool
         */
        private function lexing_state_is_supported( $sql_mode, array $charsets ) {
            $modes = array_map( 'trim', explode( ',', strtoupper( $sql_mode ) ) );
            if ( in_array( 'NO_BACKSLASH_ESCAPES', $modes, true ) || in_array( 'ANSI_QUOTES', $modes, true ) ) {
                return false;
            }

            foreach ( $charsets as $charset ) {
                if ( ! in_array( strtolower( (string) $charset ), self::SQL_SAFE_CHARSETS, true ) ) {
                    return false;
                }
            }

            return true;
        }

        /**
         * Tokenize the SQL following MySQL's lexical rules and clean every
         * single- or double-quoted string literal that contains the preview
         * domain.
         *
         * The tokenizer understands single-quoted strings, double-quoted
         * strings, backtick identifiers, backslash escapes, doubled-quote
         * escapes ('' "" ``) and comments (-- , #, block comments). Content of
         * identifiers and comments is copied verbatim. If the statement cannot
         * be tokenized completely (unterminated literal, identifier or block
         * comment) the original query is returned unmodified — we never
         * rewrite a statement we have not fully parsed.
         *
         * @param string $query
         *
         * @return string
         */
        private function rewrite_query_string_literals( $query ) {
            // Skip pathological-size queries — avoids extra CPU / memory
            // pressure on huge multi-row INSERTs.
            if ( strlen( $query ) > self::MAX_FILTER_QUERY_BYTES ) {
                return $query;
            }

            $len    = strlen( $query );
            $output = '';
            $i      = 0;

            while ( $i < $len ) {
                // Copy everything up to the next character that may start a
                // literal, identifier or comment.
                $span = strcspn( $query, "'\"`#-/", $i );
                if ( $span > 0 ) {
                    $output .= substr( $query, $i, $span );
                    $i      += $span;
                    if ( $i >= $len ) {
                        break;
                    }
                }

                $char = $query[ $i ];
                $next = $i + 1 < $len ? $query[ $i + 1 ] : '';

                if ( $char === "'" || $char === '"' ) {
                    $end = $this->find_quoted_token_end( $query, $i, $char );
                    if ( $end === false ) {
                        return $query;
                    }

                    $output .= $this->rewrite_string_literal(
                        substr( $query, $i + 1, $end - $i - 1 ),
                        $char,
                        substr( $query, $i, $end - $i + 1 )
                    );
                    $i = $end + 1;
                    continue;
                }

                if ( $char === '`' ) {
                    $end = $this->find_quoted_token_end( $query, $i, $char );
                    if ( $end === false ) {
                        return $query;
                    }

                    $output .= substr( $query, $i, $end - $i + 1 );
                    $i = $end + 1;
                    continue;
                }

                // Line comments: "# ..." and "-- ..." (MySQL requires a
                // whitespace / control character after the double dash).
                $is_line_comment = $char === '#'
                    || ( $char === '-' && $next === '-' && ( $i + 2 >= $len || ord( $query[ $i + 2 ] ) <= 32 ) );
                if ( $is_line_comment ) {
                    $newline = strpos( $query, "\n", $i );
                    $end     = $newline === false ? $len : $newline;
                    $output .= substr( $query, $i, $end - $i );
                    $i = $end;
                    continue;
                }

                // Block comments (including /*! ... */ executable comments) are
                // copied verbatim; their contents are never rewritten.
                if ( $char === '/' && $next === '*' ) {
                    $close = strpos( $query, '*/', $i + 2 );
                    if ( $close === false ) {
                        return $query;
                    }

                    $output .= substr( $query, $i, $close + 2 - $i );
                    $i = $close + 2;
                    continue;
                }

                $output .= $char;
                $i++;
            }

            return $output;
        }

        /**
         * Find the offset of the closing delimiter of a quoted token that
         * starts at $start.
         *
         * String literals (' and ") honour backslash escapes and doubled-quote
         * escapes; backtick identifiers only honour doubled backticks.
         *
         * @param string $query
         * @param int    $start Offset of the opening delimiter.
         * @param string $quote One of ' " `.
         *
         * @return int|false Offset of the closing delimiter, false if unterminated.
         */
        private function find_quoted_token_end( $query, $start, $quote ) {
            $len  = strlen( $query );
            $stop = $quote === '`' ? $quote : $quote . '\\';
            $j    = $start + 1;

            while ( $j < $len ) {
                $j += strcspn( $query, $stop, $j );
                if ( $j >= $len ) {
                    return false;
                }

                if ( $query[ $j ] === '\\' ) {
                    // Backslash escapes the next byte, whatever it is.
                    $j += 2;
                    continue;
                }

                // Doubled delimiter is an escaped delimiter, not the end.
                if ( $j + 1 < $len && $query[ $j + 1 ] === $quote ) {
                    $j += 2;
                    continue;
                }

                return $j;
            }

            return false;
        }

        /**
         * Clean the contents of a single string literal and re-quote it with
         * the same delimiter. Returns $original when nothing changes.
         *
         * @param string $escaped  Raw literal contents between the delimiters.
         * @param string $quote    Delimiter (' or ").
         * @param string $original Full original literal including delimiters.
         *
         * @return string
         */
        private function rewrite_string_literal( $escaped, $quote, $original ) {
            if ( strpos( $escaped, $this->current_domain ) === false ) {
                return $original;
            }

            $unescaped = $this->mysql_unescape( $escaped, $quote );

            // Only decode / unserialize a literal that holds an occurrence
            // replace_host() would actually rewrite. A bare substring match
            // (e.g. inside a longer hostname) is left as its original bytes
            // (WRDP-7830). Any whole-host match inside a serialized string
            // member is also a whole-host match in the serialized text, so
            // this never skips a value that needs cleaning.
            if ( ! $this->contains_host( $unescaped, $this->current_domain ) ) {
                return $original;
            }

            $cleaned = $this->clean_query_string_value( $unescaped );

            if ( $cleaned === $unescaped ) {
                return $original;
            }

            return $quote . $this->escape_sql_literal( $cleaned ) . $quote;
        }

        /**
         * Escape a value for use inside a ' or " delimited SQL literal.
         *
         * Uses $wpdb->_real_escape() (connection-aware, escapes both quote
         * characters) but strips the % placeholder tokens it adds: core only
         * removes those in its priority-0 query filter, which has already run
         * by the time filter_query() executes, so they would otherwise be
         * stored verbatim and corrupt the value, including serialized length
         * prefixes (WRDP-7828).
         *
         * @param string $value
         *
         * @return string
         */
        private function escape_sql_literal( $value ) {
            global $wpdb;

            $escaped = $wpdb->_real_escape( $value );

            if ( method_exists( $wpdb, 'remove_placeholder_escape' ) ) {
                $escaped = $wpdb->remove_placeholder_escape( $escaped );
            }

            return $escaped;
        }

        /**
         * Clean a single decoded SQL string value.
         *
         * @param string $value
         *
         * @return string
         *
         * @throws \OverflowException When the value is too large to process.
         */
        private function clean_query_string_value( $value ) {
            if ( $this->looks_serialized( $value ) ) {
                // Refuse C: (any class) and O: that names anything other than stdClass.
                if ( preg_match( '/(?:C:\d+:"|O:\d+:"(?!stdClass":))/', $value ) ) {
                    return $value;
                }

                $unserialized = @unserialize( $value, array( 'allowed_classes' => array( 'stdClass' ) ) );
                if ( $unserialized !== false || $value === 'b:0;' || $value === 'N;' ) {
                    // Skip values that wouldn't round-trip unchanged, otherwise
                    // unserialize() could decode content that was already
                    // sanitised (WRDP-7849).
                    if ( serialize( $unserialized ) !== $value ) {
                        return $value;
                    }

                    // Output must not grow beyond the input size (WRDP-7848).
                    $cleaned = $this->replace_in_value_or_fail( $unserialized, $this->current_domain, $this->db_site_url, strlen( $value ) );
                    return serialize( $cleaned );
                }
            }

            // Skip values that aren't valid UTF-8 — likely binary / BLOB content.
            if ( @preg_match( '//u', $value ) !== 1 ) {
                return $value;
            }

            return $this->replace_host( $value, $this->current_domain, $this->db_site_url );
        }

        /**
         * Cheap check whether a string looks like PHP-serialized data.
         *
         * @param string $value
         *
         * @return bool
         */
        private function looks_serialized( $value ) {
            if ( ! is_string( $value ) ) {
                return false;
            }
            if ( $value === 'N;' ) {
                return true;
            }
            if ( strlen( $value ) < 4 || $value[1] !== ':' ) {
                return false;
            }
            return in_array( $value[0], array( 'a', 's', 'b', 'i', 'd', 'O', 'C' ), true );
        }

        /**
         * Decode a string literal's contents the way MySQL does with backslash
         * escapes enabled: \0 \n \r \Z \b \t \\ \' \" are decoded, \% and \_
         * keep their backslash, any other \x becomes x, plus the doubled-quote
         * escape for the literal's own delimiter ('' or ""). Only valid for a
         * connection approved by connection_lexing_is_supported().
         *
         * @param string $str
         * @param string $quote Delimiter of the literal the contents came from.
         *
         * @return string
         */
        private function mysql_unescape( $str, $quote = "'" ) {
            $result = '';
            $len    = strlen( $str );

            for ( $i = 0; $i < $len; $i++ ) {
                $c = $str[ $i ];
                if ( $c === $quote && $i + 1 < $len && $str[ $i + 1 ] === $quote ) {
                    $result .= $quote;
                    $i++;
                } elseif ( $c === '\\' && $i + 1 < $len ) {
                    $next = $str[ $i + 1 ];
                    switch ( $next ) {
                        case '0':  $result .= "\0";   break;
                        case 'n':  $result .= "\n";   break;
                        case 'r':  $result .= "\r";   break;
                        case 'Z':  $result .= "\x1A"; break;
                        case 'b':  $result .= "\x08"; break;
                        case 't':  $result .= "\t";   break;
                        // MySQL keeps the backslash for \% and \_ (LIKE escapes).
                        case '%':  $result .= '\\%';  break;
                        case '_':  $result .= '\\_';  break;
                        case '\\': $result .= '\\';   break;
                        case '\'': $result .= '\'';   break;
                        case '"':  $result .= '"';    break;
                        default:   $result .= $next;  break;
                    }
                    $i++;
                } else {
                    $result .= $c;
                }
            }

            return $result;
        }
    }

    Hostinger_Temporary_Domain_Handler::init();
}
