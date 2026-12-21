<?php
/**
 * @package AgeRail_Age_Check
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/includes/class-agerail-age-check-settings.php';
require_once __DIR__ . '/includes/class-agerail-age-check-api.php';
require_once __DIR__ . '/includes/class-agerail-age-check-connect.php';
require_once __DIR__ . '/includes/class-agerail-age-check-state.php';
require_once __DIR__ . '/includes/class-agerail-age-check-marks.php';

// Everything the plugin made goes, except each order's age-check record: that is the shop's
// own sales history.
if ( AgeRail_Age_Check_Settings::connected() ) {
	AgeRail_Age_Check_Connect::end();
}
foreach ( get_users(
	array(
		'capability' => 'manage_options',
		'fields'     => 'ID',
	)
) as $agerail_age_check_user ) {
	delete_transient( AgeRail_Age_Check_Connect::PENDING . $agerail_age_check_user );
}
AgeRail_Age_Check_Api::clear();
delete_option( AgeRail_Age_Check_Settings::OPTION );
delete_option( AgeRail_Age_Check_Settings::KEYS );
delete_option( AgeRail_Age_Check_Api::LOG );
AgeRail_Age_Check_State::uninstall();
delete_post_meta_by_key( AgeRail_Age_Check_Marks::PRODUCT );
delete_post_meta_by_key( AgeRail_Age_Check_Marks::PRODUCT_AGE );
delete_metadata( 'term', 0, AgeRail_Age_Check_Marks::CATEGORY, '', true );
delete_metadata( 'term', 0, AgeRail_Age_Check_Marks::CATEGORY_AGE, '', true );
