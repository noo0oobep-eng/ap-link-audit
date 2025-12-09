<?php
if ( ! defined( 'ABSPATH' ) ) exit;

require_once APLA_PATH . 'includes/class-apla-audit.php';
require_once APLA_PATH . 'includes/class-apla-admin.php';

class APLA_Plugin {

    private static $instance = null;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_action( 'plugins_loaded', [ $this, 'init' ] );
    }

    public function init() {
        load_plugin_textdomain( 'ap-link-audit', false, dirname( plugin_basename( APLA_PATH ) ) . '/languages' );

        APLA_Admin::instance();
    }

    /**
     * Pro detection via filter so the Pro add-on can unlock features.
     */
    public static function is_pro() {
        return (bool) apply_filters( 'apla_is_pro', false );
    }

    /**
     * Limits (Free defaults).
     */
    public static function priority_limit() {
        $limit = 10;
        return (int) apply_filters( 'apla_priority_limit', $limit );
    }

    public static function export_limit() {
        $limit = 50;
        return (int) apply_filters( 'apla_export_limit', $limit );
    }
}
