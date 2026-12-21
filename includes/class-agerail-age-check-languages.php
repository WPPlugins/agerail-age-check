<?php

defined( 'ABSPATH' ) || exit;

/**
 * German, Spanish and French ship in `languages/`. WordPress asks for a file named after the
 * site's exact language, so every variant of the three, such as de_AT, de_DE_formal, es_MX or
 * fr_CA, is sent to the one file shipped for its language. A language pack from the plugin
 * directory sits in WordPress's own folder and wins over these files.
 */
final class AgeRail_Age_Check_Languages {

	const SHIPPED = array(
		'de' => 'de_DE',
		'es' => 'es_ES',
		'fr' => 'fr_FR',
	);

	// Plugin Check warns on load_plugin_textdomain(), so the folder goes to WordPress's registry
	// of translation folders, which is what that function does. A folder named only through a
	// filter is lost for the rest of a request that switches to a language not shipped here and
	// reads the plugin headers before it switches back.
	public static function register(): void {
		$GLOBALS['wp_textdomain_registry']->set_custom_path( 'agerail-age-check', self::path() );
		add_filter( 'load_translation_file', array( __CLASS__, 'file' ), 10, 3 );
	}

	public static function file( string $file, string $domain, string $locale ): string {
		$shipped = self::shipped( $locale );
		return 'agerail-age-check' === $domain && '' !== $shipped && 0 === strpos( $file, self::path() ) ? str_replace( "-$locale.", "-$shipped.", $file ) : $file;
	}

	private static function shipped( string $locale ): string {
		return self::SHIPPED[ explode( '_', $locale )[0] ] ?? '';
	}

	// The folder as WordPress names it from the header's Domain Path on the Plugins screen.
	private static function path(): string {
		return WP_PLUGIN_DIR . '/' . dirname( plugin_basename( AGERAIL_AGE_CHECK_FILE ) ) . '/languages/';
	}
}
