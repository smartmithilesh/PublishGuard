<?php
/**
 * Per-post notices about blocked or warned publish attempts.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Publishing;

use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationContext;
use PublishGuard\Domain\ValidationDecision;

defined( 'ABSPATH' ) || exit;

/**
 * Stores the outcome of the last checked publish attempt in post meta
 * `_publishguard_notice` (hidden, one row per post) and shows it on the
 * classic edit screen to users who can edit the post.
 *
 * - Blocked attempts stay until the post is published or a later attempt is
 *   checked, so a blocked scheduled post is visible to every editor.
 * - Warnings are shown once: to the user who saved, or to the first editor
 *   for background saves (cron, programmatic), then removed.
 *
 * Stored: outcome, source, time, acting user ID, the status kept, and rule IDs,
 * codes and messages. No post content.
 */
final class Notices {

	public const META_KEY = '_publishguard_notice';

	private const MAX_ITEMS = 20;

	/**
	 * Record a decision for a post.
	 *
	 * @param int                $post_id  Post ID.
	 * @param ValidationDecision $decision Decision.
	 * @param ValidationContext  $context  Context.
	 * @param string             $kept     Status the post was kept in when blocked ('' when allowed).
	 */
	public static function record( int $post_id, ValidationDecision $decision, ValidationContext $context, string $kept = '' ): void {
		if ( $post_id <= 0 ) {
			return;
		}

		if ( $decision->allow && array() === $decision->warnings ) {
			self::clear( $post_id );
			return;
		}

		$items = array();
		foreach ( array_merge( $decision->blockers, $decision->warnings ) as $index => $result ) {
			if ( count( $items ) >= self::MAX_ITEMS ) {
				break;
			}
			$items[] = array(
				'rule'     => $result->rule_id,
				'code'     => $result->message_code,
				'message'  => self::message( $result ),
				'severity' => $index < count( $decision->blockers ) ? 'blocker' : 'warning',
			);
		}

		update_post_meta(
			$post_id,
			self::META_KEY,
			array(
				'blocked' => ! $decision->allow,
				'kept'    => $kept,
				'source'  => $context->source->value,
				'user'    => $context->actor_id,
				'time'    => time(),
				'items'   => $items,
			)
		);
	}

	/**
	 * Remove a post's notice.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function clear( int $post_id ): void {
		if ( $post_id > 0 && metadata_exists( 'post', $post_id, self::META_KEY ) ) {
			delete_post_meta( $post_id, self::META_KEY );
		}
	}

	/**
	 * Clear a blocked notice once the post is published by any path.
	 *
	 * @param string   $new_status New status.
	 * @param string   $old_status Old status.
	 * @param \WP_Post $post       Post.
	 */
	public static function on_transition( $new_status, $old_status, $post ): void {
		if ( 'publish' !== $new_status || 'publish' === $old_status || ! $post instanceof \WP_Post ) {
			return;
		}

		$notice = get_post_meta( $post->ID, self::META_KEY, true );
		if ( is_array( $notice ) && ! empty( $notice['blocked'] ) ) {
			self::clear( $post->ID );
		}
	}

	/**
	 * Show the notice on the classic edit screen (admin_notices).
	 */
	public static function render(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen || 'post' !== $screen->base ) {
			return;
		}

		$post = get_post();
		if ( ! $post instanceof \WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		$notice = get_post_meta( $post->ID, self::META_KEY, true );
		if ( ! is_array( $notice ) || ! isset( $notice['items'] ) || ! is_array( $notice['items'] ) ) {
			return;
		}

		$blocked = ! empty( $notice['blocked'] );
		$owner   = (int) ( $notice['user'] ?? 0 );
		if ( ! $blocked && 0 !== $owner && get_current_user_id() !== $owner ) {
			return; // Another user's warning.
		}

		if ( $blocked ) {
			$kept    = (string) ( $notice['kept'] ?? '' );
			$heading = 'cron' === ( $notice['source'] ?? '' )
				/* translators: %s: post status label, such as Draft. */
				? sprintf( __( 'Scheduled publication was stopped by PublishGuard. The post was kept as %s. Fix the problems below, then schedule or publish it again.', 'publishguard' ), self::status_label( $kept ) )
				/* translators: %s: post status label, such as Draft. */
				: sprintf( __( 'Not published: PublishGuard found problems. The post was saved as %s.', 'publishguard' ), self::status_label( $kept ) );
		} else {
			$heading = __( 'Published with PublishGuard warnings:', 'publishguard' );
		}

		echo '<div class="notice ' . ( $blocked ? 'notice-error' : 'notice-warning' ) . '"><p><strong>' . esc_html( $heading ) . '</strong></p><ul>';
		foreach ( $notice['items'] as $item ) {
			if ( is_array( $item ) && isset( $item['message'] ) ) {
				echo '<li>' . esc_html( (string) $item['message'] ) . '</li>';
			}
		}
		echo '</ul></div>';

		if ( ! $blocked ) {
			self::clear( $post->ID );
		}
	}

	/**
	 * Human message for a result, with a fallback for empty messages.
	 *
	 * @param RuleResult $result Result.
	 */
	public static function message( RuleResult $result ): string {
		$message = '' !== $result->message
			? $result->message
			/* translators: %s: rule message code. */
			: sprintf( __( 'Check %s.', 'publishguard' ), $result->message_code );

		return function_exists( 'mb_substr' ) ? mb_substr( $message, 0, 300 ) : substr( $message, 0, 300 );
	}

	/**
	 * Translated label of a status.
	 *
	 * @param string $status Status.
	 */
	private static function status_label( string $status ): string {
		$object = '' !== $status ? get_post_status_object( $status ) : null;

		return is_object( $object ) && isset( $object->label ) ? (string) $object->label : __( 'Draft', 'publishguard' );
	}
}
