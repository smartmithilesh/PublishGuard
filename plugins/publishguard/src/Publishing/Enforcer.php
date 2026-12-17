<?php
/**
 * Enforces publishing policy on WordPress save paths.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Publishing;

use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\Source;
use PublishGuard\Domain\ValidationContext;
use PublishGuard\Domain\ValidationDecision;
use PublishGuard\Engine;
use PublishGuard\Settings\SettingsRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Save-path adapters (hook/order matrix in docs/ENFORCEMENT.md):
 *
 * - REST (block editor, REST clients): `rest_pre_insert_{type}` runs before
 *   anything is written. A blocking decision returns WP_Error 422
 *   `publishguard_blocked`; nothing is saved and no publish hook fires.
 * - Core (classic editor, Quick/Bulk Edit, wp_insert_post()/wp_update_post(),
 *   XML-RPC, WP-CLI): `wp_insert_post_data` runs before the row is written.
 *   It cannot return an error, so a blocked publish is saved with a
 *   non-public status (the previous draft/pending/private status, otherwise
 *   draft) and a notice is stored for the post. Content is kept.
 * - Scheduled (`publish_future_post` cron): checked at priority 5, before
 *   core's check_and_publish_future_post() at 10. A blocked post is moved to
 *   draft and core's handler is skipped for that event; nothing is published.
 *
 * Not covered: direct wp_publish_post() calls outside cron and direct SQL.
 * Each save is validated once (REST approval is handed to the core filter).
 */
final class Enforcer {

	public const ERROR_CODE = 'publishguard_blocked';

	private const CHECKED_STATUSES = array( 'publish', 'future' );

	/**
	 * Registered instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Context factory (one per request: shares the correlation ID).
	 *
	 * @var ContextFactory
	 */
	private ContextFactory $factory;

	/**
	 * REST approvals waiting for their wp_insert_post_data call: "type:ID" or "type:new".
	 *
	 * @var array<string, int>
	 */
	private array $rest_approved = array();

	/**
	 * Decisions for REST saves in this request, keyed by post ID (0 = new), for the response.
	 *
	 * @var array<int, ValidationDecision>
	 */
	private array $rest_decisions = array();

	/**
	 * Core-path outcomes waiting for the post ID (wp_insert_post action).
	 *
	 * @var array<int, array{type: string, id: int, decision: ValidationDecision, context: ValidationContext, kept: string}>
	 */
	private array $pending = array();

	/**
	 * Constructor.
	 *
	 * @param ContextFactory|null $factory Context factory.
	 */
	public function __construct( ?ContextFactory $factory = null ) {
		$this->factory = $factory ?? new ContextFactory();
	}

	/**
	 * Register the hooks once.
	 */
	public static function register(): void {
		if ( null !== self::$instance ) {
			return;
		}

		$enforcer       = new self();
		self::$instance = $enforcer;

		add_action( 'rest_api_init', array( $enforcer, 'register_rest_filters' ) );
		add_filter( 'wp_insert_post_data', array( $enforcer, 'filter_insert_data' ), 99, 4 );
		add_action( 'wp_insert_post', array( $enforcer, 'after_insert' ), 10, 3 );
		add_action( 'publish_future_post', array( $enforcer, 'before_scheduled_publish' ), 5, 1 );
		add_action( 'transition_post_status', array( Notices::class, 'on_transition' ), 10, 3 );

		if ( did_action( 'rest_api_init' ) ) {
			$enforcer->register_rest_filters();
		}
	}

	/**
	 * Remove the hooks (tests and the smoke runner).
	 */
	public static function unregister(): void {
		$enforcer = self::$instance;
		if ( null === $enforcer ) {
			return;
		}

		remove_action( 'rest_api_init', array( $enforcer, 'register_rest_filters' ) );
		remove_filter( 'wp_insert_post_data', array( $enforcer, 'filter_insert_data' ), 99 );
		remove_action( 'wp_insert_post', array( $enforcer, 'after_insert' ), 10 );
		remove_action( 'publish_future_post', array( $enforcer, 'before_scheduled_publish' ), 5 );
		remove_action( 'transition_post_status', array( Notices::class, 'on_transition' ), 10 );
		foreach ( get_post_types() as $post_type ) {
			remove_filter( "rest_pre_insert_{$post_type}", array( $enforcer, 'rest_pre_insert' ), 99 );
			remove_action( "rest_after_insert_{$post_type}", array( $enforcer, 'rest_after_insert' ), 10 );
			remove_filter( "rest_prepare_{$post_type}", array( $enforcer, 'rest_prepare' ), 10 );
		}

		self::$instance = null;
	}

