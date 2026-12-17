<?php
/**
 * Real-WordPress save-path checks (T05–T12) on the existing site, inside one
 * database transaction that is always rolled back.
 *
 * Posts are really saved through REST (rest_do_request), the classic
 * edit_post(), wp_insert_post()/wp_update_post() and the publish_future_post
 * cron hook, then everything is rolled back. Statements that would end the
 * transaction (DDL, COMMIT, LOCK…) are replaced with SELECT 1 and reported
 * as failures. Mail and HTTP are blocked. Requires every WordPress table to be
 * InnoDB; refuses to run otherwise.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

use PublishGuard\Engine;
use PublishGuard\Publishing\Api;
use PublishGuard\Publishing\Enforcer;
use PublishGuard\Publishing\Notices;

/**
 * Publishing scenarios, reported through the smoke runner's ok() and diag().
 */
final class PublishGuardPublishingChecks {

	private const SETTINGS_OPTION = 'publishguard_settings';

	/**
	 * Settings returned by the pre_option_ filter.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings = array();

	/**
	 * Post IDs that transitioned to publish, in order.
	 *
	 * @var list<int>
	 */
	private array $published = array();

	private int $decisions = 0;

	private int $real_category = 0;

	/**
	 * Constructor.
	 *
	 * @param \Closure $ok   Records a check: ( bool $passed, string $description, string $detail = '' ).
	 * @param \Closure $diag Prints a diagnostic line.
	 */
	public function __construct( private \Closure $ok, private \Closure $diag ) {
	}

