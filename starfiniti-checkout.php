<?php
/**
 * Plugin Name:       Starfiniti Checkout for WooCommerce
 * Plugin URI:        https://starfiniti.com/
 * Description:       A one-step checkout page on top of the classic WooCommerce checkout. Switch it off and the store sells through its own checkout page.
 * Version:           0.2.12
 * Update URI:        https://github.com/Starfiniti/starfiniti-wp-checkout
 * Requires at least: 6.6
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            Starfiniti
 * Author URI:        https://starfiniti.com/
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       starfiniti-checkout
 * Domain Path:       /languages
 * WC requires at least: 9.4
 *
 * @package StarfinitiCheckout
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SFCO_VERSION', '0.2.12' );
define( 'SFCO_PLUGIN_FILE', __FILE__ );
define( 'SFCO_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SFCO_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = 'Starfiniti\\Checkout\\';

		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}

		$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file     = SFCO_PLUGIN_DIR . 'src/' . $relative . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

// Updates come from GitHub releases, also while WooCommerce is switched off.
( new \Starfiniti\Checkout\Updater() )->register();

add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		\Starfiniti\Checkout\Plugin::instance()->boot();
	}
);
