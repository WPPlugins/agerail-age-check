<?php
/**
 * Plugin Name:          AgeRail Age Check - Age Verification & Age Gate
 * Description:          Age verification & age gate for WordPress and WooCommerce. 1,000 free checks/month, no subscription. Check 18+/21+ at site entry or checkout.
 * Version:              1.0.2
 * Requires at least:    6.7
 * Requires PHP:         7.4
 * Author:               AgeRail
 * Author URI:           https://agerail.com
 * License:              GPLv2 or later
 * Text Domain:          agerail-age-check
 * Domain Path:          /languages
 * WC requires at least: 9.9
 * WC tested up to:      11.4
 *
 * @package AgeRail_Age_Check
 */

defined( 'ABSPATH' ) || exit;

// This file keeps to syntax older PHP can parse, so below the floors the plugin stays
// inert instead of breaking the site; WordPress names the unmet requirement itself.
if ( version_compare( PHP_VERSION, '7.4', '<' ) || version_compare( get_bloginfo( 'version' ), '6.7', '<' ) ) {
	return;
}

define( 'AGERAIL_AGE_CHECK_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-agerail-age-check-languages.php';
require_once __DIR__ . '/includes/class-agerail-age-check-settings.php';
require_once __DIR__ . '/includes/class-agerail-age-check-api.php';
require_once __DIR__ . '/includes/class-agerail-age-check-connect.php';
require_once __DIR__ . '/includes/class-agerail-age-check-admin.php';
require_once __DIR__ . '/includes/class-agerail-age-check-state.php';
require_once __DIR__ . '/includes/class-agerail-age-check-check.php';
require_once __DIR__ . '/includes/class-agerail-age-check-marks.php';
require_once __DIR__ . '/includes/class-agerail-age-check-checkout.php';
require_once __DIR__ . '/includes/class-agerail-age-check-express.php';
require_once __DIR__ . '/includes/class-agerail-age-check-crawlers.php';
require_once __DIR__ . '/includes/class-agerail-age-check-entry.php';

register_activation_hook( __FILE__, array( 'AgeRail_Age_Check_State', 'install' ) );

AgeRail_Age_Check_Languages::register();
AgeRail_Age_Check_Connect::register();
AgeRail_Age_Check_Admin::register();
AgeRail_Age_Check_State::register();
AgeRail_Age_Check_Check::register();
AgeRail_Age_Check_Marks::register();
AgeRail_Age_Check_Checkout::register();
AgeRail_Age_Check_Express::register();
AgeRail_Age_Check_Entry::register();

add_action( 'before_woocommerce_init', 'agerail_age_check_declare_woocommerce_compatibility' );

function agerail_age_check_declare_woocommerce_compatibility() {
	// WooCommerce is optional, and a site may run a release older than this API (7.1).
	if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		return;
	}
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
}
