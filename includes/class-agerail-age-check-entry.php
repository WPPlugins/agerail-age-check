<?php

defined( 'ABSPATH' ) || exit;

/**
 * Site entry: every page view without a pass gets the gate before the theme runs, so no
 * content, feed included, is ever built for it. Sign-in, the admin and the machine addresses
 * (REST, AJAX, cron, XML-RPC, payment callbacks) never reach the gate; the REST routes that
 * carry the pages' content, the shop's Store API, WooCommerce's AJAX address and any other AJAX
 * call that builds a product answer 401 instead.
 */
final class AgeRail_Age_Check_Entry {

	// The time WordPress built the response. A full-page cache or a CDN that answers before
	// WordPress runs never reaches the gate; the self-check reads this back to find one.
	const HEADER = 'X-AgeRail-Age-Check';

	// The cart hash, `<time>.<keyed hash of the cart token, the route and that time>`, which the
	// plugin adds to PayPal Payments' own call from this site's server to its Store API while
	// PayPal's shipping callback is handled, so only that call opens the two routes below.
	const CART_HASH_HEADER = 'X-AgeRail-Age-Check-Cart-Hash';

	// How far, either way, a cart hash's time may stand from the time it is checked: the call back
	// to this site is immediate, but a loaded host can queue it.
	const CART_HASH_SECONDS = 30;

	// PayPal Payments' shipping callback, matched as WordPress matches a route.
	const SHIPPING_CALLBACK_ROUTE = '#^/paypal/v1/shipping-callback$#i';

	// WordPress's own content routes, its abilities routes, which from 7.2 on answer any signed-in
	// user with the posts and pages, its oEmbed route and every Store API route, version-less
	// alias and the routes WooCommerce's UCP feature adds included, without regard to case, as
	// WordPress matches a route.
	const CONTENT_ROUTES = '#^/(wp/v2|wp-abilities|oembed/1\.0|wc/store|wc/ucp)(/|$)#i';

	// The Store API answers a write with the cart, and its UCP catalog routes answer a search with
	// the products, so both are refused whatever the method; WordPress's own routes only for
	// reading.
	const STORE_ROUTES = '#^/wc/(store|ucp)(/|$)#i';

	// The two Store API routes PayPal Payments' shipping callback calls from this site's server,
	// matched like the refusal: version-less alias included, without regard to case.
	const CART_TOKEN_ROUTES = '#^/wc/store(/v1)?/cart/(update-customer|select-shipping-rate)$#i';

	/**
	 * PayPal Payments' shipping callback while WordPress handles it, or null.
	 *
	 * @var WP_REST_Request|null
	 */
	private static $shipping_callback = null;

	// The calls that place an order: WooCommerce's checkout and PayPal Payments' create and approve
	// requests. The order hooks refuse them in the plugin's own words, which classic checkout
	// shows; to any other answer it shows only a generic error.
	const ORDER_CALLS = array( 'checkout', 'ppc-create-order', 'ppc-approve-order' );

	// The calls that finish paying an order already placed, so a visitor whose pass ends while
	// paying never has a payment stuck halfway: Stripe's intent verification, order status, failed
	// order and change-payment confirmation, and PayPal Payments' return and free-trial return.
	// WooPayments' own comes by admin-ajax.php.
	const PAYMENT_CALLS = array( 'wc_stripe_verify_intent', 'wc_stripe_update_order_status', 'wc_stripe_update_failed_order', 'wc_stripe_confirm_change_payment', 'ppc-return-url', 'ppc-free-trial-vault-return' );