	/**
	 * Whether the hooks are registered.
	 */
	public static function is_registered(): bool {
		return null !== self::$instance;
	}

	/**
	 * Attach REST filters for every post type exposed in REST.
	 */
	public function register_rest_filters(): void {
		foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $post_type ) {
			if ( ! has_filter( "rest_pre_insert_{$post_type}", array( $this, 'rest_pre_insert' ) ) ) {
				add_filter( "rest_pre_insert_{$post_type}", array( $this, 'rest_pre_insert' ), 99, 2 );
				add_action( "rest_after_insert_{$post_type}", array( $this, 'rest_after_insert' ), 10, 3 );
				add_filter( "rest_prepare_{$post_type}", array( $this, 'rest_prepare' ), 10, 3 );
			}
		}
	}

	/**
	 * REST: validate the prepared post before it is inserted.
	 *
	 * @param \stdClass|\WP_Error $prepared Prepared post.
	 * @param \WP_REST_Request    $request  Request.
	 * @return \stdClass|\WP_Error
	 */
	public function rest_pre_insert( $prepared, $request ) {
		if ( ! $prepared instanceof \stdClass || ! $request instanceof \WP_REST_Request ) {
			return $prepared;
		}

		// Autosaves never publish. The autosave controller reuses this filter but
		// does not check its result for errors, so returning one would corrupt the autosave.
		if ( 1 === preg_match( '#/autosaves(?:/\d+)?$#', $request->get_route() ) ) {
			return $prepared;
		}

		$post_type = substr( current_filter(), strlen( 'rest_pre_insert_' ) );
		$status    = isset( $prepared->post_status ) && is_string( $prepared->post_status ) ? $prepared->post_status : '';
		$post_id   = isset( $prepared->ID ) ? (int) $prepared->ID : 0;
		if ( '' === $status && $post_id > 0 ) {
			$status = (string) get_post_status( $post_id );
		}

		if ( ! $this->may_check( $post_type, $status ) ) {
			return $prepared;
		}

		$context  = $this->factory->from_rest( $prepared, $request, $post_type );
		$decision = $this->decide( $context );

		$this->rest_approved[ $post_type . ':' . ( $post_id > 0 ? $post_id : 'new' ) ] = 1;

		if ( null === $decision ) {
			return $prepared;
		}

		if ( ! $decision->allow ) {
			unset( $this->rest_approved[ $post_type . ':' . ( $post_id > 0 ? $post_id : 'new' ) ] );

			return new \WP_Error(
				self::ERROR_CODE,
				self::summary( $decision ),
				array(
					'status'       => 422,
					'publishguard' => self::payload( $decision ),
				)
			);
		}

		$this->rest_decisions[ $post_id ] = $decision;

		return $prepared;
	}

	/**
	 * REST: drop approvals that were not used and link a new post's decision to its ID.
	 *
	 * @param \WP_Post         $post     Post.
	 * @param \WP_REST_Request $request  Request.
	 * @param bool             $creating Whether the post was created.
	 */
	public function rest_after_insert( $post, $request, $creating ): void {
		unset( $request );
		if ( ! $post instanceof \WP_Post ) {
			return;
		}

		unset( $this->rest_approved[ $post->post_type . ':' . ( $creating ? 'new' : $post->ID ) ] );

		if ( $creating && isset( $this->rest_decisions[0] ) ) {
			$this->rest_decisions[ $post->ID ] = $this->rest_decisions[0];
			unset( $this->rest_decisions[0] );
		}

		if ( isset( $this->rest_decisions[ $post->ID ] ) && 'publish' === $post->post_status ) {
			Notices::clear( $post->ID );
		}
	}

	/**
	 * REST: add warnings to the response of the saving request.
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_Post          $post     Post.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_REST_Response
	 */
	public function rest_prepare( $response, $post, $request ) {
		unset( $request );
		if ( $response instanceof \WP_REST_Response && $post instanceof \WP_Post && isset( $this->rest_decisions[ $post->ID ] ) ) {
			$data                 = $response->get_data();
			$data['publishguard'] = self::payload( $this->rest_decisions[ $post->ID ] );
			$response->set_data( $data );
		}

		return $response;
	}

	/**
	 * Core: validate before the row is written; keep a blocked post non-public.
	 *
	 * Never returns WP_Error (core does not support it here).
	 *
	 * @param array<string, mixed> $data                Slashed post data.
	 * @param array<string, mixed> $postarr             Sanitized arguments.
	 * @param array<string, mixed> $unsanitized_postarr Original arguments.
	 * @param bool                 $update              Whether this is an update.
	 * @return array<string, mixed>
	 */
	public function filter_insert_data( $data, $postarr, $unsanitized_postarr = array(), $update = false ) {
		unset( $unsanitized_postarr );
		if ( ! is_array( $data ) || ! is_array( $postarr ) ) {
			return $data;
		}

		$post_type = (string) ( $data['post_type'] ?? '' );
		$post_id   = (int) ( $postarr['ID'] ?? 0 );
		$key       = $post_type . ':' . ( $update && $post_id > 0 ? $post_id : 'new' );

		if ( isset( $this->rest_approved[ $key ] ) ) {
			unset( $this->rest_approved[ $key ] ); // Already validated with the full REST request.
			return $data;
		}

		if ( ! $this->may_check( $post_type, (string) ( $data['post_status'] ?? '' ) ) ) {
			return $data;
		}

		$source   = did_action( 'load-post.php' ) || did_action( 'load-post-new.php' ) ? Source::CLASSIC : Source::CORE;
		$context  = $this->factory->from_insert_data( $data, $postarr, $source );
		$decision = $this->decide( $context );
		if ( null === $decision ) {
			return $data;
		}

		$kept = '';
		if ( ! $decision->allow ) {
			$kept = in_array( $context->previous_status, array( 'draft', 'pending', 'private' ), true ) ? $context->previous_status : 'draft';

			$data['post_status'] = $kept;
			if ( 'private' !== $kept ) {
				// Restore what core does for drafts: floating date, no slug yet.
				if ( empty( $postarr['post_date_gmt'] ) || '0000-00-00 00:00:00' === $postarr['post_date_gmt'] ) {
					$data['post_date_gmt'] = '0000-00-00 00:00:00';
				}
				if ( empty( $postarr['post_name'] ) ) {
					$data['post_name'] = '';
				}
			}
		}

		$this->pending[] = array(
			'type'     => $post_type,
			'id'       => $update ? $post_id : 0,
			'decision' => $decision,
			'context'  => $context,
			'kept'     => $kept,
		);

		return $data;
	}

	/**
	 * Core: store the outcome once the post ID is known (wp_insert_post action).
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 * @param bool     $update  Whether this was an update.
	 */
	public function after_insert( $post_id, $post, $update ): void {
		if ( array() === $this->pending || ! $post instanceof \WP_Post ) {
			return;
		}

		// Most recent matching entry; nested saves (from save_post callbacks) stack on top.
		for ( $index = count( $this->pending ) - 1; $index >= 0; $index-- ) {
			$entry = $this->pending[ $index ];
			if ( $entry['type'] === $post->post_type && ( $update ? (int) $post_id === $entry['id'] : 0 === $entry['id'] ) ) {
				array_splice( $this->pending, $index, 1 );
				Notices::record( (int) $post_id, $entry['decision'], $entry['context'], $entry['kept'] );
				return;
			}
		}
	}

	/**
	 * Scheduled: validate a due post before core publishes it.
	 *
	 * @param int|string $post_id Post ID from the cron event.
	 */
	public function before_scheduled_publish( $post_id ): void {
		$post = get_post( (int) $post_id );
		if ( ! $post instanceof \WP_Post || 'future' !== $post->post_status ) {
			return;
		}

		if ( strtotime( $post->post_date_gmt . ' GMT' ) > time() ) {
			return; // Core reschedules early events itself.
		}

		if ( ! $this->may_check( $post->post_type, 'publish' ) ) {
			return;
		}

		$context  = $this->factory->from_stored( $post, 'publish', Source::CRON );
		$decision = $this->decide( $context );
		if ( null === $decision ) {
			return;
		}

		if ( $decision->allow ) {
			Notices::record( $post->ID, $decision, $context );
			return;
		}

		// Skip core's publisher for this event first, so nothing can publish
		// even if the status change below fails; restore it afterwards.
		$core = has_action( 'publish_future_post', 'check_and_publish_future_post' );
		if ( false !== $core ) {
			remove_action( 'publish_future_post', 'check_and_publish_future_post', $core );
			$restore = static function () use ( &$restore, $core ): void {
				add_action( 'publish_future_post', 'check_and_publish_future_post', $core, 1 );
				remove_action( 'publish_future_post', $restore, PHP_INT_MAX );
			};
			add_action( 'publish_future_post', $restore, PHP_INT_MAX );
		}

		$kept = self::unschedule( $post ) ? 'draft' : 'future';
		Notices::record( $post->ID, $decision, $context, $kept );
	}

	/**
	 * Move a due scheduled post to draft by changing only its status, as core's
	 * wp_publish_post() does. wp_update_post() would re-save the whole post
	 * through the *_save_pre filters, and in WP-Cron (no user, so KSES active)
	 * strip markup that its author was allowed to use.
	 *
	 * @param \WP_Post $post Scheduled post.
	 * @return bool Whether the status was changed.
	 */
	private static function unschedule( \WP_Post $post ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- status-only change like wp_publish_post(); the cache is cleaned below.
		$updated = $wpdb->update(
			$wpdb->posts,
			array( 'post_status' => 'draft' ),
			array(
				'ID'          => $post->ID,
				'post_status' => 'future',
			)
		);
		if ( 1 !== $updated ) {
			return false;
		}

		clean_post_cache( $post->ID );
		$old               = $post->post_status;
		$post->post_status = 'draft';
		wp_transition_post_status( 'draft', $old, $post );

		return true;
	}

	/**
	 * Cheap gate before building a context: only publish/future saves of
	 * enabled post types, and not when the global mode is off.
	 *
	 * @param string $post_type Post type.
	 * @param string $status    Requested status.
	 */
	private function may_check( string $post_type, string $status ): bool {
		if ( ! in_array( $status, self::CHECKED_STATUSES, true ) || '' === $post_type ) {
			return false;
		}

		$settings = ( new SettingsRepository() )->get();

		return 'off' !== $settings['global_mode'] && in_array( $post_type, $settings['enabled_post_types'], true );
	}

	/**
	 * Validate, unless an integration opts this save out.
	 *
	 * @param ValidationContext $context Context.
	 */
	private function decide( ValidationContext $context ): ?ValidationDecision {
		/**
		 * Filters whether PublishGuard enforces its policy on this save.
		 *
		 * For cooperative importers and migrations that validate separately.
		 * Any code that can add this filter can already change posts directly;
		 * this is not a security boundary.
		 *
		 * @since 0.5.0
		 *
		 * @param bool              $enforce Whether to enforce. Default true.
		 * @param ValidationContext $context The context about to be validated.
		 */
		if ( true !== apply_filters( 'publishguard_enforce', true, $context ) ) {
			return null;
		}

		$decision = Engine::validate( $context );

		return $decision->applicable ? $decision : null;
	}

	/**
	 * One-line summary of blocking messages.
	 *
	 * @param ValidationDecision $decision Decision.
	 */
	public static function summary( ValidationDecision $decision ): string {
		$messages = array_map( array( Notices::class, 'message' ), $decision->blockers );

		/* translators: %s: list of problems, each a sentence. */
		return sprintf( __( 'PublishGuard stopped publishing: %s', 'publishguard' ), implode( ' ', $messages ) );
	}

	/**
	 * Structured, safe decision data for REST responses.
	 *
	 * @param ValidationDecision $decision Decision.
	 * @return array<string, mixed>
	 */
	public static function payload( ValidationDecision $decision ): array {
		$item = static fn ( RuleResult $result ): array => array(
			'rule'    => $result->rule_id,
			'outcome' => $result->outcome->value,
			'code'    => $result->message_code,
			'message' => Notices::message( $result ),
			'details' => $result->details,
		);

		return array(
			'allow'          => $decision->allow,
			'policy_version' => $decision->policy_version,
			'blockers'       => array_map( $item, $decision->blockers ),
			'warnings'       => array_map( $item, $decision->warnings ),
		);
	}
}
