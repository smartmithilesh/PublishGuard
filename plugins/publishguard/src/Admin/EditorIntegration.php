<?php
/**
 * Editor checklist: block editor script and classic editor meta box.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Admin;

use PublishGuard\Domain\Source;
use PublishGuard\Engine;
use PublishGuard\Publishing\Checklist;
use PublishGuard\Publishing\ContextFactory;
use PublishGuard\Rest\PreviewController;
use PublishGuard\Settings\SettingsRepository;

use const PublishGuard\PLUGIN_FILE;

defined( 'ABSPATH' ) || exit;

/**
 * Loads the checklist only on post edit screens of enabled post types. The
 * block editor gets one script (no stylesheet); the classic editor gets a
 * server-rendered meta box without any script.
 */
final class EditorIntegration {

	public const HANDLE  = 'publishguard-editor';
	public const META_ID = 'publishguard-checks';

	/**
	 * Hook into the editors.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue' ) );
		add_action( 'add_meta_boxes', array( self::class, 'add_meta_box' ), 10, 2 );
	}

	/**
	 * Whether the checklist applies to a post type: enabled and the mode is not off.
	 *
	 * @param string $post_type Post type.
	 */
	public static function applies_to( string $post_type ): bool {
		$settings = ( new SettingsRepository() )->get();

		return 'off' !== $settings['global_mode'] && in_array( $post_type, $settings['enabled_post_types'], true );
	}

	/**
	 * Block editor: enqueue the checklist script on post edit screens only.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen instanceof \WP_Screen || 'post' !== $screen->base || ! self::applies_to( (string) $screen->post_type ) ) {
			return;
		}

		$dir   = plugin_dir_path( PLUGIN_FILE ) . 'assets/build/';
		$asset = is_readable( $dir . 'editor.asset.php' ) ? include $dir . 'editor.asset.php' : null;
		if ( ! is_array( $asset ) || ! isset( $asset['dependencies'], $asset['version'] ) ) {
			return; // Build missing: the editor still works and enforcement still applies.
		}

		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'assets/build/editor.js', PLUGIN_FILE ),
			(array) $asset['dependencies'],
			(string) $asset['version'],
			true
		);
		wp_set_script_translations( self::HANDLE, 'publishguard', plugin_dir_path( PLUGIN_FILE ) . 'languages' );
		wp_add_inline_script(
			self::HANDLE,
			'window.publishguardEditor = ' . wp_json_encode(
				array(
					'path' => '/' . PreviewController::NAMESPACE . PreviewController::ROUTE,
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Classic editor: add the checklist meta box. Hidden in the block editor.
	 *
	 * @param string         $post_type Post type.
	 * @param \WP_Post|mixed $post      Post.
	 * @return void
	 */
	public static function add_meta_box( $post_type, $post = null ): void {
		unset( $post );
		if ( ! is_string( $post_type ) || ! self::applies_to( $post_type ) ) {
			return;
		}

		add_meta_box(
			self::META_ID,
			__( 'PublishGuard checks', 'publishguard' ),
			array( self::class, 'render_meta_box' ),
			$post_type,
			'side',
			'high',
			array( '__back_compat_meta_box' => true )
		);
	}

	/**
	 * Render the checklist for the last saved version of the post.
	 *
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public static function render_meta_box( $post ): void {
		if ( ! $post instanceof \WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}

		if ( 'publish' === $post->post_status ) {
			echo '<p>' . esc_html__( 'This post is already published. Checks run when a post is published or scheduled for the first time.', 'publishguard' ) . '</p>';
			return;
		}

		$context  = ( new ContextFactory() )->from_stored( $post, 'publish', Source::PREVIEW );
		$decision = Engine::validate( $context );
		$items    = Checklist::items( $decision, array( PreviewController::class, 'rule_label' ) );

		if ( ! $decision->applicable || array() === $items ) {
			echo '<p>' . esc_html__( 'No PublishGuard rules are enabled for this post type.', 'publishguard' ) . '</p>';
			return;
		}

		$counts = Checklist::counts( $items );
		echo '<p>';
		if ( $counts['block'] > 0 ) {
			echo esc_html(
				sprintf(
					/* translators: %d: number of problems. */
					_n( '%d problem will stop publishing.', '%d problems will stop publishing.', $counts['block'], 'publishguard' ),
					$counts['block']
				)
			);
		} else {
			esc_html_e( 'Nothing will stop publishing.', 'publishguard' );
		}
		echo '</p><ul class="publishguard-checklist">';
		foreach ( $items as $item ) {
			echo '<li><strong>' . esc_html( self::status_text( $item['status'] ) ) . '</strong> ' . esc_html( $item['label'] );
			if ( '' !== $item['message'] && 'pass' !== $item['status'] ) {
				echo ': ' . esc_html( $item['message'] );
			}
			echo '</li>';
		}
		echo '</ul><p class="description">' . esc_html__( 'Based on the last saved version. Save a draft to check your latest changes. The check on Publish is final.', 'publishguard' ) . '</p>';
	}

	/**
	 * Words for a checklist status, so state is never conveyed by colour alone.
	 *
	 * @param string $status Status.
	 */
	public static function status_text( string $status ): string {
		return match ( $status ) {
			'block' => __( 'Blocks publishing —', 'publishguard' ),
			'warn'  => __( 'Warning —', 'publishguard' ),
			'pass'  => __( 'Passed —', 'publishguard' ),
			default => __( 'Not applicable —', 'publishguard' ),
		};
	}
}
