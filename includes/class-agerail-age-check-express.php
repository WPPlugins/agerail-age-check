<?php

defined( 'ABSPATH' ) || exit;

/**
 * Other payment plugins' fast-pay buttons. PayPal's "Pay Now" makes and pays an order inside
 * PayPal's own approve request, away from both of WooCommerce's refusals, so PayPal's two request
 * hooks refuse whatever the fast-pay switch says; no button changes. The switch, off by default,
 * adds the payment plugins' own display filters, so their buttons wait for a pass. Each name was
 * read in the releases the test rig pins; the "not checked" mark on the order catches what this
 * misses.
 */
final class AgeRail_Age_Check_Express {

	// PayPal's buttons away from the checkout, as its create request names them.
	const NEW_ORDER_CONTEXTS = array( 'product', 'cart', 'cart-block', 'mini-cart' );

	public static function register(): void {
		add_action( 'woocommerce_paypal_payments_create_order_request_started', array( __CLASS__, 'refuse_create' ) );
		add_action( 'woocommerce_paypal_payments_approve_order_request_started', array( __CLASS__, 'refuse_approve' ) );
		if ( ! AgeRail_Age_Check_Settings::get()['fast_pay'] ) {
			return;
		}
		add_filter( 'wc_stripe_hide_payment_request_on_product_page', array( __CLASS__, 'stripe_product' ), 10, 2 );
		add_filter( 'wc_stripe_show_payment_request_on_cart', array( __CLASS__, 'show_for_cart' ) );
		add_filter( 'wc_stripe_show_payment_request_on_checkout', array( __CLASS__, 'show_for_cart' ) );
		add_filter( 'wcpay_payment_request_is_product_supported', array( __CLASS__, 'woopayments_product' ), 10, 2 );
		add_filter( 'wcpay_payment_request_is_cart_supported', array( __CLASS__, 'show_for_cart' ) );
		add_filter( 'woocommerce_paypal_payments_product_buttons_disabled', array( __CLASS__, 'paypal_product' ), 10, 2 );
		add_filter( 'woocommerce_paypal_payments_buttons_disabled', array( __CLASS__, 'hide_for_cart' ) );
	}

	/**
	 * @param bool         $hide Whether Stripe hides its buttons on this product page.
	 * @param WP_Post|null $post The page's post.
	 */
	public static function stripe_product( $hide, $post ): bool {
		return $hide || ( $post && self::product_waits( $post->ID ) );
	}

	/**
	 * @param bool            $supported Whether WooPayments shows its buttons for the product.
	 * @param WC_Product|null $product   The page's product.
	 */
	public static function woopayments_product( $supported, $product ): bool {
		return $supported && ! ( $product && self::product_waits( $product->get_id() ) );
	}

	/**
	 * @param bool  $disabled Whether PayPal hides its buttons on this product page.
	 * @param array $context  The page's product under `product`, when it has one.
	 */
	public static function paypal_product( $disabled, $context ): bool {
		return $disabled || ( isset( $context['product'] ) && self::product_waits( $context['product']->get_id() ) );
	}

	public static function show_for_cart( $show ): bool {
		return $show && ! self::cart_waits();
	}

	public static function hide_for_cart( $hide ): bool {
		return $hide || self::cart_waits();
	}

	/**
	 * A button away from the checkout starts a new order, so it needs a pass that can still take
	 * one; the checkout and order-pay pages need a pass for the age, as WooCommerce's own
	 * refusals do.
	 *
	 * @param array $data PayPal's create request; `context` names the button.
	 */
	public static function refuse_create( array $data ): void {
		self::refuse( in_array( $data['context'], self::NEW_ORDER_CONTEXTS, true ) );
	}

	/**
	 * Asked with `should_create_wc_order`, "Pay Now" makes and pays the order inside this
	 * request, so it needs a pass that can still take a new order, and that order takes the pass
	 * like a checkout order.
	 *
	 * @param array $data PayPal's approve request.
	 */
	public static function refuse_approve( array $data ): void {
		self::refuse( ! empty( $data['should_create_wc_order'] ) );
		add_action( 'woocommerce_paypal_payments_woocommerce_order_created_from_cart', array( 'AgeRail_Age_Check_Checkout', 'made_by_paypal' ) );
	}

	/**
	 * PayPal's create-order request answers the shopper with a RuntimeException's message, and
	 * its script shows an approve-order message only for code 100, the code of PayPal's own
	 * card refusal; any other exception ends in a general error.
	 *
	 * @throws RuntimeException The refusal, while the cart waits for a check or site entry for its pass.
	 */
	private static function refuse( bool $new_order ): void {
		if ( self::cart_waits( $new_order ) || AgeRail_Age_Check_Entry::needs_check() ) {
			throw new RuntimeException( esc_html( AgeRail_Age_Check_Checkout::refusal() ), 100 );
		}
	}

	private static function product_waits( int $product ): bool {
		return AgeRail_Age_Check_Checkout::needs_check( AgeRail_Age_Check_Marks::product_age( $product ) );
	}

	// Stripe's settings upgrade asks its cart filter on `admin_init`, where an admin page has no cart.
	private static function cart_waits( bool $new_order = false ): bool {
		return null !== WC()->cart && AgeRail_Age_Check_Checkout::needs_check( AgeRail_Age_Check_Checkout::age_needed(), $new_order );
	}
}
