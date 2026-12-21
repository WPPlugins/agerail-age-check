<?php

defined( 'ABSPATH' ) || exit;

/**
 * The refusals sit on WooCommerce's own checkout hooks, so they stand behind every payment
 * method that places its order through them, whichever it is.
 */
final class AgeRail_Age_Check_Checkout {

	// One record per order: result, age, time, and the id of the order it was written for.
	const RECORD = '_agerail_age_check_record';

	// The record is stored whole, so a "not checked" result is found inside the stored value;
	// these query keys mean the same to both order storages.
	const UNCHECKED = array(
		'meta_key'     => self::RECORD, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'meta_value'   => '"unchecked"', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		'meta_compare' => 'LIKE',
	);

	// The orders list address that shows only the orders marked "not checked".
	const LIST_KEY = 'agerail-age-check';

	public static function register(): void {
		add_action( 'template_redirect', array( __CLASS__, 'age_step' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate' ), 10, 2 );
		// Early, so a refused order stops before other plugins act on it.
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'claim' ), 1 );
		add_action( 'woocommerce_checkout_validate_order_before_payment', array( __CLASS__, 'validate_order' ), 1, 2 );
		add_action( 'woocommerce_before_pay_action', array( __CLASS__, 'pay' ) );
		add_action( 'woocommerce_admin_order_data_after_order_details', array( __CLASS__, 'show_record' ) );
		add_filter( 'woocommerce_privacy_export_order_personal_data', array( __CLASS__, 'export' ), 10, 2 );
		add_action( 'woocommerce_privacy_remove_order_personal_data', array( __CLASS__, 'erase' ) );
		foreach ( array( 'on-hold', 'processing', 'completed' ) as $status ) {
			add_action( 'woocommerce_order_status_' . $status, array( __CLASS__, 'mark' ), 10, 2 );
		}
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( __CLASS__, 'list_unchecked' ) );
		add_filter( 'request', array( __CLASS__, 'list_unchecked' ) );
	}

	/**
	 * The mode the checkout position runs in, or '' when it is off: not chosen, switched off, or
	 * WooCommerce too old for the block checkout's refusal hook.
	 */
	public static function mode(): string {
		$settings = AgeRail_Age_Check_Settings::get();
		return 'checkout' === $settings['position'] && 'off' !== $settings['state'] && AgeRail_Age_Check_Settings::checkout_available() ? $settings['state'] : '';
	}

	// In test mode only managers are checked.
	public static function age_needed(): int {
		return '' !== self::mode() && self::checked() ? AgeRail_Age_Check_Marks::lines_age( WC()->cart->get_cart() ) : 0;
	}

	// Whether this browser must pass a check for the age before it buys: not while the checkout
	// position is off, not for a person this mode does not check, not with a pass for the age,
	// one no order has taken when it starts a new order.
	public static function needs_check( int $age, bool $new_order = false ): bool {
		$mode = self::mode();
		return $age > 0 && '' !== $mode && self::checked() && ! AgeRail_Age_Check_State::passes( $age, $mode, $new_order );
	}

	public static function age_step(): void {
		if ( self::shows_age_step() ) {
			AgeRail_Age_Check_Check::send( 'ask' );
		}
	}

	public static function shows_age_step(): bool {
		$age = '' !== self::mode() && is_checkout() && ! is_order_received_page() && ! is_checkout_pay_page() ? self::age_needed() : 0;
		return $age > 0 && ! AgeRail_Age_Check_State::passes( $age, self::mode(), true );
	}

	// Classic checkout, before any order exists. The age is read again from the cart here, so a
	// product added after a pass at a lower age needs a new check.
	public static function validate( array $data, WP_Error $errors ): void {
		$age = self::age_needed();
		if ( ( $age > 0 && ! AgeRail_Age_Check_State::passes( $age, self::mode() ) ) || AgeRail_Age_Check_Entry::needs_check() ) {
			$errors->add( 'agerail-age-check', self::refusal() );
		}
	}

	/**
	 * Classic checkout, after the order is made and before any payment starts: the order claims
	 * the pass, and a lost claim ends the checkout.
	 *
	 * @param int $order_id Order id.
	 * @throws Exception WooCommerce shows its message and stops the checkout.
	 */
	public static function claim( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! self::accepted( $order, self::order_age( $order ) ) ) {
			throw new Exception( esc_html( self::refusal() ) );
		}
	}

	// Block checkout and the Store API: the order exists, so it is checked and claims in one place.
	public static function validate_order( WC_Order $order, WP_Error $errors ): void {
		if ( AgeRail_Age_Check_Entry::needs_check() || ! self::accepted( $order, self::order_age( $order ) ) ) {
			$errors->add( 'agerail-age-check', self::refusal() );
		}
	}

	// PayPal's "Pay Now" made this order in a request that passed PayPal's refusal, before paying
	// it. A lost claim holds nothing back: the order is paid and then marked "not checked".
	public static function made_by_paypal( WC_Order $order ): void {
		self::accepted( $order, AgeRail_Age_Check_Marks::lines_age( $order->get_items() ) );
	}

	// A pending order made through checkout is paid only with the pass its own record shows: a
	// shopper whose order lost the claim still holds that order's "Pay" link.
	public static function pay( WC_Order $order ): void {
		$mode = self::mode();
		if ( '' !== $mode && self::checked() && self::order_age( $order ) > 0 && ! self::passed( $order, $mode ) ) {
			wc_add_notice( __( 'Please confirm your age before you pay. Go to your cart and order again.', 'agerail-age-check' ), 'error' );
		}
	}

	public static function show_record( WC_Order $order ): void {
		$record = self::record_of( $order ) ?? self::first_passed( $order );
		if ( $record ) {
			printf( '<p class="form-field form-field-wide">%s<br>%s</p>', esc_html( self::label( $record ) ), esc_html( self::time( $record ) ) );
		}
	}

	public static function export( array $data, WC_Order $order ): array {
		$record = self::record_of( $order );
		if ( $record ) {
			$data[] = array(
				'name'  => self::label( $record ),
				'value' => self::time( $record ),
			);
		}
		return $data;
	}

	/**
	 * An order paid, or placed for an offline payment, with restricted products and no record of
	 * its own came a way the refusals before payment do not stand on, such as another tool or a
	 * renewal whose first order did not pass, or lost its pass to another order. It is marked and
	 * kept as it is: holding a paid order is not the plugin's to do.
	 *
	 * @param int      $order_id Order id.
	 * @param WC_Order $order    The order.
	 */
	public static function mark( $order_id, WC_Order $order ): void {
		if ( '' === self::mode() || 'admin' === $order->get_created_via() || self::record_of( $order ) ) {
			return;
		}
		$age = AgeRail_Age_Check_Marks::lines_age( $order->get_items() );
		if ( $age > 0 && ! self::first_passed( $order ) ) {
			self::record( $order, 'unchecked', $age );
		}
	}

	/**
	 * @return int[] The orders placed in the last 30 days that are marked "not checked".
	 */
	public static function unchecked(): array {
		return wc_get_orders(
			self::UNCHECKED + array(
				'limit'        => -1,
				'return'       => 'ids',
				'date_created' => '>' . ( time() - 30 * DAY_IN_SECONDS ),
			)
		);
	}

	public static function unchecked_url(): string {
		$list = Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'admin.php?page=wc-orders' : 'edit.php?post_type=shop_order';
		return add_query_arg( self::LIST_KEY, 'unchecked', admin_url( $list ) );
	}

	// The orders list's query, in either order storage, for the address of unchecked_url().
	public static function list_unchecked( array $query ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a filter on a list, no change.
		return 'unchecked' === sanitize_key( wp_unslash( $_GET[ self::LIST_KEY ] ?? '' ) ) ? array_merge( $query, self::UNCHECKED ) : $query;
	}

	// "Passed (18+)" on a named order is personal data, so it goes when WooCommerce erases the order's.
	public static function erase( WC_Order $order ): void {
		$order->delete_meta_data( self::RECORD );
		$order->save();
	}

	/**
	 * The record an order holds for itself. A record copied onto another order, by a duplicate or
	 * a renewal, names the order it was written for and counts for no other.
	 *
	 * @return array|null
	 */
	public static function record_of( WC_Order $order ) {
		$record = $order->get_meta( self::RECORD );
		return is_array( $record ) && (int) $record['order'] === $order->get_id() ? $record : null;
	}

	/**
	 * A WooCommerce Subscriptions renewal repeats the purchase of its subscription's first order,
	 * so a "passed" that first order holds for itself stands for the renewal; a pass in test mode
	 * does not. Nothing is written on the renewal.
	 *
	 * @return array|null The first order's record, naming that order, or null.
	 */
	private static function first_passed( WC_Order $order ) {
		$subscriptions = function_exists( 'wcs_get_subscriptions_for_renewal_order' ) ? wcs_get_subscriptions_for_renewal_order( $order ) : array();
		$first         = $subscriptions ? reset( $subscriptions )->get_parent() : false;
		$record        = $first ? self::record_of( $first ) : null;
		return $record && 'passed' === $record['result'] ? array(
			'result' => 'first',
			'first'  => $first->get_order_number(),
		) + $record : null;
	}

	private static function checked(): bool {
		return AgeRail_Age_Check_Settings::checks( self::mode() );
	}

	// Orders made in the admin or through the REST interface are outside this version.
	private static function order_age( WC_Order $order ): int {
		return in_array( $order->get_created_via(), array( 'checkout', 'store-api' ), true ) ? AgeRail_Age_Check_Marks::lines_age( $order->get_items() ) : 0;
	}

	private static function accepted( WC_Order $order, int $age ): bool {
		$mode = self::mode();
		if ( '' === $mode || 0 === $age ) {
			return true;
		}
		if ( ! self::checked() ) {
			self::record( $order, 'skipped', $age );
			return true;
		}
		if ( ! AgeRail_Age_Check_State::claim( $order->get_id(), $age, $mode ) ) {
			return false;
		}
		self::record( $order, 'live' === $mode ? 'passed' : 'test', $age );
		return true;
	}

	// A test pass releases nothing in live mode, and a live pass nothing in test mode.
	private static function passed( WC_Order $order, string $mode ): bool {
		$record = self::record_of( $order );
		return $record && ( 'live' === $mode ? 'passed' : 'test' ) === $record['result'];
	}

	// A retry of the same order keeps its record and adds no second note.
	private static function record( WC_Order $order, string $result, int $age ): void {
		$record = self::record_of( $order );
		if ( $record && $record['result'] === $result && $record['age'] === $age ) {
			return;
		}
		$record = array(
			'result' => $result,
			'age'    => $age,
			'time'   => time(),
			'order'  => $order->get_id(),
		);
		$order->update_meta_data( self::RECORD, $record );
		$order->save();
		$order->add_order_note( self::label( $record ) );
	}

	private static function label( array $record ): string {
		$labels = array(
			/* translators: %d: the minimum age, for example 18. */
			'passed'    => __( 'Age check: passed (%d+)', 'agerail-age-check' ),
			/* translators: %d: the minimum age, for example 18. */
			'test'      => __( 'Age check: passed in test mode (%d+)', 'agerail-age-check' ),
			/* translators: %d: the minimum age, for example 18. */
			'skipped'   => __( 'Age check: skipped, test mode (%d+)', 'agerail-age-check' ),
			/* translators: %d: the minimum age, for example 18. */
			'unchecked' => __( 'Age check: not checked (%d+)', 'agerail-age-check' ),
			/* translators: 1: the minimum age, for example 18; 2: the number of the subscription's first order. */
			'first'     => __( 'Age check: passed on the first order #%2$s (%1$d+)', 'agerail-age-check' ),
		);
		return sprintf( $labels[ $record['result'] ], $record['age'], $record['first'] ?? '' );
	}

	private static function time( array $record ): string {
		return wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $record['time'] );
	}

	// Plain text: the block checkout escapes it.
	public static function refusal(): string {
		return __( 'Please confirm your age before you place this order. Reload this page to start.', 'agerail-age-check' );
	}
}