	public static function register(): void {
		// Before WooCommerce answers its AJAX addresses (0).
		add_action( 'template_redirect', array( __CLASS__, 'refuse_wc_ajax' ), -1 );
		// admin-ajax.php runs admin_init before the call's own hook.
		add_action( 'admin_init', array( __CLASS__, 'refuse_admin_ajax' ) );
		// After WooCommerce's AJAX addresses (0) and the check's addresses (1), which stay open.
		add_action( 'template_redirect', array( __CLASS__, 'gate' ), 2 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'refuse_content' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'mark_route' ), 10, 3 );
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'enter_shipping_callback' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'leave_shipping_callback' ), 10, 3 );
		add_filter( 'ppcp_request_args', array( __CLASS__, 'add_cart_hash' ), 10, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'refuse_add_to_cart' ) );
		add_action( AgeRail_Age_Check_State::CLEANUP, array( __CLASS__, 'self_check' ) );
		add_action( 'admin_post_agerail_age_check_cache', array( __CLASS__, 'check_again' ) );
	}

	// The mode site entry runs in, or '' when it is not the chosen position or is switched off.
	public static function mode(): string {
		$settings = AgeRail_Age_Check_Settings::get();
		return 'entry' === $settings['position'] && 'off' !== $settings['state'] ? $settings['state'] : '';
	}

	// One age for the whole site; product and category marks play no part here.
	public static function age_needed(): int {
		$mode = self::mode();
		return '' !== $mode && AgeRail_Age_Check_Settings::checks( $mode ) ? (int) AgeRail_Age_Check_Settings::get()['age'] : 0;
	}

	// WooCommerce's two order hooks and PayPal's two request hooks ask this too, so an order placed
	// without opening a page is refused.
	public static function needs_check(): bool {
		$age = self::age_needed();
		return $age > 0 && ! AgeRail_Age_Check_State::passes( $age, self::mode() );
	}

	public static function gate(): void {
		if ( '' === self::mode() ) {
			return;
		}
		self::mark();
		if ( self::stops() ) {
			// WordPress's own sitemap step serves the index, each provider's pages and both
			// stylesheets, and exits; every request it lets through, one that only carries a
			// sitemap value included, gets the gate.
			wp_sitemaps_get_server()->render_sitemaps();
			AgeRail_Age_Check_Check::send( 'ask', self::asked() );
		} elseif ( ( is_robots() || is_favicon() ) && self::needs_check() && ! AgeRail_Age_Check_Crawlers::confirmed() ) {
			// WordPress's template loader answers these after this hook. Answered here, nothing
			// later on it, such as WooCommerce's redirect to a search's one product, answers such an
			// address, whatever else it carries; one with a checkout link gets the gate above.
			if ( is_robots() ) {
				do_action( 'do_robots' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own robots.txt action.
			} else {
				do_action( 'do_favicon' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own favicon action.
			}
			exit;
		} elseif ( self::refuses() ) {
			self::withhold();
		}
	}

	/**
	 * An open page drawn for a visitor the gate stops shows nothing of the shop that WordPress
	 * draws through its blocks, widgets and shortcodes: every block WooCommerce names, or a
	 * variation whose namespace it names, the Mini-Cart a block theme's header holds included, and
	 * every widget and shortcode WooCommerce's own code defines render empty. A page builder that
	 * calls a widget itself passes by WordPress's widget filter; of WooCommerce's widgets only the
	 * cart widget still asks whether to hide. A cart filled while a pass held stays in the shop
	 * session for the next pass; the Mini-Cart loads it into the page's data before any markup, so
	 * the block is not rendered at all. Set for this page alone, so an email WooCommerce builds
	 * from blocks while a webhook or a background job runs keeps its content. Another plugin's
	 * product widget is not withheld.
	 */
	private static function withhold(): void {
		add_filter( 'pre_render_block', array( __CLASS__, 'skip_block' ), 10, 2 );
		add_filter( 'widget_display_callback', array( __CLASS__, 'skip_widget' ), 10, 2 );
		add_filter( 'pre_do_shortcode_tag', array( __CLASS__, 'skip_shortcode' ), 10, 2 );
		// The cart widget asks this before it prints, also when a page builder calls it itself,
		// past WordPress's widget filter; its script would fill its empty box from the browser's own
		// stored copy of the cart.
		add_filter( 'woocommerce_widget_cart_is_hidden', '__return_true' );
	}

	/**
	 * WooCommerce's Products (Beta) block is WordPress's query block with WooCommerce's namespace.
	 *
	 * @param string|null $content An earlier filter's answer, or null.
	 * @param array       $block   The block about to render.
	 * @return string|null
	 */
	public static function skip_block( $content, $block ) {
		return 0 === strpos( (string) $block['blockName'], 'woocommerce/' ) || 0 === strpos( (string) ( $block['attrs']['namespace'] ?? '' ), 'woocommerce/' ) ? '' : $content;
	}

	/**
	 * A sidebar's widget, one a legacy-widget block holds and one a theme prints with
	 * `the_widget()` alike.
	 *
	 * @param array|false $instance The widget's settings, or false.
	 * @param WP_Widget   $widget   The widget.
	 * @return array|false
	 */
	public static function skip_widget( $instance, $widget ) {
		return self::woocommerces( get_class( $widget ) ) ? false : $instance;
	}

	/**
	 * Read from the shortcode's callback, so a tag WooCommerce lets a shop rename is withheld too.
	 *
	 * @param false|string $output An earlier filter's answer, or false.
	 * @param string       $tag    The shortcode's tag.
	 * @return false|string
	 */
	public static function skip_shortcode( $output, $tag ) {
		return is_callable( $GLOBALS['shortcode_tags'][ $tag ] ?? null, false, $name ) && self::woocommerces( (string) strstr( $name, '::', true ) ) ? '' : $output;
	}

	// A class WooCommerce's own code defines, its brands' included. On Windows the two paths can
	// differ in their separators.
	private static function woocommerces( string $class ): bool {
		return defined( 'WC_ABSPATH' ) && class_exists( $class ) && 0 === strpos( wp_normalize_path( (string) ( new ReflectionClass( $class ) )->getFileName() ), wp_normalize_path( WC_ABSPATH ) );
	}

	/**
	 * The block editor reads the content routes with the editor signed in, so only a visitor the
	 * gate stops who cannot edit posts is refused.
	 *
	 * @param mixed           $result  An earlier filter's answer, or null.
	 * @param WP_REST_Server  $server  The REST server.
	 * @param WP_REST_Request $request The request.
	 * @return mixed
	 */
	public static function refuse_content( $result, $server, $request ) {
		$route = $request->get_route();
		if ( ( ( preg_match( self::STORE_ROUTES, $route ) && ! self::names_its_cart( $request ) ) || ( in_array( $request->get_method(), array( 'GET', 'HEAD' ), true ) && preg_match( self::CONTENT_ROUTES, $route ) ) )
			&& ! current_user_can( 'edit_posts' ) && self::stops() ) {
			return new WP_Error( 'agerail_age_check', self::refusal(), array( 'status' => 401 ) );
		}
		return $result;
	}

	/**
	 * PayPal's servers post the buyer's address and shipping choice to PayPal Payments' shipping
	 * callback with no cookie, and its handler passes them on from this site's own server to these
	 * two routes, naming the cart by its token. A cart token alone proves nothing: a cart filled
	 * under a pass outlives the pass in the shop session's cookie, and WooCommerce copies a cart
	 * into any browser that opens an address with its token. So the call must also carry a cart
	 * hash: a time within 30 seconds of now, either way, and the hash of the token, this route and
	 * that time keyed with this site's secret salt. Only this site's server can make one, and the
	 * plugin adds one only to the handler's own call for the order's own cart (add_cart_hash()). A
	 * hash made for one route opens neither the other route nor any other, and goes stale after
	 * 30 seconds; within them the same call can come again, which is the bound accepted: the hash
	 * never leaves this site's servers.
	 *
	 * @param WP_REST_Request $request The request.
	 */
	private static function names_its_cart( WP_REST_Request $request ): bool {
		$token = (string) $request->get_header( 'Cart-Token' );
		$hash  = explode( '.', (string) $request->get_header( self::CART_HASH_HEADER ), 2 );
		return '' !== $token && 1 === preg_match( self::CART_TOKEN_ROUTES, $request->get_route(), $route )
			&& 2 === count( $hash ) && 1 === preg_match( '/^[0-9]{1,11}$/', $hash[0] )
			&& abs( time() - (int) $hash[0] ) <= self::CART_HASH_SECONDS
			&& hash_equals( self::cart_hash( $token, 'cart/' . strtolower( $route[2] ), $hash[0] ), $hash[1] );
	}

	/**
	 * Remembers PayPal Payments' shipping callback while WordPress handles it, the only request
	 * whose calls to this site get a cart hash. The answer is unchanged.
	 *
	 * @param mixed           $response The answer so far.
	 * @param array           $handler  The route's handler.
	 * @param WP_REST_Request $request  The request.
	 * @return mixed
	 */
	public static function enter_shipping_callback( $response, $handler, $request ) {
		if ( $request instanceof WP_REST_Request && 1 === preg_match( self::SHIPPING_CALLBACK_ROUTE, $request->get_route() ) ) {
			self::$shipping_callback = $request;
		}
		return $response;
	}

	/**
	 * Forgets the shipping callback once WordPress has handled it. The answer is unchanged.
	 *
	 * @param mixed           $response The answer.
	 * @param array           $handler  The route's handler.
	 * @param WP_REST_Request $request  The request.
	 * @return mixed
	 */
	public static function leave_shipping_callback( $response, $handler, $request ) {
		if ( $request === self::$shipping_callback ) {
			self::$shipping_callback = null;
		}
		return $response;
	}

	/**
	 * PayPal Payments runs every call its server makes through this filter. PayPal Payments checks
	 * only that it stored the cart data of the order a shipping callback names, not that the
	 * callback's cart token is that order's cart. So a cart hash goes only to a call made while
	 * the shipping callback is handled, to one of the two routes at this site's REST address (by
	 * path or, with plain permalinks, by query), carrying the very cart token the callback names,
	 * and only when the cart data PayPal Payments stored for the callback's order names the shop
	 * session that token names. The token's session is read from its payload unchecked: the Store
	 * API checks the token's signature itself before it opens that session's cart. Nothing else in
	 * the call or in any other call changes, whether or not site entry runs.
	 *
	 * @param array  $args The call's arguments.
	 * @param string $url  The address called.
	 * @return array
	 */
	public static function add_cart_hash( $args, $url ) {
		$callback = self::$shipping_callback;
		if ( null === $callback || ! is_array( $args ) || ! is_array( $args['headers'] ?? null ) ) {
			return $args;
		}
		$token = '';
		foreach ( $args['headers'] as $name => $value ) {
			if ( 0 === strcasecmp( (string) $name, 'Cart-Token' ) ) {
				$token = is_string( $value ) ? $value : '';
				break;
			}
		}
		$route = self::shipping_route( (string) $url );
		if ( '' === $token || '' === $route || ! hash_equals( (string) $callback->get_param( 'cart_token' ), $token )
			|| ! self::is_orders_cart( (string) $callback->get_param( 'id' ), $token ) ) {
			return $args;
		}
		$time = (string) time();

		$args['headers'][ self::CART_HASH_HEADER ] = $time . '.' . self::cart_hash( $token, $route, $time );
		return $args;
	}

	// The shipping route, `cart/update-customer` or `cart/select-shipping-rate`, that a call to
	// this site's REST address names, or ''.
	private static function shipping_route( string $url ): string {
		$base = rest_url();
		if ( 0 !== strpos( $url, $base ) ) {
			return '';
		}
		$path = substr( $url, strlen( $base ) );
		$path = '/' . ltrim( substr( $path, 0, strcspn( $path, '?&#' ) ), '/' );
		return 1 === preg_match( self::CART_TOKEN_ROUTES, $path, $route ) ? 'cart/' . strtolower( $route[2] ) : '';
	}

	// Whether PayPal Payments stored the order's cart data for the shop session the token names.
	// Only a token of three plain base64url parts is read: base64 decoding skips characters
	// outside its alphabet, while WooCommerce strips a tag from the header before it checks the
	// token, so with anything else the two could read different tokens. An error PayPal Payments'
	// code raises after an update changed it means no hash, and one `paypal_cart_data` entry in
	// the plugin's error log.
	private static function is_orders_cart( string $order, string $token ): bool {
		$storage = 'WooCommerce\PayPalCommerce\Button\Session\CartDataTransientStorage';
		$payload = 1 === preg_match( '/^[A-Za-z0-9_-]+\.([A-Za-z0-9_-]+)\.[A-Za-z0-9_-]+$/D', $token, $parts )
			? json_decode( (string) base64_decode( strtr( $parts[1], '-_', '+/' ) ), true ) : null;
		$session = is_array( $payload ) && is_scalar( $payload['user_id'] ?? null ) ? (string) $payload['user_id'] : '';
		if ( '' === $order || '' === $session || ! class_exists( $storage ) ) {
			return false;
		}
		try {
			$cart = ( new $storage() )->get_by_paypal_order_id( $order );
			return null !== $cart && $session === (string) $cart->session_customer_id();
		} catch ( \Throwable $error ) {
			AgeRail_Age_Check_Api::log( 'paypal_cart_data', 0 );
			return false;
		}
	}

	private static function cart_hash( string $token, string $route, string $time ): string {
		return hash_hmac( 'sha256', $token . '|' . $route . '|' . $time, wp_salt( 'auth' ) );
	}

	/**
	 * WooCommerce adds the product an address names in `add-to-cart` on any address, an open
	 * page's included, before the gate runs, and the cart shows on the open pages, in the
	 * Mini-Cart a block theme's header holds. Refused with no notice, so nothing about the product
	 * reaches a page.
	 *
	 * @param mixed $passed An earlier filter's answer.
	 * @return mixed
	 */
	public static function refuse_add_to_cart( $passed ) {
		return self::refuses() ? false : $passed;
	}

	/**
	 * Every call to WooCommerce's AJAX address, whichever plugin answers it: the payment plugins'
	 * cart and product calls fill and read the cart without WooCommerce's add-to-cart validation,
	 * and a list of their names would miss each call a new version adds. WooCommerce reads the
	 * event the same way at template_redirect 0, before the gate.
	 */
	public static function refuse_wc_ajax(): void {
		$event = sanitize_text_field( get_query_var( 'wc-ajax' ) ?: wp_unslash( $_GET['wc-ajax'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which call this is, read as WooCommerce reads it.
		if ( '' !== $event && ! in_array( $event, array_merge( self::ORDER_CALLS, self::PAYMENT_CALLS ), true ) && self::refuses() ) {
			self::refuse();
		}
	}

	/**
	 * WooCommerce's own calls, those WC_AJAX answers, are refused at once, its checkout call apart.
	 * Any other call may be another plugin's form on an open page, so it is refused only once it
	 * builds a product, a cart fill included; the trap is set after every other admin_init
	 * callback, so only what the call itself does counts. It is not set for WooPayments'
	 * order-status call, which finishes paying an order already placed, nor for a background
	 * job's call to the site itself, one the async-request library WooCommerce and Action
	 * Scheduler bundle answers: Action Scheduler's queue runner and WooCommerce's background
	 * processes post one with the cookies of whatever request started them, the library checks
	 * the call's own nonce, and the jobs they run, WooCommerce's own among them, build products.
	 */
	public static function refuse_admin_ajax(): void {
		if ( ! wp_doing_ajax() ) {
			return;
		}
		$action = sanitize_text_field( wp_unslash( $_REQUEST['action'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which call this is.
		$event  = (string) preg_replace( '/^woocommerce_/', '', $action );
		$hook   = ( is_user_logged_in() ? 'wp_ajax_' : 'wp_ajax_nopriv_' ) . $action;
		if ( has_action( $hook, array( 'WC_AJAX', $event ) ) ) {
			if ( 'checkout' !== $event && self::refuses() ) {
				self::refuse();
			}
		} elseif ( self::refuses() && 'update_order_status' !== $action && ! self::answered_by_async_request( $hook ) ) {
			add_action( 'admin_init', array( __CLASS__, 'trap' ), PHP_INT_MAX );
		}
	}

	private static function answered_by_async_request( string $hook ): bool {
		foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof WP_Async_Request && 'maybe_handle' === $callback['function'][1] ) {
					return true;
				}
			}
		}
		return false;
	}

	// WooCommerce's product factory asks this filter for every product it builds, a variation
	// included.
	public static function trap(): void {
		add_filter( 'woocommerce_product_class', array( __CLASS__, 'refuse' ), 10, 0 );
	}

	public static function refuse(): void {
		self::mark();
		// The answer ends with WordPress's no-cache headers whenever its headers are still unsent,
		// as under WooCommerce's admin buffer, and before WordPress 6.8 those hold neither
		// `private` nor `no-store` for a visitor.
		add_filter( 'nocache_headers', array( __CLASS__, 'no_store' ) );
		wp_send_json_error( self::refusal(), 401 );
	}

	/**
	 * @param string[] $headers WordPress's no-cache headers.
	 * @return string[]
	 */
	public static function no_store( array $headers ): array {
		$headers['Cache-Control'] = 'private, no-store';
		return $headers;
	}

	// A visitor the gate would stop who cannot edit posts, whatever address it asks from. Open
	// pages play no part: the main query reads the call's own address, which names any page its
	// sender likes.
	private static function refuses(): bool {
		return ! current_user_can( 'edit_posts' ) && self::needs_check() && ! AgeRail_Age_Check_Crawlers::confirmed();
	}

	private static function refusal(): string {
		return __( 'Pass the age check on this site first.', 'agerail-age-check' );
	}

	/**
	 * Every answer of the refused routes, a passed visitor's and an editor's too: a cache that
	 * kept one would give it to a visitor without a pass. For a signed-in user WordPress sends
	 * its own no-cache header after this one, and it holds `private` and `no-store` too. The
	 * answer's own headers are sent after this one as well, and the Store API's cart routes set
	 * `no-store` alone there, so the answer carries the marking too.
	 *
	 * @param WP_HTTP_Response $response The answer.
	 * @param WP_REST_Server   $server   The REST server.
	 * @param WP_REST_Request  $request  The request.
	 * @return WP_HTTP_Response
	 */
	public static function mark_route( $response, $server, $request ) {
		if ( '' !== self::mode() && preg_match( self::CONTENT_ROUTES, $request->get_route() ) ) {
			self::mark();
			$response->header( 'Cache-Control', 'private, no-store' );
		}
		return $response;
	}

	/**
	 * The address this visitor asked for, as a path on this site: where a passed check lands,
	 * kept with the check on the server. One leading slash, so it never names another host.
	 */
	public static function asked(): string {
		$uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '/' ) );
		return '/' . ltrim( remove_query_arg( AgeRail_Age_Check_Check::QUERY, $uri ), '/' );
	}

	/**
	 * The gate's links: each open page that is published, the picked ones by their own title.
	 *
	 * @return string[] Address by link text.
	 */
	public static function links(): array {
		$links = array();
		foreach ( self::legal_pages() + array_fill_keys( AgeRail_Age_Check_Settings::get()['open'], '' ) as $page => $name ) {
			if ( 'publish' === get_post_status( $page ) ) {
				$links[ '' === $name ? get_the_title( $page ) : $name ] = get_permalink( $page );
			}
		}
		return $links;
	}

	/**
	 * Loads the home page as a visitor with no cookie and reads the time WordPress built it:
	 * fresh means WordPress answered; none, or one older than a minute, means a cache answered
	 * in its place; any answer but a page, or none, means it could not check.
	 */
	public static function self_check(): void {
		if ( '' === self::mode() ) {
			return;
		}
		$answer = AgeRail_Age_Check_Api::home_page();
		$built  = (int) wp_remote_retrieve_header( $answer, strtolower( self::HEADER ) );
		if ( 200 !== wp_remote_retrieve_response_code( $answer ) ) {
			$result = 'unknown';
		} else {
			$result = abs( time() - $built ) <= MINUTE_IN_SECONDS ? 'fresh' : 'cache';
		}
		AgeRail_Age_Check_Settings::update(
			array(
				'cache'    => $result,
				'cache_at' => time(),
			)
		);
	}

	/**
	 * Site entry takes effect at "Go live" and at a live switch to it. Pages a page-cache plugin
	 * stored before then would still reach visitors without the gate, and the self-check reads the
	 * home page only, so each common page-cache plugin first empties its store through the call
	 * it documents for that; a plugin that is absent is skipped, and no setting of it changes.
	 * "Check again" does the same, so a page-cache plugin's stored home page never holds "Go live"
	 * back; the daily self-check empties nothing. A host's or a CDN's cache is left to the
	 * self-check.
	 */
	public static function empty_caches_and_check(): void {
		if ( '' === self::mode() ) {
			return;
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache();
		}
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own purge action.
		self::self_check();
	}

	public static function check_again(): void {
		AgeRail_Age_Check_Connect::authorize( 'agerail_age_check_cache' );
		self::empty_caches_and_check();
		AgeRail_Age_Check_Admin::back();
	}

	// Gate and content alike: a page a cache kept for a visitor with a pass would be served to
	// one without.
	private static function mark(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the page caches' own name.
		}
		header( 'Cache-Control: private, no-store' );
		header( self::HEADER . ': ' . time() );
	}

	private static function stops(): bool {
		return self::needs_check() && ! self::open() && ! AgeRail_Age_Check_Crawlers::confirmed();
	}

	// WooCommerce's checkout link fills the cart from the address later on this hook, on any
	// address, and names a product it cannot add in its answer; this reads the link as it does.
	private static function open(): bool {
		$pages = array_merge( array_keys( self::legal_pages() ), AgeRail_Age_Check_Settings::get()['open'] );
		return ! get_query_var( 'checkout-link' ) && ( is_robots() || is_favicon() || ( $pages && is_page( $pages ) ) );
	}

	/**
	 * The privacy policy page WordPress names and the shop's terms page, always open.
	 *
	 * @return string[] Link text by page id.
	 */
	public static function legal_pages(): array {
		$pages = array(
			(int) get_option( 'wp_page_for_privacy_policy' ) => __( 'Privacy policy', 'agerail-age-check' ),
			(int) ( function_exists( 'wc_terms_and_conditions_page_id' ) ? wc_terms_and_conditions_page_id() : 0 ) => __( 'Terms', 'agerail-age-check' ),
		);
		unset( $pages[0] );
		return $pages;
	}
}
