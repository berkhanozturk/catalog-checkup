<?php
/**
 * Plugin Name:       Catalog Checkup for WooCommerce
 * Description:       Finds products that lose sales: no price, a buy button with no link, a sale price that is not lower, no image, no category, wrong stock status and more. Reads only your own WooCommerce data; it never visits any website.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Kiamars Jahangiry
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       catalog-checkup
 * Domain Path:       /languages
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package CatalogCheckup
 */

defined( 'ABSPATH' ) || exit;

define( 'CCU_VERSION', '1.0.0' );
define( 'CCU_FILE', __FILE__ );
define( 'CCU_DIR', plugin_dir_path( __FILE__ ) );
define( 'CCU_URL', plugin_dir_url( __FILE__ ) );

require_once CCU_DIR . 'includes/class-ccu-rules.php';
require_once CCU_DIR . 'includes/class-ccu-check.php';
require_once CCU_DIR . 'includes/class-ccu-admin.php';

// Declare compatibility with WooCommerce High-Performance Order Storage (the plugin does not touch orders).
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action(
				'admin_notices',
				static function () {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Catalog Checkup needs WooCommerce to be installed and active.', 'catalog-checkup' ) . '</p></div>';
				}
			);
			return;
		}
		CCU_Check::init();
		CCU_Admin::init();
	}
);

// Loads the bundled translations (e.g. Persian) that ship inside the plugin.
// Translations from translate.wordpress.org load automatically and take priority.
add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'catalog-checkup', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);
