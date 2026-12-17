<?php
/**
 * POST /publishguard/v1/preview — advisory checklist for the editor.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rest;

use PublishGuard\Domain\Source;
use PublishGuard\Engine;
use PublishGuard\Publishing\Checklist;
use PublishGuard\Publishing\ContextFactory;

defined( 'ABSPATH' ) || exit;

/**
 * Validates the editor's current, unsaved state of a post as if it were being
 * published, and returns a checklist. Nothing is written. The result is
 * advisory: enforcement on save stays authoritative.
 *
 * Requires `edit_post` for the post (cookie requests also need the REST
 * nonce, as for any authenticated REST request). Fields that are not sent
 * fall back to the saved post, exactly as on a REST update.
 */
final class PreviewController {

	public const NAMESPACE = 'publishguard/v1';
	public const ROUTE     = '/preview';

	private const MAX_CONTENT_BYTES = 5000000;

	/**
	 * Hook route registration.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public static function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'preview' ),
				'permission_callback' => array( self::class, 'can_preview' ),
				'args'                => self::args(),
			)
		);
	}

	/**
	 * Argument schema.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function args(): array {
		return array(
			'post_id'        => array(
				'type'     => 'integer',
				'minimum'  => 1,
				'required' => true,
			),
			'status'         => array(
				'type'    => 'string',
				'enum'    => array( 'publish', 'future' ),
				'default' => 'publish',
			),
			'title'          => array(
				'type'      => 'string',
				'maxLength' => 10000,
			),
			'content'        => array(
				'type'      => 'string',
				'maxLength' => self::MAX_CONTENT_BYTES,
			),
			'excerpt'        => array(
				'type'      => 'string',
				'maxLength' => 100000,
			),
			'author'         => array(
				'type'    => 'integer',
				'minimum' => 0,
			),
			'featured_media' => array(
				'type'    => 'integer',
				'minimum' => 0,
			),
			'terms'          => array(
				'type'                 => 'object',
				'maxProperties'        => 50,
				'properties'           => array(),
				'additionalProperties' => array(
					'type'     => 'array',
					'maxItems' => 1000,
					'items'    => array(
						'type'    => 'integer',
						'minimum' => 0,
					),
				),
			),
		);
	}

	/**
	 * The user must be able to edit this post, and its type must be in the REST API.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return true|\WP_Error
	 */
	public static function can_preview( \WP_REST_Request $request ) {
		$post = get_post( (int) $request['post_id'] );
		if ( ! $post instanceof \WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) {
			// Same answer for "missing" and "not yours", so post IDs are not disclosed.
			return new \WP_Error(
				'rest_forbidden',
				__( 'Sorry, you are not allowed to check this post.', 'publishguard' ),
				array( 'status' => rest_authorization_required_code() )
			);
		}

		$type = get_post_type_object( $post->post_type );
		if ( null === $type || empty( $type->show_in_rest ) ) {
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to check this post.', 'publishguard' ), array( 'status' => rest_authorization_required_code() ) );
		}

		return true;
	}

	/**
	 * Build the proposed context and return the checklist. No writes.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public static function preview( \WP_REST_Request $request ) {
		$post = get_post( (int) $request['post_id'] );
		if ( ! $post instanceof \WP_Post ) {
			return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to check this post.', 'publishguard' ), array( 'status' => 403 ) );
		}

		$prepared              = new \stdClass();
		$prepared->ID          = $post->ID;
		$prepared->post_status = (string) $request['status'];
		foreach ( array(
			'title'   => 'post_title',
			'content' => 'post_content',
			'excerpt' => 'post_excerpt',
		) as $param => $field ) {
			if ( null !== $request->get_param( $param ) ) {
				$prepared->{$field} = (string) $request->get_param( $param );
			}
		}
		$type = get_post_type_object( $post->post_type );
		if ( null !== $request->get_param( 'author' ) ) {
			$author = (int) $request->get_param( 'author' );
			// As in core's posts controller: only users who may edit others' posts may set another author.
			if ( get_current_user_id() !== $author && (int) $post->post_author !== $author && ! current_user_can( $type->cap->edit_others_posts ) ) {
				return new \WP_Error( 'rest_cannot_edit_others', __( 'Sorry, you are not allowed to check this post as another user.', 'publishguard' ), array( 'status' => rest_authorization_required_code() ) );
			}
			$prepared->post_author = $author;
		}

		// Shape the inner request like the post type's own REST request.
		$inner = new \WP_REST_Request( 'POST' );
		if ( null !== $request->get_param( 'featured_media' ) ) {
			$media = (int) $request->get_param( 'featured_media' );
			// Image facts (type, size, alt text) only for attachments the user can read;
			// a missing ID is checked normally and reported as missing.
			if ( $media > 0 && get_post( $media ) instanceof \WP_Post && ! current_user_can( 'read_post', $media ) ) {
				return new \WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to use this image.', 'publishguard' ), array( 'status' => rest_authorization_required_code() ) );
			}
			$inner->set_param( 'featured_media', $media );
		}

		$bases = array();
		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $taxonomy ) {
			if ( ! empty( $taxonomy->show_in_rest ) ) {
				$bases[ ! empty( $taxonomy->rest_base ) ? (string) $taxonomy->rest_base : $taxonomy->name ] = true;
			}
		}
		$terms = $request->get_param( 'terms' );
		foreach ( is_array( $terms ) ? $terms : array() as $base => $ids ) {
			if ( ! isset( $bases[ $base ] ) ) {
				return new \WP_Error(
					'rest_invalid_param',
					/* translators: %s: REST base of a taxonomy. */
					sprintf( __( 'Unknown taxonomy for this post: %s.', 'publishguard' ), (string) $base ),
					array( 'status' => 400 )
				);
			}
			$inner->set_param( (string) $base, array_map( 'intval', (array) $ids ) );
		}

		$context  = ( new ContextFactory() )->from_rest( $prepared, $inner, $post->post_type, Source::PREVIEW );
		$decision = Engine::validate( $context );
		$items    = Checklist::items( $decision, array( self::class, 'rule_label' ) );

		return rest_ensure_response(
			array(
				'applicable'     => $decision->applicable,
				'skip_reason'    => $decision->skip_reason,
				'allow'          => $decision->allow,
				'policy_version' => $decision->policy_version,
				'counts'         => Checklist::counts( $items ),
				'items'          => $items,
			)
		);
	}

	/**
	 * Human label of a registered rule.
	 *
	 * @param string $rule_id Rule ID.
	 */
	public static function rule_label( string $rule_id ): string {
		$rule = Engine::registry()->get( $rule_id );

		return null !== $rule ? $rule->label() : $rule_id;
	}
}
