<?php

defined( 'ABSPATH' ) || exit;

/**
 * Search crawlers that may read a site-entry site. Only a request that claims to be one of the
 * listed crawlers is looked up, and it passes only when the name of its address ends in one of
 * their host names and that name leads back to the same address, so the user agent alone never
 * passes. Both lookups go through the server's own resolver; the plugin opens no connection to
 * a search operator. Behind a proxy that hides the crawler's address the lookup fails and the
 * crawler gets the gate.
 */
final class AgeRail_Age_Check_Crawlers {

	const AGENTS = array( 'googlebot', 'bingbot' );

	// The only host names in the plugin besides AgeRail's own. A name must end in one, dot
	// included, so a name that merely contains it does not pass. Each is a search crawler's own
	// host: an operator's other crawlers and the fetchers a person starts get the gate.
	const HOSTS = array( '.googlebot.com', '.search.msn.com' );

	/**
	 * The name of an address, and the addresses of a name. The integration suite answers both
	 * itself, so no test asks a name server.
	 *
	 * @var callable[]
	 */
	public static $lookups = array( 'gethostbyaddr', 'gethostbynamel' );

	// The answer for an address is kept a day, so a crawler costs two lookups a day at most.
	public static function confirmed(): bool {
		$agent = strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ) );
		if ( ! AgeRail_Age_Check_Settings::get()['crawlers'] || ! self::claimed( $agent ) ) {
			return false;
		}
		$address = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
		$known   = AgeRail_Age_Check_State::crawler( $address );
		if ( null === $known ) {
			$known = self::look_up( $address );
			AgeRail_Age_Check_State::remember_crawler( $address, $known );
		}
		return $known;
	}

	private static function claimed( string $agent ): bool {
		foreach ( self::AGENTS as $crawler ) {
			if ( false !== strpos( $agent, $crawler ) ) {
				return true;
			}
		}
		return false;
	}

	// The forward lookup answers IPv4 addresses only, so a crawler on IPv6 gets the gate.
	private static function look_up( string $address ): bool {
		list( $reverse, $forward ) = self::$lookups;
		$name = strtolower( rtrim( (string) $reverse( $address ), '.' ) );
		foreach ( self::HOSTS as $host ) {
			if ( substr( $name, -strlen( $host ) ) === $host ) {
				return in_array( $address, (array) $forward( $name ), true );
			}
		}
		return false;
	}
}
