<?php
/**
 * Plugin Name:  CF7 to AgencyZoom CRM
 * Description:  Sends Contact Form 7 submissions to AgencyZoom via their
 *               native Webhook Lead Integration URL.
 * Version:      4.0.0
 * Author:       Your Name
 * License:      GPL-2.0+
 * Text Domain:  cf7-agencyzoom
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'CF7AZ_VERSION', '4.0.0' );
define( 'CF7AZ_DIR',     plugin_dir_path( __FILE__ ) );
define( 'CF7AZ_URL',     plugin_dir_url( __FILE__ ) );
define( 'CF7AZ_OPT',     'cf7az_v4_settings' );

require_once CF7AZ_DIR . 'includes/class-cf7az-logger.php';
require_once CF7AZ_DIR . 'includes/class-cf7az-settings.php';
require_once CF7AZ_DIR . 'includes/class-cf7az-sender.php';
require_once CF7AZ_DIR . 'includes/class-cf7az-handler.php';

register_activation_hook( __FILE__, [ 'CF7AZ_Logger', 'create_table' ] );

add_action( 'plugins_loaded', function () {
    if ( ! class_exists( 'WPCF7' ) ) {
        add_action( 'admin_notices', function () {
            echo '<div class="notice notice-error"><p><strong>CF7 → AgencyZoom:</strong> Contact Form 7 must be installed and activated.</p></div>';
        });
        return;
    }
    CF7AZ_Settings::init();
    CF7AZ_Handler::init();
});
