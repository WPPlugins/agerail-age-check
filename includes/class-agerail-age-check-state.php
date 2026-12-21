<?php

defined( 'ABSPATH' ) || exit;

// Every query here is on the plugin's own table and reads the row as it stands: a claim through
// the object cache could let two orders take one pass. `prepare()` takes its values as one array.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

/**
 * The one store of open checks and passes, one row per browser, so both positions share it and
 * a one-order pass is claimed in one atomic step. A row is found by the SHA-256 of a random
 * handle the browser carries; it holds nothing about the person, and the AgeRail check
 * reference only while the check is open.
 *
 * The table also keeps, for a day, whether an address that claimed to be a search crawler was
 * confirmed. That row is found by a hash of the address keyed with the site's own salt, so the
 * address itself is stored nowhere and no browser handle leads to it.
 */
final class AgeRail_Age_Check_State {

	const TABLE = 'agerail_age_check_state';

	// The shop session key and the cookie name that carry the handle.
	const CARRIER = 'agerail_age_check';

	const CLEANUP = 'agerail_age_check_cleanup';

	// A check page left open longer ends as expired at AgeRail anyway.
	const CHECK_LIFETIME = HOUR_IN_SECONDS;

	const UNUSED_PASS_LIFETIME = HOUR_IN_SECONDS;

	// A confirmed crawler's row; no pass ever has this mode.
	const CRAWLER = 'bot';