	/**
	 * Run all scenarios in a rolled-back transaction.
	 */
	public function run(): void {
		global $wpdb;
		$ok = $this->ok;

		$engines = $wpdb->get_col( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
		if ( array() === $engines || array( 'InnoDB' ) !== array_values( array_unique( $engines ) ) ) {
			$ok( false, 'publishing: every WordPress table is InnoDB (needed for rollback)', implode( ', ', array_unique( $engines ) ) . ' — scenarios not run' );
			return;
		}

		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		if ( array() === $admins ) {
			$ok( false, 'publishing: an administrator account exists', 'scenarios not run' );
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/admin.php';

		$registered_here = false;
		if ( ! Enforcer::is_registered() ) {
			Enforcer::register();
			$registered_here = true;
		}

		$max_before   = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
		$before_user  = get_current_user_id();
		$transactions = array();
		$guard        = static function ( string $query ) use ( &$transactions ): string {
			if ( preg_match( '/^\s*(ALTER|CREATE|DROP|TRUNCATE|RENAME|COMMIT|ROLLBACK|START\s+TRANSACTION|BEGIN|SET\s+(?:@@)?autocommit|LOCK\s|UNLOCK\s|SAVEPOINT|RELEASE)\b/i', $query ) ) {
				$transactions[] = substr( $query, 0, 120 );
				return 'SELECT 1';
			}
			return $query;
		};

		$http       = array();
		$block_http = static function ( $preempt, $args, $url ) use ( &$http ) {
			$http[] = $url;
			return new WP_Error( 'publishguard_smoke_offline', 'HTTP is blocked during publishing checks.' );
		};
		$mail       = 0;
		$block_mail = static function () use ( &$mail ) {
			++$mail;
			return false;
		};
		$spy        = function ( $new_status, $old_status, $post ): void {
			if ( 'publish' === $new_status && 'publish' !== $old_status && $post instanceof WP_Post ) {
				$this->published[] = $post->ID;
			}
		};
		$count      = function (): void {
			++$this->decisions;
		};
		$settings   = fn (): array => $this->settings;

		$wpdb->query( 'START TRANSACTION' );
		if ( '1' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ) {
			$wpdb->query( 'ROLLBACK' );
			$ok( false, 'publishing: a transaction is open before any write', 'scenarios not run' );
			return;
		}
		add_filter( 'query', $guard, PHP_INT_MAX );
		add_filter( 'pre_http_request', $block_http, PHP_INT_MAX, 3 );
		add_filter( 'pre_wp_mail', $block_mail, PHP_INT_MAX );
		add_action( 'transition_post_status', $spy, PHP_INT_MAX, 3 );
		add_action( 'publishguard_decision_recorded', $count );
		add_filter( 'pre_option_' . self::SETTINGS_OPTION, $settings );

		$created = array();
		try {
			wp_set_current_user( (int) $admins[0] );
			Engine::reset();
			( $this->diag )( sprintf( 'acting as administrator #%d; posts created here are rolled back', (int) $admins[0] ) );

			$term                = wp_insert_term( 'PublishGuard smoke category', 'category' );
			$this->real_category = is_array( $term ) ? (int) $term['term_id'] : 0;

			$this->rest_scenarios();
			$this->classic_scenarios();
			$this->core_scenarios();
			$this->scheduled_scenarios();
			$this->editor_scenarios();
			$this->missing_term_scenarios();
			$this->autosave_lookalike_scenario();
			$this->autosave_scenarios();
		} catch ( Throwable $throwable ) {
			$ok( false, 'publishing: scenarios completed without exceptions', get_class( $throwable ) . ': ' . $throwable->getMessage() . ' @ ' . $throwable->getFile() . ':' . $throwable->getLine() );
		} finally {
			$created = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d", $max_before ) );
			remove_filter( 'query', $guard, PHP_INT_MAX );
			$wpdb->query( 'ROLLBACK' );
			wp_cache_flush();
			remove_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
			remove_filter( 'pre_wp_mail', $block_mail, PHP_INT_MAX );
			remove_action( 'transition_post_status', $spy, PHP_INT_MAX );
			remove_action( 'publishguard_decision_recorded', $count );
			remove_filter( 'pre_option_' . self::SETTINGS_OPTION, $settings );
			wp_set_current_user( $before_user );
			Engine::reset();
			if ( $registered_here ) {
				Enforcer::unregister();
			}
		}

		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE ID > %d", $max_before ) );
		$ok( count( $created ) > 0 && 0 === $left, sprintf( 'publishing: %d posts created during the scenarios are gone after rollback', count( $created ) ), "{$left} left" );
		$ok( 0 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->terms} WHERE name = %s", 'PublishGuard smoke category' ) ), 'publishing: smoke category rolled back' );
		$ok( array() === $transactions, 'publishing: nothing tried to end the transaction (DDL/COMMIT/LOCK)', implode( "\n", $transactions ) );
		$ok( array() === $http, 'publishing: no HTTP requests attempted', implode( "\n", $http ) );
		( $this->diag )( "mail attempts blocked: {$mail}" );
	}

	/* ===== REST (block editor and API clients) ===== */

	private function rest_scenarios(): void {
		$ok = $this->ok;
		$this->use_rules(
			array(
				'title_required'      => 'block',
				'categories_required' => 'block',
				'tags_required'       => 'warn',
				'featured_image'      => 'disabled',
			)
		);

		$posts_before = $this->post_count();
		$mark         = $this->mark();
		$response     = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => '', 'content' => 'Body', 'status' => 'publish', 'categories' => array( $this->real_category ) ) );
		$data         = $response->get_data();
		$ok(
			422 === $response->get_status() && Enforcer::ERROR_CODE === ( $data['code'] ?? '' ) && $posts_before === $this->post_count() && array() === $this->published_since( $mark ),
			'REST create: invalid publish returns 422 publishguard_blocked, nothing saved, no publish hook',
			wp_json_encode( $data )
		);
		$ok( 'title_required' === ( $data['data']['publishguard']['blockers'][0]['rule'] ?? '' ), 'REST create: error carries structured blockers', wp_json_encode( $data['data'] ?? null ) );

		$mark     = $this->mark();
		$response = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => 'Valid smoke post', 'content' => 'Body', 'status' => 'publish', 'categories' => array( $this->real_category ) ) );
		$data     = $response->get_data();
		$valid_id = (int) ( $data['id'] ?? 0 );
		$ok(
			201 === $response->get_status() && 'publish' === $this->status( $valid_id ) && array( $valid_id ) === $this->published_since( $mark ) && 1 === $this->decisions_since( $mark ),
			'REST create: valid post publishes, validated exactly once',
			wp_json_encode( array( $response->get_status(), $data['code'] ?? null, $this->decisions_since( $mark ) ) )
		);
		$ok( 'tags_required' === ( $data['publishguard']['warnings'][0]['rule'] ?? '' ), 'REST create: warning rule allows publish and is reported in the response', wp_json_encode( $data['publishguard'] ?? null ) );

		$response = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => '', 'content' => 'Draft body', 'status' => 'draft' ) );
		$draft_id = (int) ( $response->get_data()['id'] ?? 0 );
		$ok( 201 === $response->get_status() && 'draft' === $this->status( $draft_id ), 'REST: invalid draft saves normally (drafts never checked)' );

		$mark     = $this->mark();
		$response = $this->rest( 'POST', "/wp/v2/posts/{$draft_id}", array( 'title' => 'Fixed in the same request', 'status' => 'publish', 'categories' => array( $this->real_category ) ) );
		$ok( 200 === $response->get_status() && 'publish' === $this->status( $draft_id ) && array( $draft_id ) === $this->published_since( $mark ), 'REST update: title and categories sent in the same request are validated (not stale saved data)', (string) $response->get_status() );

		$partial = $this->insert( array( 'post_title' => 'Partial', 'post_status' => 'draft', 'post_category' => array( $this->real_category ) ) );
		$response = $this->rest( 'POST', "/wp/v2/posts/{$partial}", array( 'status' => 'publish' ) );
		$ok( 200 === $response->get_status() && 'publish' === $this->status( $partial ), 'REST partial update: saved title and categories are used when not sent', (string) $response->get_status() );

		$clear    = $this->insert( array( 'post_title' => 'Clear', 'post_status' => 'draft', 'post_category' => array( $this->real_category ) ) );
		$mark     = $this->mark();
		$response = $this->rest( 'POST', "/wp/v2/posts/{$clear}", array( 'status' => 'publish', 'categories' => array() ) );
		$ok(
			422 === $response->get_status() && 'draft' === $this->status( $clear ) && array( $this->real_category ) === wp_get_object_terms( $clear, 'category', array( 'fields' => 'ids' ) ) && array() === $this->published_since( $mark ),
			'REST update: explicit empty categories are validated as empty; post and its saved terms untouched',
			wp_json_encode( $response->get_data()['data']['publishguard']['blockers'] ?? null )
		);

		// Regression (found in sprint 7): a saved draft whose only category is
		// the default must not count it when published without sending categories.
		$uncategorized = $this->insert( array( 'post_title' => 'Only default', 'post_status' => 'draft' ) );
		$mark          = $this->mark();
		$response      = $this->rest( 'POST', "/wp/v2/posts/{$uncategorized}", array( 'status' => 'publish' ) );
		$ok(
			422 === $response->get_status() && 'categories_required.too_few' === ( $response->get_data()['data']['publishguard']['blockers'][0]['code'] ?? '' ) && 'draft' === $this->status( $uncategorized ) && array() === $this->published_since( $mark ),
			'REST update: a saved draft with only the default category is blocked (default not counted)',
			wp_json_encode( $response->get_data() )
		);
		wp_update_post( array( 'ID' => $uncategorized, 'post_status' => 'publish' ) );
		$ok( 'draft' === $this->status( $uncategorized ), 'wp_update_post: the same draft is kept as draft' );

		$this->use_rules( array( 'featured_image' => 'block' ) );
		$image    = $this->insert( array( 'post_title' => 'Image', 'post_status' => 'draft' ) );
		$response = $this->rest( 'POST', "/wp/v2/posts/{$image}", array( 'status' => 'publish', 'featured_media' => 999999999 ) );
		$ok( 422 === $response->get_status() && 'featured_image.deleted' === ( $response->get_data()['data']['publishguard']['blockers'][0]['code'] ?? '' ) && 'draft' === $this->status( $image ), 'REST update: featured_media in the same request is checked before saving', wp_json_encode( $response->get_data() ) );

		$this->use_rules( array( 'title_required' => 'block' ) );
		$response = $this->rest( 'POST', "/wp/v2/posts/{$valid_id}", array( 'title' => '' ) );
		$ok( 200 === $response->get_status() && 'publish' === $this->status( $valid_id ), 'REST: editing an already-published post is not blocked', (string) $response->get_status() );

		// With the default category counted, an explicit empty list still leaves the post with none:
		// core assigns the default, then the REST terms handler removes every category.
		$this->use_rules( array( 'categories_required' => array( 'action' => 'block', 'parameters' => array( 'count_default_category' => true ) ) ) );
		$response = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => 'Default counted', 'content' => 'Body', 'status' => 'publish' ) );
		$ok( 201 === $response->get_status(), 'REST create: the default category counts when configured and no categories are sent', (string) $response->get_status() );
		$response = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => 'Default removed', 'content' => 'Body', 'status' => 'publish', 'categories' => array() ) );
		$ok( 422 === $response->get_status(), 'REST create: explicit empty categories are not replaced by the default category', (string) $response->get_status() );

		$this->use_rules( array( 'title_required' => 'block' ), array( 'global_mode' => 'warnings_only' ) );
		$response = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => '', 'content' => 'Body', 'status' => 'publish' ) );
		$ok( 201 === $response->get_status() && 'publish' === $this->status( (int) ( $response->get_data()['id'] ?? 0 ) ), 'REST: global warnings-only mode lets an invalid post publish with warnings', (string) $response->get_status() );

		$this->use_rules( array( 'title_required' => 'block' ), array( 'global_mode' => 'off' ) );
		$mark     = $this->mark();
		$response = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => '', 'content' => 'Body', 'status' => 'publish' ) );
		$ok( 201 === $response->get_status() && 0 === $this->decisions_since( $mark ), 'REST: global mode off skips validation entirely', (string) $response->get_status() );

		$this->use_rules( array( 'title_required' => 'block' ), array( 'enabled_post_types' => array( 'post' ) ) );
		$response = $this->rest( 'POST', '/wp/v2/pages', array( 'title' => '', 'content' => 'Body', 'status' => 'publish' ) );
		$ok( 201 === $response->get_status(), 'REST: post types not enabled (pages by default) are not checked', (string) $response->get_status() );
	}

	/* ===== Classic editor (edit_post) ===== */

	private function classic_scenarios(): void {
		$ok = $this->ok;
		$this->use_rules( array( 'title_required' => 'block', 'categories_required' => 'block' ) );

		// wp-admin/post.php fires load-post.php before edit_post(); mark it as
		// fired without running other plugins' callbacks so the source is classic.
		global $wp_actions;
		$loaded                       = $wp_actions['load-post.php'] ?? null;
		$wp_actions['load-post.php'] = 1; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- simulate the edit screen request.

		$auto = get_default_post_to_edit( 'post', true );
		$mark = $this->mark();
		edit_post(
			array(
				'post_ID'              => $auto->ID,
				'post_type'            => 'post',
				'original_post_status' => 'auto-draft',
				'post_title'           => '',
				'content'              => 'Classic body that must survive',
				'publish'              => 'Publish',
				'post_category'        => array( '0' ),
				'_thumbnail_id'        => '-1',
			)
		);
		$post   = $this->fresh( $auto->ID );
		$notice = get_post_meta( $auto->ID, Notices::META_KEY, true );
		$ok(
			'draft' === $post->post_status && 'Classic body that must survive' === $post->post_content && array() === $this->published_since( $mark ),
			'classic: invalid new post is saved as draft with its content, no publish hook',
			$post->post_status
		);
		$ok( '0000-00-00 00:00:00' === $post->post_date_gmt && '' === $post->post_name, 'classic: blocked draft keeps a floating date and no slug, like a normal draft', $post->post_date_gmt . ' / ' . $post->post_name );
		$ok(
			is_array( $notice ) && ! empty( $notice['blocked'] ) && 'draft' === $notice['kept'] && 'classic' === $notice['source'] && array( 'categories_required', 'title_required' ) === array_column( $notice['items'], 'rule' ),
			'classic: blocked notice stored for the post (classic source; title, default-only category)',
			wp_json_encode( $notice )
		);
		$ok( 10 === $this->classic_message( $auto->ID ), 'classic: redirect shows "Post draft updated", not "Post published"' );
		$ok( str_contains( $this->render_notice( $auto->ID ), 'Not published' ), 'classic: edit screen shows the blocked notice' );

		$mark = $this->mark();
		edit_post(
			array(
				'post_ID'       => $auto->ID,
				'post_type'     => 'post',
				'post_title'    => 'Classic fixed',
				'content'       => 'Classic body that must survive',
				'publish'       => 'Publish',
				'post_category' => array( '0', (string) $this->real_category ),
			)
		);
		$ok(
			'publish' === $this->status( $auto->ID ) && array( $auto->ID ) === $this->published_since( $mark ) && '' === get_post_meta( $auto->ID, Notices::META_KEY, true ),
			'classic: fixed draft publishes and the notice is cleared'
		);

		$this->use_rules( array( 'tags_required' => array( 'action' => 'block', 'parameters' => array( 'min_count' => 2 ) ) ) );
		$tags = get_default_post_to_edit( 'post', true );
		edit_post(
			array(
				'post_ID'    => $tags->ID,
				'post_type'  => 'post',
				'post_title' => 'Tags',
				'content'    => 'Body',
				'publish'    => 'Publish',
				'tax_input'  => array( 'post_tag' => 'brand-new-smoke-tag-a, brand-new-smoke-tag-b' ),
			)
		);
		$ok( 'publish' === $this->status( $tags->ID ), 'classic: new tag names typed in the same request count', $this->status( $tags->ID ) );

		if ( null === $loaded ) {
			unset( $wp_actions['load-post.php'] );
		} else {
			$wp_actions['load-post.php'] = $loaded; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}
	}

	/* ===== Programmatic (wp_insert_post / wp_update_post / API) ===== */

	private function core_scenarios(): void {
		global $wpdb;
		$ok = $this->ok;
		$this->use_rules( array( 'title_required' => 'block' ) );

		$mark = $this->mark();
		$id   = $this->insert( array( 'post_title' => '', 'post_content' => 'Programmatic', 'post_status' => 'publish' ) );
		$ok( 'draft' === $this->status( $id ) && array() === $this->published_since( $mark ), 'wp_insert_post: invalid publish is kept as draft, no publish hook' );
		$ok( 'core' === ( get_post_meta( $id, Notices::META_KEY, true )['source'] ?? '' ), 'wp_insert_post: notice records the programmatic source' );

		$this->use_rules( array( 'content_required' => 'block' ) );
		$titled = $this->insert( array( 'post_title' => 'Titled but empty', 'post_content' => '', 'post_status' => 'publish' ) );
		$post   = $this->fresh( $titled );
		$ok( 'draft' === $post->post_status && '' === $post->post_name && '0000-00-00 00:00:00' === $post->post_date_gmt, 'wp_insert_post: a blocked titled post gets no slug or fixed date yet, like any draft', $post->post_status . ' / ' . $post->post_name );

		$this->use_rules( array( 'tags_required' => array( 'action' => 'block', 'parameters' => array( 'min_count' => 2 ) ) ) );
		$tagged = $this->insert( array( 'post_title' => 'Tagged', 'post_status' => 'publish', 'tags_input' => 'smoke-programmatic-a, smoke-programmatic-b' ) );
		$ok( 'publish' === $this->status( $tagged ), 'wp_insert_post: tags_input names (new tags) count' );

		$this->use_rules( array( 'categories_required' => array( 'action' => 'block', 'parameters' => array( 'count_default_category' => true ) ) ) );
		$defaulted = $this->insert( array( 'post_title' => 'Defaulted', 'post_status' => 'publish' ) );
		$cleared   = $this->insert( array( 'post_title' => 'Cleared', 'post_status' => 'publish', 'tax_input' => array( 'category' => array() ) ) );
		$ok( 'publish' === $this->status( $defaulted ) && 'draft' === $this->status( $cleared ), 'wp_insert_post: default category counts only when tax_input does not replace it', $this->status( $defaulted ) . ' / ' . $this->status( $cleared ) );

		$this->use_rules( array( 'title_required' => 'block' ) );

		$update = $this->insert( array( 'post_title' => 'Will be emptied', 'post_status' => 'draft' ) );
		wp_update_post( array( 'ID' => $update, 'post_title' => '', 'post_status' => 'publish' ) );
		$ok( 'draft' === $this->status( $update ), 'wp_update_post / Quick Edit / Bulk Edit path: invalid publish stays draft' );

		$pending = $this->insert( array( 'post_title' => 'Pending', 'post_status' => 'pending' ) );
		wp_update_post( array( 'ID' => $pending, 'post_title' => '', 'post_status' => 'publish' ) );
		$ok( 'pending' === $this->status( $pending ), 'blocked publish of a pending post keeps it pending' );

		$private = $this->insert( array( 'post_title' => '', 'post_status' => 'private' ) );
		$ok( 'private' === $this->status( $private ), 'private saves are not checked' );

		wp_trash_post( $pending );
		$ok( 'trash' === $this->status( $pending ), 'trashing is not checked' );

		$published = $this->insert( array( 'post_title' => 'Published', 'post_status' => 'publish' ) );
		wp_update_post( array( 'ID' => $published, 'post_title' => '' ) );
		$ok( 'publish' === $this->status( $published ), 'editing a published post programmatically is not blocked' );

		$revisions = wp_get_post_revisions( $published, array( 'order' => 'ASC' ) );
		$restored  = array() !== $revisions ? wp_restore_post_revision( reset( $revisions )->ID ) : null;
		$ok( is_int( $restored ) && 'publish' === $this->status( $published ), 'restoring a revision of a published post is not blocked', count( $revisions ) . ' revisions' );

		$writes  = 0;
		$capture = static function ( string $query ) use ( &$writes ): string {
			if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $query ) ) {
				++$writes;
			}
			return $query;
		};
		add_filter( 'query', $capture );
		$decision = Api::check( array( 'post_title' => '' ) );
		$existing = Api::check( array( 'ID' => $update ) );
		remove_filter( 'query', $capture );
		$ok( ! $decision->allow && ! $existing->allow && 0 === $writes, 'Api::check() reports blockers for new and existing posts without writing', "writes={$writes}" );

		$optout = static fn () => false;
		add_filter( 'publishguard_enforce', $optout );
		$imported = $this->insert( array( 'post_title' => '', 'post_status' => 'publish' ) );
		remove_filter( 'publishguard_enforce', $optout );
		$ok( 'publish' === $this->status( $imported ), 'publishguard_enforce filter lets a cooperative importer opt out' );

		$gap = $this->insert( array( 'post_title' => '', 'post_status' => 'draft' ) );
		wp_publish_post( $gap );
		$ok( 'publish' === $this->status( $gap ), 'documented gap: a direct wp_publish_post() call outside cron is not checked' );

		unset( $wpdb );
	}

	/* ===== Scheduled publication (cron) ===== */

	private function scheduled_scenarios(): void {
		global $wpdb;
		$ok = $this->ok;
		$this->use_rules( array( 'title_required' => 'block' ) );

		$future = gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS );
		$bad    = $this->insert( array( 'post_title' => 'Scheduled', 'post_status' => 'future', 'post_date_gmt' => $future, 'post_date' => get_date_from_gmt( $future ) ) );
		$good   = $this->insert( array( 'post_title' => 'Scheduled valid', 'post_status' => 'future', 'post_date_gmt' => $future, 'post_date' => get_date_from_gmt( $future ) ) );
		$later  = $this->insert( array( 'post_title' => 'Not due yet', 'post_status' => 'future', 'post_date_gmt' => $future, 'post_date' => get_date_from_gmt( $future ) ) );
		$ok( 'future' === $this->status( $bad ) && 'future' === $this->status( $good ), 'scheduling a valid post is allowed' );

		$scheduled_invalid = $this->insert( array( 'post_title' => '', 'post_status' => 'future', 'post_date_gmt' => $future, 'post_date' => get_date_from_gmt( $future ) ) );
		$ok( 'draft' === $this->status( $scheduled_invalid ), 'scheduling an invalid post is blocked (kept as draft)' );

		// The scheduled post's data changes after scheduling, then it becomes due.
		$past = gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS );
		$wpdb->update( $wpdb->posts, array( 'post_title' => '', 'post_date_gmt' => $past, 'post_date' => get_date_from_gmt( $past ) ), array( 'ID' => $bad ) );
		$wpdb->update( $wpdb->posts, array( 'post_date_gmt' => $past, 'post_date' => get_date_from_gmt( $past ) ), array( 'ID' => $good ) );
		$wpdb->update( $wpdb->posts, array( 'post_title' => '' ), array( 'ID' => $later ) );
		clean_post_cache( $bad );
		clean_post_cache( $good );
		clean_post_cache( $later );

		$mark = $this->mark();
		do_action( 'publish_future_post', $bad );
		$notice = get_post_meta( $bad, Notices::META_KEY, true );
		$ok(
			'draft' === $this->status( $bad ) && array() === $this->published_since( $mark ),
			'cron: due post that became invalid is not published (moved to draft), no publish hook',
			$this->status( $bad )
		);
		$ok( 'cron' === ( $notice['source'] ?? '' ) && ! empty( $notice['blocked'] ), 'cron: blocked notice stored for editors', wp_json_encode( $notice ) );
		$ok( 10 === has_action( 'publish_future_post', 'check_and_publish_future_post' ), 'cron: core publisher is restored for later events' );

		$mark = $this->mark();
		do_action( 'publish_future_post', $good );
		$ok( 'publish' === $this->status( $good ) && array( $good ) === $this->published_since( $mark ), 'cron: due valid post publishes normally' );

		do_action( 'publish_future_post', $later );
		$ok( 'future' === $this->status( $later ) && '' === get_post_meta( $later, Notices::META_KEY, true ), 'cron: an event that fires early is ignored, even for an invalid post (core reschedules)' );

		// WP-Cron runs with no user, so KSES filters are active. Blocking must
		// change only the status: markup an administrator was allowed to save stays.
		$rich    = $this->insert( array( 'post_title' => 'Rich', 'post_status' => 'future', 'post_date_gmt' => $future, 'post_date' => get_date_from_gmt( $future ) ) );
		$content = "<!-- wp:html -->\n<iframe src=\"https://example.invalid/embed\" data-x=\"1\"></iframe><script>var a = 1 < 2;</script><style>p{color:red}</style><form><input name=\"q\"></form>\n<!-- /wp:html -->";
		$excerpt = 'Excerpt with <script>x()</script> and <iframe></iframe>';
		$wpdb->update( $wpdb->posts, array( 'post_title' => '', 'post_content' => $content, 'post_excerpt' => $excerpt, 'post_date_gmt' => $past, 'post_date' => get_date_from_gmt( $past ) ), array( 'ID' => $rich ) );
		clean_post_cache( $rich );
		$admin = get_current_user_id();
		$mark  = $this->mark();
		wp_set_current_user( 0 );
		kses_init();
		$kses = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		do_action( 'publish_future_post', $rich );
		wp_set_current_user( $admin );
		kses_init();
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT post_status, post_title, post_content, post_excerpt FROM {$wpdb->posts} WHERE ID = %d", $rich ) );
		$ok(
			$kses && 'draft' === $row->post_status && $content === $row->post_content && $excerpt === $row->post_excerpt && '' === $row->post_title && array() === $this->published_since( $mark ),
			'cron with no user (KSES active): blocked post moves to draft with content, excerpt and title byte-identical',
			wp_json_encode( array( $kses, $row ) )
		);
	}

	/* ===== Editor preview route and editor integration (sprint 7) ===== */

	private function editor_scenarios(): void {
		$ok    = $this->ok;
		$admin = get_current_user_id();
		$this->use_rules( array( 'title_required' => 'block', 'categories_required' => 'block', 'tags_required' => 'warn' ) );

		$draft = $this->insert( array( 'post_title' => '', 'post_content' => 'Saved body', 'post_status' => 'draft' ) );
		$path  = '/publishguard/v1/preview';

		$writes  = 0;
		$capture = static function ( string $query ) use ( &$writes ): string {
			if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE)\b/i', $query ) ) {
				++$writes;
			}
			return $query;
		};
		$mark = $this->mark();
		add_filter( 'query', $capture );
		$bad  = $this->rest( 'POST', $path, array( 'post_id' => $draft ) );
		$good = $this->rest(
			'POST',
			$path,
			array(
				'post_id' => $draft,
				'title'   => 'Typed but not saved',
				'terms'   => array( 'categories' => array( $this->real_category ) ),
			)
		);
		remove_filter( 'query', $capture );

		$bad_data  = $bad->get_data();
		$good_data = $good->get_data();
		$ok(
			200 === $bad->get_status() && false === $bad_data['allow'] && 2 === $bad_data['counts']['block'] && 1 === $bad_data['counts']['warn']
				&& array( 'categories_required', 'tags_required', 'title_required' ) === array_column( $bad_data['items'], 'rule' )
				&& 'block' === $bad_data['items'][2]['status'] && 'Title is set' === $bad_data['items'][2]['label'],
			'preview: saved state of a draft gives a checklist with blockers, warnings and labels',
			wp_json_encode( $bad_data )
		);
		$ok(
			200 === $good->get_status() && true === $good_data['allow'] && 0 === $good_data['counts']['block'] && 'pass' === $good_data['items'][2]['status'],
			'preview: unsaved title and categories sent by the editor are what is checked',
			wp_json_encode( $good_data )
		);
		$ok( 0 === $writes && '' === get_post_field( 'post_title', $draft ) && 'draft' === $this->status( $draft ) && array() === $this->published_since( $mark ), 'preview: no database writes, post unchanged, no publish event', "writes={$writes}" );

		$published = $this->insert( array( 'post_title' => 'Live', 'post_status' => 'publish', 'post_category' => array( $this->real_category ) ) );
		$live      = $this->rest( 'POST', $path, array( 'post_id' => $published, 'title' => '' ) );
		$ok( 200 === $live->get_status() && false === $live->get_data()['applicable'] && array() === $live->get_data()['items'], 'preview: an already-published post is not checked' );

		$unknown = $this->rest( 'POST', $path, array( 'post_id' => $draft, 'terms' => array( 'no_such_base' => array( 1 ) ) ) );
		$invalid = $this->rest( 'POST', $path, array( 'post_id' => 0 ) );
		$typed   = $this->rest( 'POST', $path, array( 'post_id' => $draft, 'terms' => array( 'categories' => array( 'x' ) ) ) );
		$ok( 400 === $unknown->get_status() && 400 === $invalid->get_status() && 400 === $typed->get_status(), 'preview: unknown taxonomy, invalid post ID and non-integer terms are rejected (400)' );

		wp_set_current_user( 0 );
		$anonymous = $this->rest( 'POST', $path, array( 'post_id' => $draft ) );
		$roles     = array();
		foreach ( array( 'subscriber', 'contributor', 'author' ) as $role ) {
			$user = wp_insert_user(
				array(
					'user_login' => 'pg_preview_' . $role,
					'user_pass'  => wp_generate_password( 24 ),
					'user_email' => 'pg_preview_' . $role . '@example.invalid',
					'role'       => $role,
				)
			);
			wp_set_current_user( (int) $user );
			$other_user     = (int) $user;
			$roles[ $role ] = $this->rest( 'POST', $path, array( 'post_id' => $draft ) )->get_status();
			$missing        = $this->rest( 'POST', $path, array( 'post_id' => 999999999 ) )->get_status();
		}
		wp_set_current_user( $admin );
		$ok(
			401 === $anonymous->get_status() && array( 403, 403, 403 ) === array_values( $roles ) && 403 === $missing,
			'preview: anonymous 401; subscriber, contributor and author on another user\'s post 403; a missing post looks the same as a forbidden one',
			wp_json_encode( array( $anonymous->get_status(), $roles, $missing ) )
		);

		// Block editor script only on enabled post edit screens.
		global $wp_scripts;
		$enqueued = function ( string $screen, string $type ): bool {
			wp_dequeue_script( \PublishGuard\Admin\EditorIntegration::HANDLE );
			wp_deregister_script( \PublishGuard\Admin\EditorIntegration::HANDLE );
			set_current_screen( $screen );
			get_current_screen()->post_type = $type;
			\PublishGuard\Admin\EditorIntegration::enqueue();
			return wp_script_is( \PublishGuard\Admin\EditorIntegration::HANDLE, 'enqueued' );
		};
		$on_post = $enqueued( 'post', 'post' );
		$deps    = $on_post ? $wp_scripts->registered[ \PublishGuard\Admin\EditorIntegration::HANDLE ]->deps : array();
		$on_page = $enqueued( 'post', 'page' );
		$on_list = $enqueued( 'edit-post', 'post' );
		$this->use_rules( array( 'title_required' => 'block', 'categories_required' => 'block', 'tags_required' => 'warn' ), array( 'global_mode' => 'off' ) );
		$on_off = $enqueued( 'post', 'post' );
		$this->use_rules( array( 'title_required' => 'block', 'categories_required' => 'block', 'tags_required' => 'warn' ) );
		wp_dequeue_script( \PublishGuard\Admin\EditorIntegration::HANDLE );
		$ok(
			$on_post && ! $on_page && ! $on_list && ! $on_off && in_array( 'wp-editor', $deps, true ) && in_array( 'wp-api-fetch', $deps, true ),
			'editor script loads only on edit screens of enabled post types (not when the mode is Off), with WordPress dependencies from the build manifest',
			wp_json_encode( array( $on_post, $on_page, $on_list, $on_off, $deps ) )
		);

		// Classic editor meta box: server-rendered, escaped, words not colours.
		ob_start();
		\PublishGuard\Admin\EditorIntegration::render_meta_box( get_post( $draft ) );
		$box = (string) ob_get_clean();
		ob_start();
		\PublishGuard\Admin\EditorIntegration::render_meta_box( get_post( $published ) );
		$box_live = (string) ob_get_clean();
		$ok(
			str_contains( $box, '2 problems will stop publishing.' ) && str_contains( $box, '<strong>Blocks publishing —</strong> Title is set: Add a title.' ) && str_contains( $box, '<strong>Warning —</strong>' )
				&& str_contains( $box_live, 'already published' ) && ! str_contains( $box, '<script' ),
			'classic meta box lists blockers and warnings in words for the saved draft; published posts get an explanation',
			$box
		);

		// The meta box renders nothing for a user who cannot edit the post.
		wp_set_current_user( $other_user );
		ob_start();
		\PublishGuard\Admin\EditorIntegration::render_meta_box( get_post( $draft ) );
		$box_other = (string) ob_get_clean();
		wp_set_current_user( $admin );
		$ok( '' === $box_other, 'classic meta box shows nothing to a user who cannot edit the post', $box_other );

		// Preview must not reveal other users or private attachments to an author.
		$own        = $this->insert( array( 'post_title' => 'Author draft', 'post_status' => 'draft', 'post_author' => $other_user ) );
		$private    = $this->insert( array( 'post_title' => 'Private parent', 'post_status' => 'private' ) );
		$attachment = wp_insert_post( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_parent' => $private, 'post_title' => 'Private image', 'post_mime_type' => 'image/jpeg' ) );
		wp_set_current_user( $other_user );
		$as_admin = $this->rest( 'POST', $path, array( 'post_id' => $own, 'author' => $admin ) )->get_status();
		$as_self  = $this->rest( 'POST', $path, array( 'post_id' => $own, 'author' => $other_user ) )->get_status();
		$hidden_m = $this->rest( 'POST', $path, array( 'post_id' => $own, 'featured_media' => (int) $attachment ) )->get_status();
		$gone_m   = $this->rest( 'POST', $path, array( 'post_id' => $own, 'featured_media' => 999999999 ) )->get_status();
		wp_set_current_user( $admin );
		$admin_m = $this->rest( 'POST', $path, array( 'post_id' => $own, 'featured_media' => (int) $attachment ) )->get_status();
		$ok(
			403 === $as_admin && 200 === $as_self && 403 === $hidden_m && 200 === $gone_m && 200 === $admin_m,
			'preview: an author cannot check as another user or read facts of a private attachment (403); a missing image ID is checked normally; the administrator can',
			wp_json_encode( array( $as_admin, $as_self, $hidden_m, $gone_m, $admin_m ) )
		);

		// A post type outside the REST API cannot be previewed through it.
		register_post_type(
			'pg_no_rest',
			array(
				'public'       => false,
				'show_ui'      => true,
				'show_in_rest' => false,
			)
		);
		$hidden      = $this->insert( array( 'post_type' => 'pg_no_rest', 'post_title' => '', 'post_status' => 'draft' ) );
		$hidden_resp = $this->rest( 'POST', $path, array( 'post_id' => $hidden ) );
		unregister_post_type( 'pg_no_rest' );
		$ok( 403 === $hidden_resp->get_status() && 'rest_forbidden' === $hidden_resp->get_data()['code'], 'preview: a post type not shown in REST is refused (403)', (string) $hidden_resp->get_status() );
		set_current_screen( 'front' );
	}

	/* ===== A REST base that merely starts with "autosaves" is a normal route ===== */

	private function autosave_lookalike_scenario(): void {
		global $wp_filter;
		$ok = $this->ok;
		register_post_type(
			'pg_autosaves_log',
			array(
				'public'       => false,
				'show_ui'      => true,
				'show_in_rest' => true,
				'rest_base'    => 'autosaves-log',
				'supports'     => array( 'title', 'editor' ),
			)
		);
		( new WP_REST_Posts_Controller( 'pg_autosaves_log' ) )->register_routes();
		foreach ( $wp_filter['rest_api_init']->callbacks ?? array() as $callbacks ) {
			foreach ( $callbacks as $callback ) {
				if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof \PublishGuard\Publishing\Enforcer && 'register_rest_filters' === $callback['function'][1] ) {
					$callback['function'][0]->register_rest_filters();
				}
			}
		}
		$this->use_rules( array( 'title_required' => 'block' ), array( 'enabled_post_types' => array( 'post', 'pg_autosaves_log' ) ) );
		$response = $this->rest( 'POST', '/wp/v2/autosaves-log', array( 'title' => '', 'content' => 'Body', 'status' => 'publish' ) );
		unregister_post_type( 'pg_autosaves_log' );
		$ok( 422 === $response->get_status(), 'REST: a post type whose REST base starts with "autosaves" is still refused with 422 (not mistaken for an autosave)', (string) $response->get_status() );
	}

	/* ===== Terms core will drop (sprint 9 review finding) ===== */

	private function missing_term_scenarios(): void {
		global $wpdb;
		$ok = $this->ok;
		$this->use_rules( array( 'title_required' => 'block', 'categories_required' => 'block', 'tags_required' => 'block' ) );

		$missing = 1 + (int) $wpdb->get_var( "SELECT MAX(term_id) FROM {$wpdb->terms}" );
		$tag     = wp_insert_term( 'PG smoke real tag', 'post_tag' );
		$tag_id  = is_array( $tag ) ? (int) $tag['term_id'] : 0;

		$mark     = $this->mark();
		$response = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => 'Ghost terms', 'content' => 'Body', 'status' => 'publish', 'categories' => array( $missing ), 'tags' => array( $missing + 1 ) ) );
		$ok(
			422 === $response->get_status() && array( 'categories_required', 'tags_required' ) === array_column( $response->get_data()['data']['publishguard']['blockers'] ?? array(), 'rule' ) && array() === $this->published_since( $mark ),
			'REST: category and tag IDs that do not exist do not count (core would drop them); publish refused',
			wp_json_encode( $response->get_data() )
		);

		// A category in the tags field (wrong taxonomy) does not count either.
		$response = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => 'Wrong taxonomy', 'content' => 'Body', 'status' => 'publish', 'categories' => array( $this->real_category ), 'tags' => array( $this->real_category ) ) );
		$ok( 422 === $response->get_status(), 'REST: a category ID sent as a tag does not count as a tag', (string) $response->get_status() );

		$response = $this->rest( 'POST', '/wp/v2/posts', array( 'title' => 'Real terms', 'content' => 'Body', 'status' => 'publish', 'categories' => array( $this->real_category ), 'tags' => array( $tag_id ) ) );
		$ok( 201 === $response->get_status(), 'REST: existing category and tag IDs still count', (string) $response->get_status() );

		$core = $this->insert( array( 'post_title' => 'Ghost category', 'post_status' => 'publish', 'post_category' => array( $missing ), 'tags_input' => array( 'PG smoke real tag' ) ) );
		$ok(
			'draft' === $this->status( $core ) && array() === wp_get_post_categories( $core ),
			'core: post_category with only a missing ID is blocked (core stores no category)',
			$this->status( $core ) . ' ' . wp_json_encode( wp_get_post_categories( $core ) )
		);

		$names = $this->insert( array( 'post_title' => 'Category names', 'post_status' => 'publish', 'tax_input' => array( 'category' => array( 'Not an ID' ), 'post_tag' => 'PG smoke real tag' ) ) );
		$ok( 'draft' === $this->status( $names ), 'core: category names in tax_input do not count (core turns them into 0 and drops them)', $this->status( $names ) );

		$numeric_tag = $this->insert( array( 'post_title' => 'Numeric tag name', 'post_status' => 'publish', 'post_category' => array( $this->real_category ), 'tags_input' => array( (string) $missing ) ) );
		$ok(
			'publish' === $this->status( $numeric_tag ) && array( (string) $missing ) === wp_get_post_tags( $numeric_tag, array( 'fields' => 'names' ) ),
			'core: a numeric string in tags_input is a tag name, as core treats it (created, counts)',
			$this->status( $numeric_tag )
		);

		// Even when the default category counts, a non-empty list of missing IDs
		// replaces it: wp_set_post_categories() stores no category at all.
		$this->use_rules(
			array(
				'categories_required' => array(
					'action'     => 'block',
					'parameters' => array( 'count_default_category' => true ),
				),
			)
		);
		$counted = $this->insert( array( 'post_title' => 'Ghost with default counted', 'post_status' => 'publish', 'post_category' => array( $missing ) ) );
		$ok( 'draft' === $this->status( $counted ) && array() === wp_get_post_categories( $counted ), 'core: missing category IDs do not fall back to the default category, even when it counts', $this->status( $counted ) );
		$this->use_rules( array( 'title_required' => 'block', 'categories_required' => 'block', 'tags_required' => 'block' ) );

		$draft   = $this->insert( array( 'post_title' => 'Preview ghost', 'post_status' => 'draft' ) );
		$preview = $this->rest( 'POST', '/publishguard/v1/preview', array( 'post_id' => $draft, 'terms' => array( 'categories' => array( $missing ), 'tags' => array( $tag_id ) ) ) );
		$items   = array_column( $preview->get_data()['items'] ?? array(), 'status', 'rule' );
		$ok( 'block' === ( $items['categories_required'] ?? '' ) && 'pass' === ( $items['tags_required'] ?? '' ), 'preview: a missing category ID does not count', wp_json_encode( $items ) );
	}

	/* ===== Autosave (last: core defines DOING_AUTOSAVE for the rest of the process) ===== */

	private function autosave_scenarios(): void {
		$ok = $this->ok;
		$this->use_rules( array( 'title_required' => 'block' ) );

		$draft_id = $this->insert( array( 'post_title' => 'Draft for autosave', 'post_status' => 'draft' ) );
		$response = $this->rest( 'POST', "/wp/v2/posts/{$draft_id}/autosaves", array( 'title' => '', 'content' => 'Autosaved' ) );
		$ok( in_array( $response->get_status(), array( 200, 201 ), true ), 'REST autosave is never blocked', (string) $response->get_status() );

		$future    = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
		$scheduled = $this->insert( array( 'post_title' => 'Scheduled for autosave', 'post_status' => 'future', 'post_date_gmt' => $future, 'post_date' => get_date_from_gmt( $future ) ) );
		$response  = $this->rest( 'POST', "/wp/v2/posts/{$scheduled}/autosaves", array( 'title' => '', 'content' => 'Autosaved' ) );
		// Core's autosave controller does not check prepare_item_for_database() for errors,
		// so a WP_Error here would be saved as a broken autosave rather than refused.
		$autosave = wp_get_post_autosave( $scheduled );
		$ok(
			in_array( $response->get_status(), array( 200, 201 ), true ) && 'future' === $this->status( $scheduled ) && $autosave instanceof WP_Post && 'Autosaved' === $autosave->post_content,
			'REST autosave of a scheduled post is stored intact and leaves the post scheduled',
			$response->get_status() . ' / ' . ( $autosave instanceof WP_Post ? $autosave->post_content : 'no autosave' )
		);

	}

	/* ===== Helpers ===== */

	/**
	 * Use these rules (others disabled) with optional setting overrides.
	 *
	 * @param array<string, string|array<string, mixed>> $rules     Rule actions or {action, parameters}.
	 * @param array<string, mixed>                       $overrides Other settings.
	 */
	private function use_rules( array $rules, array $overrides = array() ): void {
		$this->settings = array_merge(
			array(
				'schema_version'        => 1,
				'enabled_post_types'    => array( 'post' ),
				'global_mode'           => 'normal',
				'unknown_policy'        => 'warn',
				'uninstall_delete_data' => false,
				'rules'                 => array_map(
					static fn ( string|array $rule ): array => is_string( $rule )
						? array(
							'action'     => $rule,
							'parameters' => array(),
						)
						: $rule + array( 'parameters' => array() ),
					$rules
				),
			),
			$overrides
		);
	}

	/**
	 * Internal REST request as the current user.
	 *
	 * @param string               $method Method.
	 * @param string               $route  Route.
	 * @param array<string, mixed> $params Body parameters.
	 */
	private function rest( string $method, string $route, array $params ): WP_REST_Response {
		$request = new WP_REST_Request( $method, $route );
		foreach ( $params as $key => $value ) {
			$request->set_param( $key, $value );
		}

		return rest_do_request( $request );
	}

	/**
	 * Insert a post (unslashed arguments), returning its ID.
	 *
	 * @param array<string, mixed> $postarr Arguments.
	 */
	private function insert( array $postarr ): int {
		$id = wp_insert_post( wp_slash( $postarr + array( 'post_content' => 'Body' ) ), true );
		if ( is_wp_error( $id ) ) {
			throw new RuntimeException( 'wp_insert_post failed: ' . $id->get_error_message() );
		}

		return (int) $id;
	}

	/**
	 * Status straight from the database.
	 *
	 * @param int $id Post ID.
	 */
	private function status( int $id ): string {
		global $wpdb;

		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_status FROM {$wpdb->posts} WHERE ID = %d", $id ) );
	}

	/**
	 * Post straight from the database.
	 *
	 * @param int $id Post ID.
	 */
	private function fresh( int $id ): WP_Post {
		clean_post_cache( $id );

		return get_post( $id );
	}

	private function post_count(): int {
		global $wpdb;

		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts}" );
	}

	/**
	 * Marker for published_since() and decisions_since().
	 *
	 * @return array{int, int}
	 */
	private function mark(): array {
		return array( count( $this->published ), $this->decisions );
	}

	/**
	 * Posts published since a marker.
	 *
	 * @param array{int, int} $mark Marker.
	 * @return list<int>
	 */
	private function published_since( array $mark ): array {
		return array_slice( $this->published, $mark[0] );
	}

	/**
	 * Decisions recorded since a marker.
	 *
	 * @param array{int, int} $mark Marker.
	 */
	private function decisions_since( array $mark ): int {
		return $this->decisions - $mark[1];
	}

	/**
	 * The message number core's redirect_post() would use after "Publish".
	 *
	 * @param int $id Post ID.
	 */
	private function classic_message( int $id ): int {
		return match ( $this->status( $id ) ) {
			'pending' => 8,
			'future'  => 9,
			'draft'   => 10,
			default   => 6,
		};
	}

	/**
	 * Output of the admin notice for a post's edit screen.
	 *
	 * @param int $id Post ID.
	 */
	private function render_notice( int $id ): string {
		global $post;

		$previous_post = $post;
		$post          = get_post( $id ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- simulate the edit screen.
		set_current_screen( 'post' );
		ob_start();
		Notices::render();
		$html = (string) ob_get_clean();
		$post = $previous_post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		return $html;
	}
}
