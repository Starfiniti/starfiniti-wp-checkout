<?php
/**
 * Starts the parts of the plugin.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	private static ?Plugin $instance = null;

	private bool $booted = false;

	public static function instance(): Plugin {
		return self::$instance ??= new self();
	}

	public function is_booted(): bool {
		return $this->booted;
	}

	public function boot(): void {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		add_action(
			'init',
			static function (): void {
				load_plugin_textdomain( 'starfiniti-checkout', false, dirname( plugin_basename( SFCO_PLUGIN_FILE ) ) . '/languages' );
			}
		);

		( new Mode() )->register();
		( new Page() )->register();
		( new Layout() )->register();
		( new Delivery() )->register();
		( new Summary() )->register();
		( new Company() )->register();
		( new Upn() )->register();
		( new LiteSpeed() )->register();
		( new FunnelKit() )->register();
		( new Stripe() )->register();
		( new Breakdance() )->register();

		if ( is_admin() ) {
			( new Admin\SettingsPage() )->register();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'sfco', Cli::class );
		}
	}
}
