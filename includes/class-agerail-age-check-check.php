<?php

defined( 'ABSPATH' ) || exit;

/**
 * Only a status lookup for the check this browser started grants a pass: the values on the
 * return address are written by the browser and prove nothing, and every failure grants nothing.
 */
final class AgeRail_Age_Check_Check {

	const QUERY = 'agerail-age-check';

	const NONCE = 'agerail_age_check_start';

	// A second press within this time creates no second check.
	const PRESS_INTERVAL = 10;

	public static function register(): void {
		add_action( 'template_redirect', array( __CLASS__, 'route' ), 1 );
	}

	public static function route(): void {
		$step = sanitize_key( wp_unslash( $_GET[ self::QUERY ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a visitor's step; the check's own value proves a return.
		// With no position running, or WooCommerce gone at checkout, there is no check to start or answer.
		if ( ( ! self::entry() && '' === AgeRail_Age_Check_Checkout::mode() ) || ! in_array( $step, array( 'start', 'return', 'cancel' ), true ) ) {
			return;
		}
		// Each answer here belongs to one person and one check.
		nocache_headers();
		switch ( $step ) {
			case 'start':
				self::send( self::start(), AgeRail_Age_Check_Entry::asked() );
				break;
			case 'return':
				self::send( self::answer(), (string) ( AgeRail_Age_Check_State::read()['landing'] ?? '' ) );
				break;
			case 'cancel':
				self::cancel();
				break;
		}
	}

	/**
	 * The one place a check is created: a pressed button, never a page load.
	 *
	 * @return string The page to show when the check could not be created.
	 */
	public static function start(): string {
		$age     = self::entry() ? AgeRail_Age_Check_Entry::age_needed() : AgeRail_Age_Check_Checkout::age_needed();
		$landing = self::entry() ? AgeRail_Age_Check_Entry::asked() : 'checkout';
		$row     = AgeRail_Age_Check_State::read();
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) ), self::NONCE ) || 0 === $age || ( $row && (int) $row['started'] > time() - self::PRESS_INTERVAL ) ) {
			self::leave( $landing );
		}
		$mode  = AgeRail_Age_Check_Settings::get()['state'];
		$value = AgeRail_Age_Check_State::random();
		// Both return addresses carry a value made for this check, so no cache can serve one
		// person's answer to another.
		$answer = AgeRail_Age_Check_Api::create_session(
			AgeRail_Age_Check_Settings::key( $mode ),
			array(
				'target_age'  => $age,
				'success_url' => self::address( 'return', $value ),
				'cancel_url'  => self::address( 'cancel', $value ),
			)
		);
		if ( 'ok' !== $answer['kind'] ) {
			return 'unavailable';
		}
		AgeRail_Age_Check_State::carry();
		AgeRail_Age_Check_State::open( $answer['body']['session_id'], $value, $age, $mode, $landing );
		wp_redirect( $answer['body']['verification_url'] ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- AgeRail's check page, off this site.
		exit;
	}

	/**
	 * The lookup uses the key of the mode the check was started in, not the shop's mode now.
	 *
	 * @return string The page to show when the answer grants no pass.
	 */
	public static function answer(): string {
		$row     = AgeRail_Age_Check_State::read();
		$landing = (string) ( $row['landing'] ?? '' );
		if ( ! AgeRail_Age_Check_State::is_open( $row, self::query( 'c' ) ) || ! hash_equals( $row['reference'], self::query( 'session' ) ) ) {
			self::leave( $landing );
		}
		$answer = AgeRail_Age_Check_Api::session_status( AgeRail_Age_Check_Settings::key( $row['mode'] ), $row['reference'] );
		if ( 'not_found' === $answer['kind'] || 'conflict' === $answer['kind'] ) {
			AgeRail_Age_Check_State::drop( $row['reference'] );
			self::leave( $landing );
		}
		if ( 'ok' !== $answer['kind'] ) {
			return 'unavailable';
		}
		if ( 'PENDING' === $answer['body']['status'] ) {
			return 'pending';
		}
		if ( 'PASSED' !== $answer['body']['status'] ) {
			AgeRail_Age_Check_State::drop( $row['reference'] );
			return 'failed';
		}
		if ( ! AgeRail_Age_Check_State::grant( $row['reference'] ) ) {
			self::leave( $landing );
		}
		if ( 'test' === $row['mode'] ) {
			AgeRail_Age_Check_Settings::update(
				array(
					'tested'    => AgeRail_Age_Check_Settings::get()['connection'],
					'tested_at' => time(),
				)
			);
		}
		if ( ! self::entry() ) {
			wc_add_notice( __( 'Thank you. Your age is confirmed. You can complete your order.', 'agerail-age-check' ) );
		}
		self::leave( $landing );
	}

	public static function cancel(): void {
		$row = AgeRail_Age_Check_State::read();
		if ( AgeRail_Age_Check_State::is_open( $row, self::query( 'c' ) ) ) {
			AgeRail_Age_Check_State::drop( $row['reference'] );
		}
		self::leave( (string) ( $row['landing'] ?? '' ) );
	}

