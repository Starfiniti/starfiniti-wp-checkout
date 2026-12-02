<?php
/**
 * Keeps an error in this plugin away from the checkout of the store.
 *
 * @package StarfinitiCheckout
 */

namespace Starfiniti\Checkout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every hook of the plugin runs through call(). An error there is caught and written down, and the hook answers
 * as if the plugin were not installed. After three errors within an hour the plugin stands aside: the store sells
 * through its own checkout page until somebody switches this checkout back on.
 */
final class Guard {

	public const OPTION = 'sfco_guard';

	private const LIMIT = 3;

	private const WINDOW = HOUR_IN_SECONDS;

	/**
	 * Runs a piece of work of the plugin.
	 *
	 * @param callable $work      The work.
	 * @param mixed    $otherwise What to answer when it fails.
	 * @return mixed
	 */
	public static function call( callable $work, $otherwise = null ) {
		try {
			return $work();
		} catch ( \Throwable $error ) {
			self::record( $error );

			return $otherwise;
		}
	}

	public static function record( \Throwable $error ): void {
		$state = self::state();
		$now   = time();

		if ( $now - $state['first'] > self::WINDOW ) {
			$state['count'] = 0;
			$state['first'] = $now;
		}

		++$state['count'];
		$state['last']    = substr( get_class( $error ) . ': ' . $error->getMessage() . ' in ' . basename( $error->getFile() ) . ':' . $error->getLine(), 0, 500 );
		$state['last_at'] = $now;

		if ( $state['count'] >= self::LIMIT && 0 === $state['tripped'] ) {
			$state['tripped'] = $now;
		}

		update_option( self::OPTION, $state, true );

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- The store owner finds it in the PHP log.
		error_log( 'Starfiniti Checkout: ' . $state['last'] . ( $state['tripped'] === $now ? ' The plugin stands aside now, the store uses its own checkout page.' : '' ) );
	}

	/**
	 * True once the plugin stood aside after repeated errors.
	 */
	public static function tripped(): bool {
		return self::state()['tripped'] > 0;
	}

	/**
	 * @return array{count: int, first: int, tripped: int, last: string, last_at: int}
	 */
	public static function state(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		return array(
			'count'   => (int) ( $saved['count'] ?? 0 ),
			'first'   => (int) ( $saved['first'] ?? 0 ),
			'tripped' => (int) ( $saved['tripped'] ?? 0 ),
			'last'    => is_string( $saved['last'] ?? null ) ? $saved['last'] : '',
			'last_at' => (int) ( $saved['last_at'] ?? 0 ),
		);
	}

	/**
	 * Forgets the errors and lets the plugin work again.
	 */
	public static function reset(): void {
		delete_option( self::OPTION );
	}
}
