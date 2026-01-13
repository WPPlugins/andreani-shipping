<?php
/**
 * Plugin Name: Andreani Shipping
 * Plugin URI: https://wordpress.org/plugins/andreani-shipping
 * Description: Plugin oficial de Andreani. Simplifica la gestión de tus envíos con Andreani.
 * Version: 1.4.0
 * Author: Andreani
 * Author URI: https://www.andreani.com
 * License: GPLv2 or later
 * License URI: http://www.gnu.org/licenses/gpl-2.0.html
 */

defined( 'ABSPATH' ) || exit;

define( 'ANDREANI_PLUGIN_FILE', __FILE__ );
define( 'ANDREANI_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'ANDREANI_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'ANDREANI_PLUGIN_VERSION', '1.4.0' );
define('ANDREANI_SHIPPING_METHOD_ID', 'andreani_flexipaas');

require_once ANDREANI_PLUGIN_DIR . 'includes/andreani-plugin.php';

add_action( 'plugins_loaded', [ Andreani_Plugin::class, 'get_instance' ] );
register_activation_hook( __FILE__, [ Andreani_Plugin::class, 'activation_check' ] );