	/**
	 * @param string $landing At site entry, the page the check lands on.
	 */
	public static function send( string $state, string $landing = '' ): void {
		nocache_headers();
		// WordPress before 6.8 leaves `no-store` and `private` out for a signed-out visitor, and
		// this page, with its own form, is for this visitor alone.
		header( 'Cache-Control: no-cache, must-revalidate, max-age=0, no-store, private' );
		// A page cache that stores pages whatever their headers say honours only this signal; it
		// would otherwise give one visitor's answer, with its check reference, to the next.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the page caches' own name.
		}
		// A feed's address already announced a feed; this answer is a page.
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		self::page( $state, $landing );
		exit;
	}

	// "Continue" posts the reference back in the body, so no address the plugin builds holds it.
	private static function continue_form(): array {
		return array(
			'action' => self::address( 'return', self::query( 'c' ) ),
			'method' => 'post',
			'fields' => array( 'session' => self::query( 'session' ) ),
		);
	}

	/**
	 * The plugin's own complete page, sent before any theme runs: one sentence, buttons that are
	 * forms, and links. It loads no script and nothing from another host.
	 *
	 * @param string $state   ask, failed, pending or unavailable.
	 * @param string $landing At site entry, the page the check lands on. The start button posts
	 *                        to that page's own address, the one place it is read from a request.
	 */
	public static function page( string $state, string $landing = '' ): void {
		$start = array(
			'action' => self::entry() ? add_query_arg( self::QUERY, 'start', '' === $landing ? '/' : $landing ) : self::address( 'start' ),
			'method' => 'post',
			'fields' => array( '_wpnonce' => wp_create_nonce( self::NONCE ) ),
		);
		/* translators: %d: the minimum age, for example 18. */
		$gate  = __( 'This site is for visitors aged %d or over. Please confirm your age to continue. It only takes a moment. You will leave this site briefly and come back.', 'agerail-age-check' );
		$pages = array(
			'ask'         => array(
				self::entry() ? sprintf( $gate, AgeRail_Age_Check_Settings::get()['age'] ) : __( 'Your cart holds age-restricted products. Before you pay, please confirm your age. It only takes a moment. You will leave the shop briefly and come back to your order.', 'agerail-age-check' ),
				array( __( 'Check my age', 'agerail-age-check' ) => $start ),
			),
			'failed'      => array(
				__( 'We could not confirm your age. You can try again.', 'agerail-age-check' ),
				array( __( 'Try again', 'agerail-age-check' ) => $start ),
			),
			'pending'     => array(
				__( 'Your age check is not finished yet. If you are doing it on your phone, finish it there and press Continue.', 'agerail-age-check' ),
				array(
					__( 'Continue', 'agerail-age-check' )    => self::continue_form(),
					__( 'Start again', 'agerail-age-check' ) => $start,
				),
			),
			'unavailable' => array(
				__( 'The age check is not available right now. Please try again in a few minutes.', 'agerail-age-check' ),
				array( __( 'Try again', 'agerail-age-check' ) => $start ),
			),
		);
		list( $text, $buttons ) = $pages[ $state ];
		$links                  = self::entry() ? AgeRail_Age_Check_Entry::links() : array( __( 'Back to cart', 'agerail-age-check' ) => wc_get_cart_url() );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php echo esc_attr( get_option( 'blog_charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?php echo esc_html( __( 'Age check', 'agerail-age-check' ) . ' - ' . get_bloginfo( 'name' ) ); ?></title>
<style>
:root { color-scheme: light dark; --bg: #f6f7f7; --card: #fff; --ink: #1d2327; --muted: #50575e; --line: #dcdcde; --button: #1d2327; --button-ink: #fff; }
@media (prefers-color-scheme: dark) { :root { --bg: #16181b; --card: #1f2226; --ink: #eceef0; --muted: #b4b9be; --line: #33373c; --button: #eceef0; --button-ink: #16181b; } }
* { box-sizing: border-box; }
body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 24px 16px; background: var(--bg); color: var(--ink); font: 17px/1.55 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
main { width: 100%; max-width: 30rem; background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 32px 28px; text-align: center; }
.site { margin: 0 0 20px; font-size: 15px; color: var(--muted); }
h1 { margin: 0 0 12px; font-size: 26px; line-height: 1.25; }
p { margin: 0 0 24px; color: var(--muted); }
form { margin: 0 0 12px; }
button { display: block; width: 100%; min-height: 52px; border: 1px solid var(--button); border-radius: 10px; background: var(--button); color: var(--button-ink); font: inherit; font-weight: 600; cursor: pointer; }
form + form button { background: transparent; color: var(--ink); }
nav { margin-top: 20px; font-size: 15px; display: flex; gap: 20px; justify-content: center; flex-wrap: wrap; }
nav a { color: var(--ink); text-underline-offset: 3px; }
</style>
</head>
<body>
<main>
<p class="site"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></p>
<h1><?php esc_html_e( 'Age check', 'agerail-age-check' ); ?></h1>
<p><?php echo esc_html( $text ); ?></p>
		<?php foreach ( $buttons as $label => $form ) : ?>
<form method="<?php echo esc_attr( $form['method'] ); ?>" action="<?php echo esc_url( $form['action'] ); ?>">
			<?php foreach ( $form['fields'] as $name => $value ) : ?>
<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
<button type="submit"><?php echo esc_html( $label ); ?></button>
</form>
		<?php endforeach; ?>
<nav>
		<?php foreach ( $links as $label => $url ) : ?>
<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
</nav>
</main>
</body>
</html>
		<?php
	}

	private static function address( string $step, string $value = '' ): string {
		return add_query_arg( array_filter( array( self::QUERY => $step, 'c' => $value ) ), home_url( '/' ) );
	}

	// From the address, or for `session` after "Continue", from the form.
	private static function query( string $name ): string {
		return sanitize_text_field( wp_unslash( $_REQUEST[ $name ] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- a visitor's check, proved by its own value.
	}

	// Back to where the person was going; the gate or the age step shows again there if they
	// still need it. At site entry that is the page kept with their check, else the home page.
	private static function leave( string $landing ): void {
		if ( ! self::entry() ) {
			$landing = wc_get_checkout_url();
		}
		wp_safe_redirect( '' === $landing ? home_url( '/' ) : $landing );
		exit;
	}

	private static function entry(): bool {
		return '' !== AgeRail_Age_Check_Entry::mode();
	}
}
