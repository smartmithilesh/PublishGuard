<?php
/**
 * Site facts adapters put into a ValidationContext.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Context;

use PublishGuard\Domain\Identifier;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only lookups of post type features, taxonomies, the default category
 * and author validity. Each is a cheap core API call (cached by WordPress);
 * nothing here queries posts or applies content filters.
 */
final class SiteFacts {

	/**
	 * Features the post type supports (post_type_supports()).
	 *
	 * @param string $post_type Post type key.
	 * @return string[]
	 */
	public function supports( string $post_type ): array {
		return self::keys( array_keys( get_all_post_type_supports( $post_type ) ) );
	}

	/**
	 * Taxonomies registered for the post type.
	 *
	 * @param string $post_type Post type key.
	 * @return string[]
	 */
	public function taxonomies( string $post_type ): array {
		return self::keys( get_object_taxonomies( $post_type, 'names' ) );
	}

	/**
	 * Category WordPress assigns when a post of this type is saved without one,
	 * or 0. Core does this only for the `post` type (wp_set_post_categories()).
	 *
	 * @param string $post_type Post type key.
	 */
	public function default_category_id( string $post_type ): int {
		if ( 'post' !== $post_type || ! is_object_in_taxonomy( $post_type, 'category' ) ) {
			return 0;
		}

		$term_id = (int) get_option( 'default_category', 0 );
		if ( $term_id <= 0 ) {
			return 0;
		}

		$term = get_term( $term_id, 'category' );

		return $term instanceof \WP_Term ? $term_id : 0;
	}

	/**
	 * Whether a user can be a post's author here: the account exists and, on
	 * multisite, is a member of the current site. Capabilities are not checked.
	 *
	 * @param int $user_id User ID.
	 */
	public function is_valid_user( int $user_id ): bool {
		if ( $user_id <= 0 || ! get_userdata( $user_id ) instanceof \WP_User ) {
			return false;
		}

		return ! is_multisite() || is_user_member_of_blog( $user_id );
	}

	/**
	 * Keep only strings that are valid WordPress keys, as a list.
	 *
	 * @param array<int|string, mixed> $values Values.
	 * @return string[]
	 */
	private static function keys( array $values ): array {
		return array_values( array_filter( $values, array( Identifier::class, 'is_wp_key' ) ) );
	}
}
