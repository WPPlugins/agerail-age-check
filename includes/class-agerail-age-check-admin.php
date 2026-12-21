<?php

defined( 'ABSPATH' ) || exit;

final class AgeRail_Age_Check_Admin {

	const PAGE = 'agerail-age-check';

	const SCREEN = 'settings_page_agerail-age-check';

	const GUIDE = 'https://docs.agerail.com/guide/wordpress/choose-where-to-check';

	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_agerail_age_check_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_agerail_age_check_live', array( __CLASS__, 'go_live' ) );
		add_action( 'admin_post_agerail_age_check_test', array( __CLASS__, 'back_to_test' ) );
		add_action( 'admin_post_agerail_age_check_off', array( __CLASS__, 'switch_off' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_text' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AGERAIL_AGE_CHECK_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu(): void {
		$hook = add_options_page( __( 'AgeRail Age Check', 'agerail-age-check' ), __( 'Age check', 'agerail-age-check' ), 'manage_options', self::PAGE, array( __CLASS__, 'render' ) );
		add_action( 'load-' . $hook, array( 'AgeRail_Age_Check_Connect', 'finish' ) );
	}

	// Offered on WordPress's privacy policy guide. The plugin's docs page privacy-text.md holds
	// the same paragraphs in the four languages; the docs scan fails when the two differ.
	public static function privacy_text(): void {
		$paragraphs = array(
			__( 'This site uses the AgeRail Age Check plugin to ask visitors to confirm their age, before they see the site or before they buy products that have a minimum age.', 'agerail-age-check' ),
			__( "The age check takes place on AgeRail's own page. AgeRail then tells this site only whether you passed. AgeRail's privacy notice explains what AgeRail processes during the check: https://agerail.com/privacy", 'agerail-age-check' ),
			__( 'This site itself sends AgeRail nothing about you, only the minimum age and the addresses of this site that you come back to.', 'agerail-age-check' ),
			__( "To remember the result, this site keeps a short record on its own server. It holds a scrambled form of a random reference linked to your browser, the check you started (AgeRail's reference to it while it is open, the minimum age and the page you were going to), whether you passed and until when, and the order that used the pass.", 'agerail-age-check' ),
			__( 'A record ends one hour after a check that was not passed, or when the pass ends. Records that have ended are deleted once a day.', 'agerail-age-check' ),
			__( "If you buy products that have a minimum age, your order records whether you passed the age check. This stays with the order for as long as this site keeps the order, and is included when this site exports or erases the order's personal data.", 'agerail-age-check' ),
			__( 'If this site asks every visitor to confirm their age and lets search engines read its pages, a visitor that says it is a search engine is checked by looking up the name registered for its internet address. The answer is kept for one day, with the address only in a scrambled form that cannot be turned back.', 'agerail-age-check' ),
			__( "The plugin also keeps its settings, the keys that connect this site to AgeRail and a short error log on this site's server. None of these holds anything about you.", 'agerail-age-check' ),
			__( 'Cookie: agerail_age_check. This site sets it when you start an age check, if it remembers a passed check. It holds the random reference above and ends after the time this site remembers a passed check.', 'agerail-age-check' ),
		);
		wp_add_privacy_policy_content( 'AgeRail Age Check', '<p>' . implode( '</p><p>', array_map( 'esc_html', $paragraphs ) ) . '</p>' );
	}

	public static function url( string $scheme = 'admin' ): string {
		return admin_url( 'options-general.php?page=' . self::PAGE, $scheme );
	}

	public static function back( string $message = '' ): void {
		wp_safe_redirect( add_query_arg( array_filter( array( 'agerail-message' => $message ) ), self::url() ) );
		exit;
	}

	public static function action_links( array $links ): array {
		array_unshift( $links, sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Set up', 'agerail-age-check' ) ) );
		return $links;
	}

	public static function assets(): void {
		if ( ! in_array( get_current_screen()->id, self::screens(), true ) ) {
			return;
		}
		wp_enqueue_style( 'agerail-age-check-admin', plugins_url( 'assets/admin.css', AGERAIL_AGE_CHECK_FILE ), array(), self::version() );
		if ( self::SCREEN === get_current_screen()->id ) {
			wp_enqueue_script( 'agerail-age-check-admin', plugins_url( 'assets/admin.js', AGERAIL_AGE_CHECK_FILE ), array(), self::version(), true );
		}
	}

	// While live, a new position or product choice takes effect only when "Go live" would accept
	// it, so a live shop never skips those checks. A refused save keeps every old value and the
	// shop stays live: test mode checks managers only and would leave real visitors unchecked.
	public static function save(): void {
		AgeRail_Age_Check_Connect::authorize( 'agerail_age_check_save' );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- authorize() checked the nonce.
		$before   = AgeRail_Age_Check_Settings::get();
		$changes  = array();
		$position = sanitize_key( wp_unslash( $_POST['position'] ?? '' ) );
		if ( 'entry' === $position || ( 'checkout' === $position && AgeRail_Age_Check_Settings::checkout_available() ) ) {
			$changes['position'] = $position;
		}
		$scope = sanitize_key( wp_unslash( $_POST['scope'] ?? '' ) );
		if ( in_array( $scope, array( 'all', 'marked' ), true ) ) {
			$changes['scope'] = $scope;
		}
		// The stored product choice is only a default until checkout is chosen, so a save that
		// chooses checkout carries its own; one without changes nothing.
		if ( 'checkout' === ( $changes['position'] ?? '' ) && ! isset( $changes['scope'] ) ) {
			self::back( 'choose_products' );
		}
		if ( isset( $_POST['age'] ) ) {
			$age = absint( wp_unslash( $_POST['age'] ) );
			if ( $age >= 13 && $age <= 99 ) {
				$changes['age'] = $age;
			}
		}
		if ( isset( $_POST['memory'] ) ) {
			$memory = absint( wp_unslash( $_POST['memory'] ) );
			if ( in_array( $memory, array( 0, 1, 24, 48 ), true ) ) {
				$changes['memory'] = $memory;
			}
		}
		if ( isset( $_POST['log'] ) ) {
			$changes['log'] = '1' === sanitize_key( wp_unslash( $_POST['log'] ) );
		}
		if ( isset( $_POST['open'] ) ) {
			$changes['open'] = array_values( array_filter( array_map( 'absint', (array) wp_unslash( $_POST['open'] ) ) ) );
		}
		if ( isset( $_POST['crawlers'] ) ) {
			$changes['crawlers'] = '1' === sanitize_key( wp_unslash( $_POST['crawlers'] ) );
		}
		if ( isset( $_POST['fast_pay'] ) ) {
			$changes['fast_pay'] = '1' === sanitize_key( wp_unslash( $_POST['fast_pay'] ) );
		}
		// phpcs:enable
		AgeRail_Age_Check_Settings::update( $changes );
		if ( 'live' === $before['state'] && array_diff_assoc( array_intersect_key( $changes, array_flip( array( 'position', 'scope' ) ) ), $before ) ) {
			AgeRail_Age_Check_Entry::empty_caches_and_check();
			$refusal = self::not_ready();
			if ( '' !== $refusal ) {
				AgeRail_Age_Check_Settings::update( array_intersect_key( $before, $changes ) );
				self::back( $refusal );
			}
		}
		self::back( 'saved' );
	}

	// "Go live" makes no call to AgeRail: a test check passed on this connection already proved
	// that a check starts, returns and is read with this company's keys. At site entry it empties
	// the page-cache plugins' stores and checks the site's own cache first. Only test mode goes
	// live, so that self-check always runs; from off the owner goes back to test mode first.
	public static function go_live(): void {
		AgeRail_Age_Check_Connect::authorize( 'agerail_age_check_live' );
		if ( 'test' !== AgeRail_Age_Check_Settings::get()['state'] ) {
			self::back();
		}
		AgeRail_Age_Check_Entry::empty_caches_and_check();
		if ( '' === self::not_ready() ) {
			AgeRail_Age_Check_Settings::update( array( 'state' => 'live' ) );
			// Only test mode goes live, so a pause standing now came from the test key: the daily
			// cap counts test checks and the create limit counts per key, and neither binds the live one.
			delete_transient( AgeRail_Age_Check_Api::PAUSE );
		}
		self::back();
	}

	public static function back_to_test(): void {
		AgeRail_Age_Check_Connect::authorize( 'agerail_age_check_test' );
		AgeRail_Age_Check_Settings::update( array( 'state' => 'test' ) );
		self::back();
	}

	public static function switch_off(): void {
		AgeRail_Age_Check_Connect::authorize( 'agerail_age_check_off' );
		AgeRail_Age_Check_Settings::update( array( 'state' => 'off' ) );
		self::back();
	}

	// Why "Go live" cannot go ahead, as the key of its message, or '' when it can.
	public static function not_ready(): string {
		$settings = AgeRail_Age_Check_Settings::get();
		if ( 'checkout' === $settings['position'] && 'marked' === $settings['scope'] && ! AgeRail_Age_Check_Marks::anything_marked() ) {
			return 'mark_first';
		}
		if ( ! AgeRail_Age_Check_Settings::https() || '' === $settings['position'] || '' === $settings['tested'] || $settings['tested'] !== $settings['connection'] ) {
			return 'test_first';
		}
		if ( 'entry' === $settings['position'] && 'cache' === $settings['cache'] ) {
			return 'cache';
		}
		return '';
	}

	// Each notice shows while its cause lasts and is gone once the cause is fixed. On the
	// plugin's own page step 1 already says what the first two would.
	public static function notices(): void {
		$screen = get_current_screen()->id;
		if ( ! in_array( $screen, self::screens(), true ) ) {
			return;
		}
		$on_page = self::SCREEN === $screen;
		if ( ! $on_page && ! AgeRail_Age_Check_Settings::https() ) {
			self::notice( self::https_line() );
		} elseif ( ! $on_page && ! AgeRail_Age_Check_Settings::connected() ) {
			printf(
				'<div class="notice agerail-age-check-notice"><p>%s <a href="%s">%s</a></p></div>',
				esc_html__( 'The age check is not set up yet.', 'agerail-age-check' ),
				esc_url( self::url() ),
				esc_html__( 'Set up', 'agerail-age-check' )
			);
		}
		if ( 'test' === AgeRail_Age_Check_Settings::get()['state'] ) {
			self::notice( __( 'The age check is in test mode. Your visitors are not being checked.', 'agerail-age-check' ) );
		}
		if ( AgeRail_Age_Check_Settings::checkout_available() && current_user_can( 'edit_shop_orders' ) ) {
			self::unchecked_notice( count( AgeRail_Age_Check_Checkout::unchecked() ) );
		}
		if ( false !== get_transient( AgeRail_Age_Check_Api::REFUSED ) ) {
			echo '<div class="notice agerail-age-check-notice"><p>' . esc_html__( "AgeRail did not accept this site's connection, so nobody can pass the age check.", 'agerail-age-check' ) . '</p>';
			self::connect_button( __( 'Connect again', 'agerail-age-check' ), 'button' );
			echo '</div>';
		}
		if ( false !== get_transient( AgeRail_Age_Check_Api::BALANCE ) ) {
			self::notice( __( 'Your AgeRail checks are used up, so nobody can pass the age check. Top up your balance in your AgeRail account.', 'agerail-age-check' ) );
		}
		if ( false !== get_transient( AgeRail_Age_Check_Api::ADDRESS ) ) {
			self::notice( __( "Your site's address is not the one in your AgeRail account, so nobody can pass the age check. Change it under Settings in your AgeRail account.", 'agerail-age-check' ) );
		}
		if ( false !== get_transient( AgeRail_Age_Check_Api::UNREACHABLE ) ) {
			self::notice( __( 'AgeRail could not be reached several times in the last hour, so some visitors could not pass the age check.', 'agerail-age-check' ) );
		}
		if ( 'test_cap' === get_transient( AgeRail_Age_Check_Api::PAUSE ) ) {
			self::notice( __( "All of today's test checks are used. Please try again later.", 'agerail-age-check' ) );
		}
		if ( '' !== AgeRail_Age_Check_Entry::mode() && 'cache' === AgeRail_Age_Check_Settings::get()['cache'] ) {
			self::notice( self::cache_line( 'cache' ) );
		}
		if ( 'live' === AgeRail_Age_Check_Settings::get()['state'] && 'mark_first' === self::not_ready() ) {
			self::notice( __( 'No product is marked as age-restricted, so no one is asked for an age check. Mark a product or a category, or choose All products.', 'agerail-age-check' ) );
		}
		if ( function_exists( 'WC' ) && ! AgeRail_Age_Check_Settings::checkout_available() ) {
			self::notice( __( 'The age check at checkout needs WooCommerce 9.9 or newer. Please update WooCommerce.', 'agerail-age-check' ) );
		}
	}

	// Holds no key, no key prefix, no check reference and nothing about a visitor. The active
	// plugins line names every active plugin, which covers the payment and cache plugins.
	public static function report(): string {
		$settings = AgeRail_Age_Check_Settings::get();
		$plugins  = get_plugins();
		$active   = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			$active[] = isset( $plugins[ $file ] ) ? $plugins[ $file ]['Name'] . ' ' . $plugins[ $file ]['Version'] : $file;
		}
		$lines = array(
			'AgeRail Age Check ' . self::version(),
			'WordPress ' . get_bloginfo( 'version' ),
			'WooCommerce ' . ( function_exists( 'WC' ) ? WC()->version : 'not active' ),
			'PHP ' . PHP_VERSION,
			'Position: ' . ( '' === $settings['position'] ? 'not chosen' : $settings['position'] ),
			'State: ' . $settings['state'],
			'Remember a passed check: ' . ( AgeRail_Age_Check_Settings::hours() ? AgeRail_Age_Check_Settings::hours() . ' hours' : 'every order' ),
			'Search engines can read pages: ' . ( $settings['crawlers'] ? 'on' : 'off' ),
			'Error log: ' . ( $settings['log'] ? 'on' : 'off' ),
			'Company: ' . ( '' === $settings['company'] ? 'none' : $settings['company'] ),
			'Active plugins: ' . implode( ', ', $active ),
			'Last errors:',
		);
		foreach ( (array) get_option( AgeRail_Age_Check_Api::LOG, array() ) as $entry ) {
			$lines[] = gmdate( 'Y-m-d H:i:s', $entry['time'] ) . ' ' . $entry['kind'] . ' ' . $entry['status'];
		}
		return implode( "\n", $lines );
	}

	public static function render(): void {
		// "Try it yourself" shows a cache self-check no older than a day.
		if ( '' !== AgeRail_Age_Check_Entry::mode() && AgeRail_Age_Check_Settings::get()['cache_at'] < time() - DAY_IN_SECONDS ) {
			AgeRail_Age_Check_Entry::self_check();
		}
		$settings  = AgeRail_Age_Check_Settings::get();
		$connected = AgeRail_Age_Check_Settings::connected();
		$tested    = '' !== $settings['tested'] && $settings['tested'] === $settings['connection'];
		$not_ready = self::not_ready();
		$scope     = 'checkout' === $settings['position'] ? $settings['scope'] : '';
		$messages  = self::messages();
		$message   = sanitize_key( wp_unslash( $_GET['agerail-message'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which saved message to show, no change.
		?>
		<div class="wrap agerail-age-check">
			<h1><?php esc_html_e( 'AgeRail Age Check', 'agerail-age-check' ); ?></h1>
			<p class="agerail-age-check-lead"><?php esc_html_e( 'Visitors confirm their age before they see your site, or before they pay for age-restricted products.', 'agerail-age-check' ); ?></p>
			<hr class="wp-header-end">
			<?php
			if ( isset( $messages[ $message ] ) ) {
				self::notice( $messages[ $message ] );
			}
			?>

			<section class="agerail-age-check-step">
				<?php self::heading( 1, __( 'Connect your site', 'agerail-age-check' ), $connected ); ?>
				<?php if ( ! AgeRail_Age_Check_Settings::https() ) : ?>
					<p><?php echo esc_html( self::https_line() ); ?></p>
				<?php elseif ( $connected ) : ?>
					<div class="agerail-age-check-connected">
						<?php
						if ( '' === $settings['company'] ) {
							esc_html_e( 'Connected.', 'agerail-age-check' );
						} else {
							/* translators: %s: the name of the AgeRail company this site is connected to. */
							printf( esc_html__( 'Connected to AgeRail as %s.', 'agerail-age-check' ), '<strong>' . esc_html( $settings['company'] ) . '</strong>' );
						}
						self::confirm(
							'agerail_age_check_disconnect',
							__( 'Disconnect', 'agerail-age-check' ),
							'live' === $settings['state']
								? __( 'Disconnect? Your visitors will no longer be checked, and the keys that connect this site to AgeRail will be revoked.', 'agerail-age-check' )
								: __( 'Disconnect? The keys that connect this site to AgeRail will be revoked, and you will need to connect again to use the age check.', 'agerail-age-check' ),
							'button-link'
						);
						?>
					</div>
				<?php else : ?>
					<p><?php esc_html_e( 'Sign in to AgeRail, or create a free account, and come straight back here.', 'agerail-age-check' ); ?></p>
					<?php self::connect_button( __( 'Connect to AgeRail', 'agerail-age-check' ), 'button button-primary' ); ?>
				<?php endif; ?>
			</section>

			<section class="agerail-age-check-step">
				<?php self::heading( 2, __( 'Choose where to check', 'agerail-age-check' ), '' !== $settings['position'] ); ?>
				<?php self::form( 'agerail_age_check_save' ); ?>
					<label class="agerail-age-check-choice">
						<input type="radio" name="position" value="entry" <?php checked( 'entry', $settings['position'] ); ?>>
						<?php esc_html_e( 'When someone enters my site', 'agerail-age-check' ); ?>
					</label>
					<?php if ( AgeRail_Age_Check_Settings::checkout_available() ) : ?>
						<div class="agerail-age-check-choice">
							<label>
								<input type="radio" name="position" value="checkout" <?php checked( 'checkout', $settings['position'] ); ?>>
								<?php esc_html_e( 'At checkout, for age-restricted products', 'agerail-age-check' ); ?>
							</label>
							<div class="agerail-age-check-scope">
								<label><input type="radio" name="scope" value="all" <?php checked( 'all', $scope ); ?>> <?php esc_html_e( 'All products in my shop', 'agerail-age-check' ); ?></label>
								<label><input type="radio" name="scope" value="marked" <?php checked( 'marked', $scope ); ?>> <?php esc_html_e( 'Only the products and categories I mark', 'agerail-age-check' ); ?></label>
								<span class="agerail-age-check-note">
									<a href="<?php echo esc_url( admin_url( 'edit-tags.php?taxonomy=product_cat&post_type=product' ) ); ?>"><?php esc_html_e( 'Product categories', 'agerail-age-check' ); ?></a>
									<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=product' ) ); ?>"><?php esc_html_e( 'Products', 'agerail-age-check' ); ?></a>
								</span>
							</div>
						</div>
					<?php endif; ?>
					<p class="agerail-age-check-row">
						<label for="agerail-age-check-age"><strong><?php esc_html_e( 'Minimum age', 'agerail-age-check' ); ?></strong></label>
						<input type="number" id="agerail-age-check-age" name="age" class="small-text" min="13" max="99" value="<?php echo esc_attr( $settings['age'] ); ?>">
					</p>
					<details class="agerail-age-check-help" <?php echo '' === $settings['position'] ? 'open' : ''; ?>>
						<summary><?php esc_html_e( 'Help me choose', 'agerail-age-check' ); ?></summary>
						<p><?php esc_html_e( 'At site entry, every visitor confirms their age before any page is shown. Choose this when the pages themselves are for adults only.', 'agerail-age-check' ); ?></p>
						<p><?php esc_html_e( 'With site entry, your pages are built fresh for each visit and are not kept in a cache.', 'agerail-age-check' ); ?></p>
						<p><?php esc_html_e( 'At checkout, only shoppers who buy an age-restricted product confirm their age, just before they pay. Choose this when anyone may look and only buying is restricted.', 'agerail-age-check' ); ?></p>
						<p>
							<?php esc_html_e( 'Which one you need depends on what you sell and where. AgeRail cannot decide this for you.', 'agerail-age-check' ); ?>
							<a href="<?php echo esc_url( self::GUIDE ); ?>"><?php esc_html_e( 'Read the guide', 'agerail-age-check' ); ?></a>
						</p>
					</details>
					<?php submit_button( null, 'primary', 'agerail-age-check-save-where' ); ?>
				</form>
			</section>

			<section class="agerail-age-check-step">
				<?php self::heading( 3, __( 'Try it yourself', 'agerail-age-check' ), $tested ); ?>
				<?php if ( 'test' === $settings['state'] ) : ?>
					<p><?php esc_html_e( 'Test mode is on. Only you and other managers of this site see the age check. Your visitors are not checked yet, and test checks are free.', 'agerail-age-check' ); ?></p>
				<?php endif; ?>
				<div class="agerail-age-check-row">
					<?php if ( 'test' === $settings['state'] ) : ?>
						<a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Open my site', 'agerail-age-check' ); ?></a>
					<?php elseif ( 'off' === $settings['state'] && $connected ) : ?>
						<?php self::confirm( 'agerail_age_check_test', __( 'Back to test mode', 'agerail-age-check' ), __( 'Back to test mode? Your visitors will not be checked until you go live again.', 'agerail-age-check' ), 'button' ); ?>
					<?php endif; ?>
					<span class="agerail-age-check-note">
						<?php
						if ( $tested ) {
							/* translators: %s: the date of the passed test check, for example 3 December 2026. */
							echo esc_html( sprintf( __( 'You passed a test check on %s.', 'agerail-age-check' ), wp_date( get_option( 'date_format' ), $settings['tested_at'] ) ) );
						} else {
							esc_html_e( 'No test check yet.', 'agerail-age-check' );
						}
						?>
					</span>
				</div>
				<?php if ( '' !== AgeRail_Age_Check_Entry::mode() ) : ?>
					<div class="agerail-age-check-row">
						<?php self::form( 'agerail_age_check_cache' ); ?>
							<button type="submit" class="button"><?php esc_html_e( 'Check again', 'agerail-age-check' ); ?></button>
						</form>
						<span class="agerail-age-check-note"><?php echo esc_html( self::cache_line( $settings['cache'] ) ); ?></span>
					</div>
				<?php endif; ?>
			</section>

			<section class="agerail-age-check-step">
				<?php self::heading( 4, __( 'Go live', 'agerail-age-check' ), 'live' === $settings['state'] ); ?>
				<?php if ( 'live' === $settings['state'] ) : ?>
					<p><?php esc_html_e( 'The age check is live.', 'agerail-age-check' ); ?></p>
					<?php self::confirm( 'agerail_age_check_test', __( 'Back to test mode', 'agerail-age-check' ), __( 'Back to test mode? Your visitors will not be checked until you go live again.', 'agerail-age-check' ), 'button' ); ?>
					<?php self::confirm( 'agerail_age_check_off', __( 'Switch off', 'agerail-age-check' ), __( 'Switch off the age check? Visitors will not be asked for their age.', 'agerail-age-check' ), 'button' ); ?>
				<?php elseif ( 'test' === $settings['state'] && '' === $not_ready ) : ?>
					<div class="agerail-age-check-row">
						<?php
						self::confirm(
							'agerail_age_check_live',
							__( 'Go live', 'agerail-age-check' ),
							'entry' === $settings['position']
								? __( 'Go live? From now on, every visitor must pass the age check before seeing your site. Each check uses your free checks or your AgeRail balance.', 'agerail-age-check' )
								: __( 'Go live? From now on, every shopper whose cart holds an age-restricted product must pass the age check before paying. Each check uses your free checks or your AgeRail balance.', 'agerail-age-check' ),
							'button button-primary'
						);
						?>
					</div>
				<?php else : ?>
					<p class="agerail-age-check-row">
						<button type="button" class="button button-primary" disabled><?php esc_html_e( 'Go live', 'agerail-age-check' ); ?></button>
						<?php if ( '' !== $not_ready ) : ?>
							<span class="agerail-age-check-note"><?php echo esc_html( $messages[ $not_ready ] ); ?></span>
						<?php endif; ?>
					</p>
				<?php endif; ?>
			</section>

			<details class="agerail-age-check-more">
				<summary><?php esc_html_e( 'More options', 'agerail-age-check' ); ?></summary>
				<?php self::form( 'agerail_age_check_save' ); ?>
					<div class="agerail-age-check-option">
						<label class="agerail-age-check-label" for="agerail-age-check-memory"><?php esc_html_e( 'Remember a passed check', 'agerail-age-check' ); ?></label>
						<select id="agerail-age-check-memory" name="memory">
							<?php
							$memories = array(
								0  => __( 'Ask at every order', 'agerail-age-check' ),
								1  => __( 'For 1 hour', 'agerail-age-check' ),
								24 => __( 'For 24 hours', 'agerail-age-check' ),
								48 => __( 'For 48 hours', 'agerail-age-check' ),
							);
							if ( 'entry' === $settings['position'] ) {
								unset( $memories[0] );
							}
							foreach ( $memories as $hours => $label ) {
								printf( '<option value="%d" %s>%s</option>', (int) $hours, selected( $hours, AgeRail_Age_Check_Settings::hours(), false ), esc_html( $label ) );
							}
							?>
						</select>
						<p class="agerail-age-check-note"><?php esc_html_e( 'A person who passed is not asked again during this time. Every new check uses one of your checks.', 'agerail-age-check' ); ?></p>
						<?php if ( AgeRail_Age_Check_Settings::hours() ) : ?>
							<p class="agerail-age-check-note"><?php esc_html_e( "This sets one cookie in the visitor's browser. Add the line from the privacy guide to your cookie notice.", 'agerail-age-check' ); ?></p>
						<?php endif; ?>
					</div>
					<?php if ( 'entry' === $settings['position'] ) : ?>
						<?php self::entry_options( $settings ); ?>
					<?php elseif ( 'checkout' === $settings['position'] ) : ?>
						<?php self::fast_pay_option( $settings ); ?>
					<?php endif; ?>
					<div class="agerail-age-check-option">
						<input type="hidden" name="log" value="0">
						<label><input type="checkbox" name="log" value="1" <?php checked( $settings['log'] ); ?>> <?php esc_html_e( 'Keep an error log', 'agerail-age-check' ); ?></label>
						<p class="agerail-age-check-note"><?php esc_html_e( 'Notes when a check could not start. It never holds anything about a visitor.', 'agerail-age-check' ); ?></p>
					</div>
					<?php submit_button( null, 'primary', 'agerail-age-check-save-options' ); ?>
				</form>
				<div class="agerail-age-check-option">
					<button type="button" class="button" id="agerail-age-check-copy"><?php esc_html_e( 'Copy report for support', 'agerail-age-check' ); ?></button>
					<p class="agerail-age-check-note"><?php esc_html_e( 'Copies details about your setup that help us find a problem. Paste them into your message to hello@agerail.com.', 'agerail-age-check' ); ?></p>
					<textarea id="agerail-age-check-report" class="large-text code" rows="12" readonly hidden><?php echo esc_textarea( self::report() ); ?></textarea>
				</div>
				<details class="agerail-age-check-option agerail-age-check-keys">
					<summary><?php esc_html_e( 'I have keys from AgeRail', 'agerail-age-check' ); ?></summary>
					<p class="agerail-age-check-note"><?php esc_html_e( 'Only if AgeRail support gave you keys. The Connect button does this for you.', 'agerail-age-check' ); ?></p>
					<?php self::form( 'agerail_age_check_keys' ); ?>
						<p>
							<label class="agerail-age-check-label" for="agerail-age-check-test-key"><?php esc_html_e( 'Test key', 'agerail-age-check' ); ?></label>
							<input type="password" id="agerail-age-check-test-key" name="test" class="regular-text" autocomplete="off">
						</p>
						<p>
							<label class="agerail-age-check-label" for="agerail-age-check-live-key"><?php esc_html_e( 'Live key', 'agerail-age-check' ); ?></label>
							<input type="password" id="agerail-age-check-live-key" name="live" class="regular-text" autocomplete="off">
						</p>
						<?php submit_button( null, 'primary', 'agerail-age-check-save-keys' ); ?>
					</form>
				</details>
			</details>
		</div>
		<?php
	}

	private static function entry_options( array $settings ): void {
		?>
		<fieldset class="agerail-age-check-option">
			<legend class="agerail-age-check-label"><?php esc_html_e( 'Pages anyone can open', 'agerail-age-check' ); ?></legend>
			<p class="agerail-age-check-note"><?php esc_html_e( 'Your privacy policy and terms pages are always open. Pick more pages, for example your imprint.', 'agerail-age-check' ); ?></p>
			<input type="hidden" name="open[]" value="0">
			<?php foreach ( get_pages( array( 'exclude' => array_keys( AgeRail_Age_Check_Entry::legal_pages() ) ) ) as $page ) : ?>
				<label class="agerail-age-check-page"><input type="checkbox" name="open[]" value="<?php echo (int) $page->ID; ?>" <?php checked( in_array( $page->ID, $settings['open'], true ) ); ?>> <?php echo esc_html( get_the_title( $page ) ); ?></label>
			<?php endforeach; ?>
		</fieldset>
		<div class="agerail-age-check-option">
			<input type="hidden" name="crawlers" value="0">
			<label><input type="checkbox" name="crawlers" value="1" <?php checked( $settings['crawlers'] ); ?>> <?php esc_html_e( 'Search engines can read my pages', 'agerail-age-check' ); ?></label>
			<p class="agerail-age-check-note"><?php esc_html_e( 'Search engines we can confirm still read your pages, so people can find your site. Switch this off to show them the age check too. Your pages may then leave search results.', 'agerail-age-check' ); ?></p>
		</div>
		<?php
	}

	private static function fast_pay_option( array $settings ): void {
		?>
		<fieldset class="agerail-age-check-option">
			<legend class="agerail-age-check-label"><?php esc_html_e( 'Fast-pay buttons', 'agerail-age-check' ); ?></legend>
			<input type="hidden" name="fast_pay" value="0">
			<label><input type="checkbox" name="fast_pay" value="1" <?php checked( $settings['fast_pay'] ); ?>> <?php esc_html_e( "Hide other payment plugins' fast-pay buttons until the age check is passed", 'agerail-age-check' ); ?></label>
			<p class="agerail-age-check-note"><?php esc_html_e( 'Works with the Stripe, WooPayments and PayPal Payments plugins. Without a passed age check, orders from these fast-pay buttons are refused before payment, whether this switch is on or off. Check your product, cart and checkout pages after you switch it on.', 'agerail-age-check' ); ?></p>
		</fieldset>
		<?php
	}

	private static function unchecked_notice( int $count ): void {
		if ( 0 === $count ) {
			return;
		}
		printf(
			'<div class="notice agerail-age-check-notice"><p>%s <a href="%s">%s</a></p><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %d: a number of orders. */
					_n( '%d order with age-restricted products was placed without an age check in the last 30 days.', '%d orders with age-restricted products were placed without an age check in the last 30 days.', $count, 'agerail-age-check' ),
					$count
				)
			),
			esc_url( AgeRail_Age_Check_Checkout::unchecked_url() ),
			esc_html__( 'Show these orders', 'agerail-age-check' ),
			esc_html__( "Orders made outside the shop's checkout, such as by another tool, show as not checked. Subscription renewals show as checked when the first order passed the age check.", 'agerail-age-check' )
		);
	}

	// By the key a redirect back to the page carries; the last three are also why "Go live" waits.
	private static function messages(): array {
		return array(
			'saved'           => __( 'Your changes are saved.', 'agerail-age-check' ),
			'not_connected'   => __( 'AgeRail did not connect this site. Please try again in a few minutes.', 'agerail-age-check' ),
			'wrong_key'       => __( 'A key was not saved because test keys go under Test key and live keys under Live key.', 'agerail-age-check' ),
			'choose_products' => __( 'Choose which products need the age check, then save again.', 'agerail-age-check' ),
			'mark_first'      => __( 'Mark a product or a category first.', 'agerail-age-check' ),
			'test_first'      => __( 'Pass a test check first.', 'agerail-age-check' ),
			'cache'           => self::cache_line( 'cache' ),
		);
	}

	private static function cache_line( string $result ): string {
		$lines = array(
			'fresh'   => __( 'No cache is showing your pages without the age check.', 'agerail-age-check' ),
			'cache'   => __( "Your site's cache is showing pages without the age check. Clear the cache, then check again.", 'agerail-age-check' ),
			'unknown' => __( "We could not check your site's cache. Once you are live, open your site in a private window and make sure the age check shows.", 'agerail-age-check' ),
		);
		return $lines[ $result ];
	}

	// The main file's header is the one place the version is written.
	private static function version(): string {
		return get_file_data( AGERAIL_AGE_CHECK_FILE, array( 'version' => 'Version' ) )['version'];
	}

	private static function screens(): array {
		$screens = array( 'dashboard', 'plugins', self::SCREEN );
		return function_exists( 'wc_get_screen_ids' ) ? array_merge( $screens, wc_get_screen_ids() ) : $screens;
	}

	private static function https_line(): string {
		return __( 'Both of your site addresses under Settings, General must start with https before you can connect to AgeRail.', 'agerail-age-check' );
	}

	// WordPress's notice markup; the class replaces its one-side bar with an even border.
	private static function notice( string $text ): void {
		printf( '<div class="notice agerail-age-check-notice"><p>%s</p></div>', esc_html( $text ) );
	}

	private static function connect_button( string $label, string $class ): void {
		if ( ! AgeRail_Age_Check_Settings::https() ) {
			return;
		}
		self::form( 'agerail_age_check_connect' );
		printf( '<p><button type="submit" class="%s">%s</button></p></form>', esc_attr( $class ), esc_html( $label ) );
	}

	// A disclosure, so the question needs no script: the button opens it, "Not yet" reloads the page.
	private static function confirm( string $action, string $label, string $question, string $class ): void {
		?>
		<details class="agerail-age-check-confirm">
			<summary class="<?php echo esc_attr( $class ); ?>"><?php echo esc_html( $label ); ?></summary>
			<div class="agerail-age-check-question">
				<p><?php echo esc_html( $question ); ?></p>
				<?php self::form( $action ); ?>
					<button type="submit" class="button button-primary"><?php echo esc_html( $label ); ?></button>
					<a class="button-link" href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'Not yet', 'agerail-age-check' ); ?></a>
				</form>
			</div>
		</details>
		<?php
	}

	private static function form( string $action ): void {
		printf(
			'<form method="post" action="%s"><input type="hidden" name="action" value="%s"><input type="hidden" name="_wpnonce" value="%s">',
			esc_url( admin_url( 'admin-post.php' ) ),
			esc_attr( $action ),
			esc_attr( wp_create_nonce( $action ) )
		);
	}

	private static function heading( int $number, string $title, bool $done ): void {
		printf(
			'<h2><span class="agerail-age-check-number%s" aria-hidden="true">%s</span>%d. %s%s</h2>',
			$done ? ' is-done' : '',
			$done ? '&#10003;' : (int) $number,
			(int) $number,
			esc_html( $title ),
			$done ? ' <span class="screen-reader-text">' . esc_html__( 'Done', 'agerail-age-check' ) . '</span>' : ''
		);
	}
}
