<?php
/**
 * Plugin Name: AP Link Audit
 * Description: Site-wide internal link audit for WordPress. Find orphan and underlinked content with a fast, lightweight scan.
 * Version: 0.1.0
 * Author: AP Systems Lab
 * License: GPL-2.0+
 * Text Domain: ap-link-audit
 * Requires at least: 6.0
 * Tested up to: 6.9
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'APLA_VERSION', '0.1.0' );
define( 'APLA_PATH', plugin_dir_path( __FILE__ ) );
define( 'APLA_URL', plugin_dir_url( __FILE__ ) );

require_once APLA_PATH . 'includes/class-apla-plugin.php';

function apla_boot() {
    return APLA_Plugin::instance();
}
apla_boot();