	public static function register(): void {
		add_action( self::CLEANUP, array( __CLASS__, 'cleanup' ) );
		// Paid, or placed for an offline payment: the order no longer needs its pass for a retry.
		foreach ( array( 'on-hold', 'processing', 'completed' ) as $status ) {
			add_action( 'woocommerce_order_status_' . $status, array( __CLASS__, 'release' ) );
		}
	}

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	// Integer columns carry the display width MariaDB reports, so activating again changes
	// nothing: dbDelta would otherwise alter them each time, and that ends any open transaction.
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
handle char(64) NOT NULL,
reference varchar(64) NOT NULL DEFAULT '',
secret char(64) NOT NULL DEFAULT '',
age tinyint(3) unsigned NOT NULL DEFAULT 0,
mode varchar(4) NOT NULL DEFAULT '',
landing varchar(2048) NOT NULL DEFAULT '',
started int(10) unsigned NOT NULL DEFAULT 0,
pass_age tinyint(3) unsigned NOT NULL DEFAULT 0,
pass_mode varchar(4) NOT NULL DEFAULT '',
pass_until int(10) unsigned NOT NULL DEFAULT 0,
order_id bigint(20) unsigned NOT NULL DEFAULT 0,
PRIMARY KEY  (handle)
) " . $wpdb->get_charset_collate() . ';'
		);
		// Activating again must not add a second daily event.
		if ( ! wp_next_scheduled( self::CLEANUP ) ) {
			wp_schedule_event( time(), 'daily', self::CLEANUP );
		}
	}

	public static function uninstall(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', self::table() ) );
		wp_clear_scheduled_hook( self::CLEANUP );
	}

	/**
	 * Called only when a person presses "Check my age", the one moment a handle, and with it the
	 * plugin's cookie, is made. Asking at every order keeps the handle in the shop session and
	 * sets no cookie; a remembered pass needs the cookie, which lasts as long as the pass.
	 */
	public static function carry(): void {
		$handle = self::handle();
		if ( '' === $handle ) {
			$handle = self::random();
		}
		if ( self::remembered() ) {
			setcookie(
				self::CARRIER,
				$handle,
				array(
					'expires'  => time() + AgeRail_Age_Check_Settings::hours() * HOUR_IN_SECONDS,
					'path'     => '/',
					'domain'   => (string) COOKIE_DOMAIN,
					'secure'   => true,
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
			$_COOKIE[ self::CARRIER ] = $handle;
			return;
		}
		// A guest keeps the shop session across the trip to the check page only with its cookie.
		WC()->session->set_customer_session_cookie( true );
		WC()->session->set( self::CARRIER, $handle );
	}

	/**
	 * This browser's row, or null. A row whose check and pass have both run out is deleted.
	 *
	 * @return array|null
	 */
	public static function read() {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE handle = %s', self::table(), self::key() ), ARRAY_A );
		if ( $row && (int) $row['pass_until'] <= time() && (int) $row['started'] <= time() - self::CHECK_LIFETIME ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE handle = %s', self::table(), self::key() ) );
			return null;
		}
		return $row;
	}

	public static function open( string $reference, string $value, int $age, string $mode, string $landing ): void {
		global $wpdb;
		$check = array( $reference, self::hash( $value ), $age, $mode, $landing, time() );
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (handle, reference, secret, age, mode, landing, started) VALUES (%s, %s, %s, %d, %s, %s, %d)
				ON DUPLICATE KEY UPDATE reference = %s, secret = %s, age = %d, mode = %s, landing = %s, started = %d',
				array_merge( array( self::table(), self::key() ), $check, $check )
			)
		);
	}

	/**
	 * @param array|null $row This browser's row.
	 */
	public static function is_open( $row, string $value ): bool {
		return $row && '' !== $row['reference'] && (int) $row['started'] > time() - self::CHECK_LIFETIME && hash_equals( $row['secret'], self::hash( $value ) );
	}

	/**
	 * The pass takes the age and mode the check was started with, and the reference goes. It lands
	 * only while the row still holds the check that was looked up: a newer check started during the
	 * lookup may need a higher age, and stays open.
	 *
	 * @return bool Whether the pass was granted.
	 */
	public static function grant( string $reference ): bool {
		global $wpdb;
		$until = time() + ( self::remembered() ? AgeRail_Age_Check_Settings::hours() * HOUR_IN_SECONDS : self::UNUSED_PASS_LIFETIME );
		return 1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET pass_age = age, pass_mode = mode, pass_until = %d, order_id = 0, reference = '', secret = '' WHERE handle = %s AND reference = %s",
				self::table(),
				$until,
				self::key(),
				$reference
			)
		);
	}

	// Like grant(), only while the row still holds that check: a newer one stays open.
	public static function drop( string $reference ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET reference = '', secret = '' WHERE handle = %s AND reference = %s", self::table(), self::key(), $reference ) );
	}

	/**
	 * Whether this browser holds a pass for the age in the mode. A one-order pass an order has
	 * claimed still stands behind that order's retry; only the age step asks for an unclaimed one.
	 */
	public static function passes( int $age, string $mode, bool $unclaimed = false ): bool {
		$row = self::read();
		return $row && $row['pass_mode'] === $mode && (int) $row['pass_until'] > time() && (int) $row['pass_age'] >= $age
			&& ( ! $unclaimed || self::remembered() || 0 === (int) $row['order_id'] );
	}

	/**
	 * One order takes a one-order pass in one statement: the row lock lets exactly one of two
	 * simultaneous orders set itself, and a retry of the same unpaid order finds itself. A
	 * remembered pass covers every order while it lasts.
	 */
	public static function claim( int $order_id, int $age, string $mode ): bool {
		global $wpdb;
		if ( self::remembered() ) {
			return self::passes( $age, $mode );
		}
		$valid = array( self::key(), $mode, time(), $age );
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET order_id = %d WHERE handle = %s AND pass_mode = %s AND pass_until > %d AND pass_age >= %d AND order_id = 0',
				array_merge( array( self::table(), $order_id ), $valid )
			)
		);
		$holder = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT order_id FROM %i WHERE handle = %s AND pass_mode = %s AND pass_until > %d AND pass_age >= %d',
				array_merge( array( self::table() ), $valid )
			)
		);
		return (int) $holder === $order_id;
	}

	public static function release( int $order_id ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET pass_age = 0, pass_mode = '', pass_until = 0, order_id = 0 WHERE order_id = %d", self::table(), $order_id ) );
	}

	/**
	 * @return bool|null The answer kept for the address, or null when none is.
	 */
	public static function crawler( string $address ) {
		global $wpdb;
		$mode = $wpdb->get_var( $wpdb->prepare( 'SELECT pass_mode FROM %i WHERE handle = %s AND pass_until > %d', self::table(), self::address_key( $address ), time() ) );
		return null === $mode ? null : self::CRAWLER === $mode;
	}

	public static function remember_crawler( string $address, bool $confirmed ): void {
		global $wpdb;
		$answer = array( $confirmed ? self::CRAWLER : '', time() + DAY_IN_SECONDS );
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (handle, pass_mode, pass_until) VALUES (%s, %s, %d) ON DUPLICATE KEY UPDATE pass_mode = %s, pass_until = %d',
				array_merge( array( self::table(), self::address_key( $address ) ), $answer, $answer )
			)
		);
	}

	public static function cleanup(): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE pass_until <= %d AND started <= %d', self::table(), time(), time() - self::CHECK_LIFETIME ) );
	}

	public static function random(): string {
		return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
	}

	// Site entry always remembers its pass for a time; checkout only when the owner chose one.
	private static function remembered(): bool {
		$settings = AgeRail_Age_Check_Settings::get();
		return 'checkout' !== $settings['position'] || $settings['memory'] > 0;
	}

	private static function handle(): string {
		if ( self::remembered() ) {
			return sanitize_text_field( wp_unslash( $_COOKIE[ self::CARRIER ] ?? '' ) );
		}
		return (string) WC()->session->get( self::CARRIER, '' );
	}

	// A browser that carries no handle maps to the hash of nothing, which no row ever has:
	// a row is written only after carry().
	private static function key(): string {
		return self::hash( self::handle() );
	}

	private static function hash( string $value ): string {
		return hash( 'sha256', $value );
	}

	private static function address_key( string $address ): string {
		return hash_hmac( 'sha256', $address, wp_salt( 'auth' ) );
	}
}
