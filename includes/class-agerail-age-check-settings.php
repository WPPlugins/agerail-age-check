<?php

defined( 'ABSPATH' ) || exit;

final class AgeRail_Age_Check_Settings {

	const OPTION = 'agerail_age_check_settings';

	// Never autoloaded, so no page view reads the keys unless it calls AgeRail.
	const KEYS = 'agerail_age_check_keys';

	// `connection` is a random value stamped on each new pair of keys; `tested` holds the stamp a
	// test check passed on, so connecting again asks for a new test check before "Go live".
	// `open` holds the pages the owner picked for anyone to open at site entry; `cache` is the
	// last cache self-check's answer (fresh, cache or unknown) and `cache_at` its time.
	// `fast_pay` stays off until the owner switches it on: only then does the plugin answer a
	// payment plugin's display filters.
	const DEFAULTS = array(
		'position'   => '',
		'scope'      => 'marked',
		'age'        => 18,
		'memory'     => 0,
		'open'       => array(),
		'crawlers'   => true,
		'fast_pay'   => false,
		'cache'      => '',
		'cache_at'   => 0,
		'log'        => true,
		'state'      => 'off',
		'company'    => '',
		'connection' => '',
		'tested'     => '',
		'tested_at'  => 0,
	);

	public static function get(): array {
		return array_merge( self::DEFAULTS, (array) get_option( self::OPTION, array() ) );
	}

	public static function update( array $changes ): void {
		update_option( self::OPTION, array_merge( self::get(), $changes ) );
	}

	// "One order" has no meaning before a cart exists, so site entry always remembers a pass:
	// 24 hours unless the owner chose 1 or 48.
	public static function hours(): int {
		$settings = self::get();
		return 'entry' === $settings['position'] && 0 === $settings['memory'] ? 24 : (int) $settings['memory'];
	}

	// In live mode everyone is checked; in test mode only those who manage the site or the shop.
	public static function checks( string $mode ): bool {
		return 'live' === $mode || current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' );
	}

	// A key a developer sets in wp-config.php wins over the stored one, so a constant with the
	// other mode's key leaves its mode without one rather than bringing the stored key back.
	public static function key( string $mode ): string {
		$constant = 'AGERAIL_AGE_CHECK_' . strtoupper( $mode ) . '_KEY';
		$key      = defined( $constant ) ? (string) constant( $constant ) : (string) ( get_option( self::KEYS, array() )[ $mode ] ?? '' );
		return self::fits( $key, $mode ) ? $key : '';
	}

	// A test key read as the live one would make every live check a test check, which the shopper
	// can pass at will, and the status answer names no mode. AgeRail's keys name their mode first.
	public static function fits( string $key, string $mode ): bool {
		return 0 === strpos( $key, 'agvf_' . $mode . '_' );
	}

	public static function store_keys( array $keys ): void {
		update_option( self::KEYS, $keys, false );
	}

	public static function connected(): bool {
		return '' !== self::key( 'test' ) || '' !== self::key( 'live' );
	}

	public static function https(): bool {
		return 0 === strpos( get_option( 'home' ), 'https://' ) && 0 === strpos( get_option( 'siteurl' ), 'https://' );
	}

	// Below 9.9 the block checkout has no hook that refuses an order before payment.
	public static function checkout_available(): bool {
		return function_exists( 'WC' ) && version_compare( WC()->version, '9.9', '>=' );
	}
}
