<?php
/**
 * Public API for cooperative programmatic callers.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Publishing;

use PublishGuard\Domain\Source;
use PublishGuard\Domain\ValidationDecision;
use PublishGuard\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Check a post before saving it, without saving anything.
 *
 *     $decision = \PublishGuard\Publishing\Api::check( array(
 *         'ID'          => 123,                 // Omit for a new post.
 *         'post_status' => 'publish',           // Default 'publish'.
 *         'post_title'  => 'Title',
 *         'tax_input'   => array( 'post_tag' => array( 'news' ) ),
 *     ) );
 *     if ( ! $decision->allow ) { ... $decision->blockers ... }
 *
 * Arguments are the unslashed arguments you would pass to wp_insert_post() or
 * wp_update_post(); for an update, missing fields are taken from the saved
 * post, as wp_update_post() does. The result is what PublishGuard would decide
 * for that save now (settings, rules and site facts can change before you
 * actually save). The save itself is still checked when it happens.
 */
final class Api {

	/**
	 * Validate a proposed save.
	 *
	 * @param array<string, mixed> $postarr Unslashed wp_insert_post()-style arguments.
	 * @throws \InvalidArgumentException When ID names no post.
	 */
	public static function check( array $postarr ): ValidationDecision {
		$post_id = (int) ( $postarr['ID'] ?? 0 );
		$stored  = $post_id > 0 ? get_post( $post_id, ARRAY_A ) : null;
		if ( $post_id > 0 && ! is_array( $stored ) ) {
			throw new \InvalidArgumentException( 'No post with this ID.' );
		}

		$fields = array(
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'post_title'   => '',
			'post_content' => '',
			'post_excerpt' => '',
			'post_author'  => get_current_user_id(),
		);
		if ( is_array( $stored ) ) {
			// Saved categories/tags are resolved by the factory, not re-submitted.
			unset( $stored['post_category'], $stored['tags_input'] );
			$fields = array_merge( $fields, $stored, array( 'post_status' => 'publish' ) );
		}

		$postarr = array_merge( $fields, $postarr );
		$data    = array_intersect_key( $postarr, $fields );

		$factory = new ContextFactory();
		$context = $factory->from_insert_data( wp_slash( $data ), wp_slash( $postarr ), Source::CORE );

		return Engine::validate( $context );
	}
}
