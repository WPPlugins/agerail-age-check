<?php

defined( 'ABSPATH' ) || exit;

/**
 * "Connect to AgeRail": an authorization code with a proof key, both ends server to server,
 * so the keys never pass through a browser.
 */
final class AgeRail_Age_Check_Connect {

	// Per signed-in admin, for as long as AgeRail keeps the request open.
	const PENDING = 'agerail_age_check_connect_';

	public static function register(): void {
		add_action( 'admin_post_agerail_age_check_connect', array( __CLASS__, 'start' ) );
		add_action( 'admin_post_agerail_age_check_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_agerail_age_check_keys', array( __CLASS__, 'save_keys' ) );
	}

	public static function authorize( string $action ): void {
		check_admin_referer( $action );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Only an administrator can change the age check.', 'agerail-age-check' ), '', array( 'response' => 403 ) );
		}
	}

	public static function start(): void {
		self::authorize( 'agerail_age_check_connect' );
		if ( ! AgeRail_Age_Check_Settings::https() ) {
			AgeRail_Age_Check_Admin::back();
		}
		$verifier = self::random();
		$state    = self::random();
		$answer   = AgeRail_Age_Check_Api::connect_start(
			array(
				'platform'       => 'wordpress',
				'return_url'     => add_query_arg(
					array(
						'agerail-connect' => 'return',
						'state'           => $state,
					),
					AgeRail_Age_Check_Admin::url( 'https' )
				),
				'success_url'    => home_url( '/?agerail-age-check=return', 'https' ),
				'cancel_url'     => home_url( '/?agerail-age-check=cancel', 'https' ),
				'code_challenge' => self::base64url( hash( 'sha256', $verifier, true ) ),
			)
		);
		if ( 'ok' !== $answer['kind'] ) {
			AgeRail_Age_Check_Admin::back( 'not_connected' );
		}
		set_transient(
			self::PENDING . get_current_user_id(),
			array(
				'state'    => $state,
				'verifier' => $verifier,
				'request'  => $answer['body']['request_id'],
			),
			30 * MINUTE_IN_SECONDS
		);
		wp_redirect( $answer['body']['approval_url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- AgeRail's approval page, off this site.
		exit;
	}

	// Runs on the settings page's load hook, which WordPress reaches only for a user with the
	// page's capability. The state value, not a nonce, ties the return to the admin who
	// started it; a return without a code is the dashboard's Cancel.
	public static function finish(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state value is the check.
		if ( ! isset( $_GET['agerail-connect'] ) ) {
			return;
		}
		$pending = get_transient( self::PENDING . get_current_user_id() );
		$state   = sanitize_text_field( wp_unslash( $_GET['state'] ?? '' ) );
		$code    = sanitize_text_field( wp_unslash( $_GET['code'] ?? '' ) );
		// phpcs:enable
		if ( false === $pending || ! hash_equals( $pending['state'], $state ) || '' === $code ) {
			AgeRail_Age_Check_Admin::back( 'not_connected' );
		}
		delete_transient( self::PENDING . get_current_user_id() );
		$answer = AgeRail_Age_Check_Api::connect_exchange(
			array(
				'request_id'    => $pending['request'],
				'code'          => $code,
				'code_verifier' => $pending['verifier'],
			)
		);
		if ( 'ok' !== $answer['kind'] ) {
			AgeRail_Age_Check_Admin::back( 'not_connected' );
		}
		AgeRail_Age_Check_Settings::store_keys(
			array(
				'test' => $answer['body']['test_key'],
				'live' => $answer['body']['live_key'],
			)
		);
		AgeRail_Age_Check_Settings::update(
			array(
				'company'    => $answer['body']['company_name'],
				'state'      => 'test',
				'connection' => self::random(),
			)
		);
		AgeRail_Age_Check_Api::clear();
		AgeRail_Age_Check_Admin::back();
	}

	public static function disconnect(): void {
		self::authorize( 'agerail_age_check_disconnect' );
		self::end();
		AgeRail_Age_Check_Admin::back();
	}

	// Also the first step of uninstalling.
	public static function end(): void {
		// The keys go whatever AgeRail answers: a shop that asked to disconnect is never left
		// holding them because the call failed.
		AgeRail_Age_Check_Api::connect_disconnect( AgeRail_Age_Check_Settings::key( 'test' ) );
		delete_option( AgeRail_Age_Check_Settings::KEYS );
		AgeRail_Age_Check_Settings::update(
			array(
				'company'    => '',
				'state'      => 'off',
				'connection' => '',
			)
		);
		AgeRail_Age_Check_Api::clear();
	}

	public static function save_keys(): void {
		self::authorize( 'agerail_age_check_keys' );
		$keys  = (array) get_option( AgeRail_Age_Check_Settings::KEYS, array() );
		$new   = array();
		$wrong = false;
		foreach ( array( 'test', 'live' ) as $mode ) {
			$key = sanitize_text_field( wp_unslash( $_POST[ $mode ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- authorize() checked the nonce.
			// The fields are never filled in with the stored keys, so an empty one keeps its key.
			if ( AgeRail_Age_Check_Settings::fits( $key, $mode ) ) {
				$new[ $mode ] = $key;
			} elseif ( '' !== $key ) {
				$wrong = true;
			}
		}
		// No key to store is no new connection: the test check "Go live" needs, the mode and the
		// notices stay as they are.
		if ( ! $new ) {
			AgeRail_Age_Check_Admin::back( $wrong ? 'wrong_key' : '' );
		}
		AgeRail_Age_Check_Settings::store_keys( array_merge( $keys, $new ) );
		// New keys are a new connection, which a test check must prove again before "Go live".
		AgeRail_Age_Check_Settings::update( array( 'connection' => self::random() ) );
		if ( 'off' === AgeRail_Age_Check_Settings::get()['state'] ) {
			AgeRail_Age_Check_Settings::update( array( 'state' => 'test' ) );
		}
		AgeRail_Age_Check_Api::clear();
		AgeRail_Age_Check_Admin::back( $wrong ? 'wrong_key' : 'saved' );
	}

	private static function random(): string {
		return self::base64url( random_bytes( 32 ) );
	}

	private static function base64url( string $bytes ): string {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' );
	}
}
