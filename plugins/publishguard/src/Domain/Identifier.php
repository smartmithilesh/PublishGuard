<?php
/**
 * Validation of the machine identifiers used across the engine.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Identifier formats. Stored in settings and audit data, so they never change.
 */
final class Identifier {

	/**
	 * Rule IDs and parameter names: lowercase, starts with a letter, at most 64.
	 * Third-party rules should prefix their IDs (acme_seo_title).
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	public static function is_key( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_]{0,63}$/', $value );
	}

	/**
	 * Dotted codes such as message codes (featured_image.missing) and context
	 * extra keys (acme.seo_title): two or more keys joined by dots, at most 128.
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	public static function is_dotted( mixed $value ): bool {
		return is_string( $value )
			&& strlen( $value ) <= 128
			&& 1 === preg_match( '/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $value );
	}

	/**
	 * WordPress post type, post status and taxonomy keys: a-z, 0-9, _ and -,
	 * at most 32 characters (post types are limited to 20 by WordPress).
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	public static function is_wp_key( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z0-9_-]{1,32}$/', $value );
	}
}
