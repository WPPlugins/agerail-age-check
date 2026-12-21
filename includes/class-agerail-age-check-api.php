<?php

defined( 'ABSPATH' ) || exit;

/**
 * The only place the plugin opens a connection, and only to one fixed host, besides the site's
 * own home page for the cache self-check: there is no host setting. Each call is one attempt
 * of at most 8 seconds.
 *
 * An answer is `kind` (ok, paused, refused, balance, address, invalid, not_found, conflict,
 * limited, test_cap, unavailable), `status` (0 when nothing answered) and `body`.
 */
final class AgeRail_Age_Check_Api {

	const HOST = 'https://api.agerail.com';

	const LOG = 'agerail_age_check_log';

	// Notice flags and the pause. Each is written only when it changes, so a shopper request
	// that changes nothing writes nothing.
	const REFUSED     = 'agerail_age_check_refused';
	const BALANCE     = 'agerail_age_check_balance';
	const ADDRESS     = 'agerail_age_check_address';
	const UNREACHABLE = 'agerail_age_check_unreachable';
	const FAILED_AT   = 'agerail_age_check_failed_at';
	const PAUSE       = 'agerail_age_check_pause';

	public static function create_session( string $key, array $body ): array {
		if ( false !== get_transient( self::PAUSE ) ) {
			return array(
				'kind'   => 'paused',
				'status' => 0,
				'body'   => array(),
			);
		}
		$answer = self::check( 'POST', '/api/v1/sessions/create', $key, $body );
		if ( 'ok' === $answer['kind'] ) {
			self::lower( self::BALANCE );
			self::lower( self::ADDRESS );
		}
		return $answer;
	}

	public static function session_status( string $key, string $reference ): array {
		return self::check( 'GET', '/api/v1/sessions/' . rawurlencode( $reference ) . '/status', $key, null );
	}

	public static function connect_start( array $body ): array {
		return self::request( 'POST', '/api/v1/public/connect/start', '', $body );
	}

	public static function connect_exchange( array $body ): array {
		return self::request( 'POST', '/api/v1/public/connect/exchange', '', $body );
	}

	public static function connect_disconnect( string $key ): array {
		return self::request( 'POST', '/api/v1/public/connect/disconnect', $key, null );
	}

	/**
	 * The home page as a visitor with no cookie gets it, through any cache or CDN in front of
	 * the site. A redirect is the answer itself, not followed.
	 *
	 * @return array|WP_Error
	 */
	public static function home_page() {
		return wp_remote_get(
			home_url( '/' ),
			array(
				'timeout'     => 8,
				'redirection' => 0,
			)
		);
	}

	// New keys, or none: whatever the old ones were refused or paused for no longer applies.
	public static function clear(): void {
		foreach ( array( self::REFUSED, self::BALANCE, self::ADDRESS, self::UNREACHABLE, self::FAILED_AT, self::PAUSE ) as $name ) {
			self::lower( $name );
		}
	}

	private static function check( string $method, string $path, string $key, ?array $body ): array {
		$answer = self::request( $method, $path, $key, $body );
		switch ( $answer['kind'] ) {
			case 'ok':
				self::lower( self::REFUSED );
				self::lower( self::UNREACHABLE );
				self::lower( self::FAILED_AT );
				break;
			case 'refused':
				self::raise( self::REFUSED );
				break;
			case 'balance':
				self::raise( self::BALANCE );
				break;
			case 'address':
				self::raise( self::ADDRESS );
				break;
			case 'limited':
				set_transient( self::PAUSE, 'limited', max( 1, $answer['retry_after'] ) );
				break;
			case 'test_cap':
				// The daily cap answers with no wait time; one hour keeps a busy test from
				// asking again on every press.
				set_transient( self::PAUSE, 'test_cap', HOUR_IN_SECONDS );
				break;
			case 'unavailable':
				if ( false === get_transient( self::FAILED_AT ) ) {
					set_transient( self::FAILED_AT, time(), HOUR_IN_SECONDS );
				} else {
					self::raise( self::UNREACHABLE );
				}
				break;
		}
		return $answer;
	}

	private static function request( string $method, string $path, string $key, ?array $body ): array {
		$response = wp_remote_request(
			self::HOST . $path,
			array(
				'method'      => $method,
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => array_filter(
					array(
						'Accept'       => 'application/json',
						'Content-Type' => 'application/json',
						'X-API-Key'    => $key,
					)
				),
				'body'        => null === $body ? null : wp_json_encode( $body ),
			)
		);
		$status      = (int) wp_remote_retrieve_response_code( $response );
		$data        = json_decode( wp_remote_retrieve_body( $response ), true );
		$retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
		$answer      = array(
			'kind'        => self::kind( $status, $data, $retry_after ),
			'status'      => $status,
			'body'        => is_array( $data ) ? $data : array(),
			'retry_after' => (int) $retry_after,
		);
		if ( 'ok' !== $answer['kind'] ) {
			self::log( $answer['kind'], $status );
		}
		return $answer;
	}

	private static function kind( int $status, $data, string $retry_after ): string {
		if ( $status >= 200 && $status < 300 ) {
			return 'ok';
		}
		switch ( $status ) {
			case 401:
			case 403:
				return 'refused';
			case 402:
				return 'balance';
			case 404:
				return 'not_found';
			case 409:
				return 'conflict';
			case 422:
				return self::names_a_return_address( $data ) ? 'address' : 'invalid';
			case 429:
				// A create limit says how long to wait; the daily test cap does not.
				return '' === $retry_after ? 'test_cap' : 'limited';
		}
		return $status >= 400 && $status < 500 ? 'invalid' : 'unavailable';
	}

	private static function names_a_return_address( $data ): bool {
		foreach ( $data['detail'] ?? array() as $error ) {
			if ( array_intersect( $error['loc'] ?? array(), array( 'success_url', 'cancel_url' ) ) ) {
				return true;
			}
		}
		return false;
	}

	// Time, kind and status only: never a key, a check reference, an address or an order.
	public static function log( string $kind, int $status ): void {
		if ( ! AgeRail_Age_Check_Settings::get()['log'] ) {
			return;
		}
		$log   = (array) get_option( self::LOG, array() );
		$log[] = array(
			'time'   => time(),
			'kind'   => $kind,
			'status' => $status,
		);
		update_option( self::LOG, array_slice( $log, -50 ), false );
	}

	private static function raise( string $flag ): void {
		if ( false === get_transient( $flag ) ) {
			set_transient( $flag, 1 );
		}
	}

	private static function lower( string $flag ): void {
		if ( false !== get_transient( $flag ) ) {
			delete_transient( $flag );
		}
	}
}
