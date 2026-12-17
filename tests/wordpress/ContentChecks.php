<?php
/**
 * Real-WordPress checks for the content rules and SiteFacts.
 *
 * Read-only: site facts come from the real install (post type supports,
 * taxonomies, default category, users); contexts are built in memory, settings
 * are supplied through pre_option_. Asserts no database writes, no HTTP, and
 * that no content filter or shortcode runs.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

use PublishGuard\Context\SiteFacts;
use PublishGuard\Domain\Field;
use PublishGuard\Domain\Source;
use PublishGuard\Domain\ValidationContext;
use PublishGuard\Domain\ValidationDecision;
use PublishGuard\Engine;

/**
 * Content scenarios, reported through the smoke runner's ok() and diag().
 */
final class PublishGuardContentChecks {

	private const SETTINGS_OPTION = 'publishguard_settings';

	private const RULES = array( 'title_required', 'content_required', 'content_min_words', 'categories_required', 'tags_required', 'excerpt_required', 'author_required' );

	/**
	 * Settings returned by the pre_option_ filter.
	 *
	 * @var array<string, mixed>
	 */
	private array $settings = array();

	private SiteFacts $facts;

	/**
	 * Constructor.
	 *
	 * @param \Closure $ok   Records a check: ( bool $passed, string $description, string $detail = '' ).
	 * @param \Closure $diag Prints a diagnostic line.
	 */
	public function __construct( private \Closure $ok, private \Closure $diag ) {
		$this->facts = new SiteFacts();
	}

	/**
	 * Run every content scenario with guards in place.
	 */
	public function run(): void {
		$writes  = array();
		$capture = static function ( string $query ) use ( &$writes ): string {
			if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE|START|BEGIN|COMMIT)\b/i', $query ) ) {
				$writes[] = $query;
			}
			return $query;
		};

		$http       = array();
		$block_http = static function ( $preempt, $args, $url ) use ( &$http ) {
			$http[] = $url;
			return new WP_Error( 'publishguard_smoke_offline', 'HTTP is blocked during content checks.' );
		};

		$filters      = 0;
		$count_filter = static function ( $value ) use ( &$filters ) {
			++$filters;
			return $value;
		};

		$settings = fn (): array => $this->settings;

		add_filter( 'query', $capture );
		add_filter( 'pre_http_request', $block_http, PHP_INT_MAX, 3 );
		add_filter( 'the_content', $count_filter, PHP_INT_MAX );
		add_filter( 'do_shortcode_tag', $count_filter, PHP_INT_MAX );
		add_filter( 'pre_render_block', $count_filter, PHP_INT_MAX );
		add_filter( 'pre_option_' . self::SETTINGS_OPTION, $settings );

		try {
			Engine::reset();
			$this->site_facts();
			$this->scenarios();
		} catch ( Throwable $throwable ) {
			( $this->ok )( false, 'content: checks completed without exceptions', get_class( $throwable ) . ': ' . $throwable->getMessage() );
		} finally {
			remove_filter( 'query', $capture );
			remove_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
			remove_filter( 'the_content', $count_filter, PHP_INT_MAX );
			remove_filter( 'do_shortcode_tag', $count_filter, PHP_INT_MAX );
			remove_filter( 'pre_render_block', $count_filter, PHP_INT_MAX );
			remove_filter( 'pre_option_' . self::SETTINGS_OPTION, $settings );
			Engine::reset();
		}

		( $this->ok )( 0 === $filters, 'content: no content filter, shortcode or block render ran', "{$filters} call(s)" );
		( $this->ok )( array() === $http, 'content: no HTTP requests attempted', implode( "\n", $http ) );
		( $this->ok )( array() === $writes, 'content: no database writes', implode( "\n", $writes ) );
	}

	/**
	 * SiteFacts against the real install.
	 */
	private function site_facts(): void {
		global $wpdb;
		$ok = $this->ok;

		$supports = $this->facts->supports( 'post' );
		$ok(
			array() === array_diff( array( 'title', 'editor', 'author', 'excerpt' ), $supports )
				&& array_keys( get_all_post_type_supports( 'post' ) ) === $supports,
			'content: SiteFacts::supports(post) matches core (title, editor, author, excerpt present)',
			implode( ', ', $supports )
		);

		$taxonomies = $this->facts->taxonomies( 'post' );
		$ok(
			in_array( 'category', $taxonomies, true ) && in_array( 'post_tag', $taxonomies, true ) && get_object_taxonomies( 'post' ) === $taxonomies,
			'content: SiteFacts::taxonomies(post) matches core (category, post_tag)',
			implode( ', ', $taxonomies )
		);
		$ok( ! in_array( 'category', $this->facts->taxonomies( 'page' ), true ), 'content: categories do not apply to pages on this site', implode( ', ', $this->facts->taxonomies( 'page' ) ) );

		$default = $this->facts->default_category_id( 'post' );
		( $this->diag )( sprintf( 'default category: %d (%s)', $default, $default > 0 ? (string) get_cat_name( $default ) : 'none' ) );
		// A custom post type with categories gets no default category from core.
		// Registered in memory only (no database write) and removed again.
		register_post_type(
			'pg_smoke_cpt',
			array(
				'public'     => false,
				'taxonomies' => array( 'category' ),
			)
		);
		$cpt_default = $this->facts->default_category_id( 'pg_smoke_cpt' );
		$cpt_has_cat = in_array( 'category', $this->facts->taxonomies( 'pg_smoke_cpt' ), true );
		unregister_post_type( 'pg_smoke_cpt' );

		$ok(
			$default === (int) get_option( 'default_category' ) && $default > 0 && 0 === $this->facts->default_category_id( 'page' ) && $cpt_has_cat && 0 === $cpt_default,
			'content: default category read from the site for posts only (not pages or custom types with categories)'
		);

		$existing = (int) $wpdb->get_var( "SELECT MIN(ID) FROM {$wpdb->users}" );
		$missing  = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->users}" ) + 100000;
		$ok(
			$existing > 0 && $this->facts->is_valid_user( $existing ) && ! $this->facts->is_valid_user( $missing ) && ! $this->facts->is_valid_user( 0 ),
			'content: SiteFacts::is_valid_user accepts an existing user and rejects a deleted/nonexistent one and 0'
		);
	}

	/**
	 * Engine scenarios with contexts built from real site facts.
	 */
	private function scenarios(): void {
		global $wpdb;
		$ok       = $this->ok;
		$author   = (int) $wpdb->get_var( "SELECT MIN(ID) FROM {$wpdb->users}" );
		$deleted  = (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->users}" ) + 100000;
		$default  = $this->facts->default_category_id( 'post' );
		$content  = "<!-- wp:paragraph -->\n<p>" . implode( ' ', array_fill( 0, 300, 'word' ) ) . "</p>\n<!-- /wp:paragraph -->";

		$valid = array(
			'title'     => Field::proposed( 'Smoke test title' ),
			'content'   => Field::proposed( $content ),
			'excerpt'   => Field::proposed( 'Summary.' ),
			'author_id' => Field::proposed( $author ),
			'category'  => array( $default ),
			'post_tag'  => array( 1 ), // Term existence is the adapter's concern; any ID counts here.
		);

		$decision = $this->validate( 'post', 'draft', 'publish', $valid, $author, $deleted, array( 'post' ), true );
		$ok( $decision->allow && 7 === count( $decision->results ) && array() === $decision->warnings, 'content: complete post passes all seven content rules (default category counted)', $this->codes( $decision ) );

		$decision = $this->validate( 'post', 'draft', 'publish', $valid, $author, $deleted );
		$ok(
			array( 'categories_required.too_few' ) === array_map( static fn ( $result ) => $result->message_code, $decision->blockers ),
			'content: the same post with only the default category is blocked by default',
			$this->codes( $decision )
		);

		$empty = array(
			'title'     => Field::proposed( '' ),
			'content'   => Field::proposed( "<!-- wp:paragraph -->\n<p>&nbsp;</p>\n<!-- /wp:paragraph -->" ),
			'excerpt'   => Field::proposed( '' ),
			'author_id' => Field::proposed( $deleted ),
			'category'  => array(),
			'post_tag'  => array(),
		);
		$decision = $this->validate( 'post', 'draft', 'publish', $empty, $author, $deleted );
		$ok( ! $decision->allow && 7 === count( $decision->blockers ), 'content: empty post with a deleted author is blocked by all seven rules', $this->codes( $decision ) );
		$ok( $this->has( $decision->blockers, 'categories_required.too_few' ) && $this->has( $decision->blockers, 'author_required.invalid' ), 'content: no category (WordPress would assign the default) and deleted author are reported', $this->codes( $decision ) );

		$decision = $this->validate( 'post', 'draft', 'draft', $empty, $author, $deleted );
		$ok( $decision->allow && array() === $decision->results, 'content: saving the same empty post as a draft is unaffected', $this->codes( $decision ) );

		$decision = $this->validate( 'post', 'publish', 'publish', $empty, $author, $deleted );
		$ok( $decision->allow && array() === $decision->results, 'content: editing an already-published post is unaffected', $this->codes( $decision ) );

		$decision = $this->validate( 'page', 'draft', 'publish', $valid, $author, $deleted, array( 'page' ) );
		$ok(
			$this->outcome( $decision, 'categories_required' ) === 'not_applicable' && $this->outcome( $decision, 'tags_required' ) === 'not_applicable',
			'content: categories and tags rules do not apply to pages',
			$this->codes( $decision )
		);

		$large   = str_repeat( "<!-- wp:paragraph -->\n<p>Lorem ipsum dolor sit amet, consectetur adipiscing elit.</p>\n<!-- /wp:paragraph -->\n", 12500 );
		$started = hrtime( true );
		$decision = $this->validate( 'post', 'draft', 'publish', array( 'content' => Field::proposed( $large ) ) + $valid, $author, $deleted );
		$elapsed = ( hrtime( true ) - $started ) / 1e6;
		$words   = null;
		foreach ( $decision->results as $result ) {
			if ( 'content_min_words' === $result->rule_id ) {
				$words = $result->details['actual'] ?? null;
			}
		}
		( $this->diag )( sprintf( 'seven content rules on %.1f MB / 100,000-word content: %.1f ms', strlen( $large ) / 1048576, $elapsed ) );
		$ok( 100000 === $words, 'content: 100,000-word post counted exactly', (string) $words );
	}

	/**
	 * Validate a context built from real site facts with all content rules blocking.
	 *
	 * @param string               $post_type Post type.
	 * @param string               $previous  Previous status.
	 * @param string               $requested Requested status.
	 * @param array<string, mixed> $values    Field values; category/post_tag are term ID lists.
	 * @param int                  $author    Existing user ID.
	 * @param int                  $deleted   Nonexistent user ID.
	 * @param string[]             $enabled   Enabled post types.
	 * @param bool                 $count_default Whether the default category counts.
	 */
	private function validate( string $post_type, string $previous, string $requested, array $values, int $author, int $deleted, array $enabled = array( 'post' ), bool $count_default = false ): ValidationDecision {
		$this->settings = array(
			'schema_version'        => 1,
			'enabled_post_types'    => $enabled,
			'global_mode'           => 'normal',
			'unknown_policy'        => 'warn',
			'uninstall_delete_data' => false,
			'rules'                 => array_fill_keys(
				self::RULES,
				array(
					'action'     => 'block',
					'parameters' => array(),
				)
			),
		);
		$this->settings['rules']['content_min_words']['parameters']   = array( 'min_words' => 300 );
		$this->settings['rules']['categories_required']['parameters'] = array( 'count_default_category' => $count_default );

		$terms = array();
		foreach ( $this->facts->taxonomies( $post_type ) as $taxonomy ) {
			$terms[ $taxonomy ] = isset( $values[ $taxonomy ] ) ? Field::proposed( $values[ $taxonomy ] ) : Field::stored( array() );
		}

		$context = new ValidationContext(
			post_type: $post_type,
			previous_status: $previous,
			requested_status: $requested,
			source: Source::PREVIEW,
			correlation_id: 'content-' . bin2hex( random_bytes( 6 ) ),
			title: $values['title'],
			content: $values['content'],
			excerpt: $values['excerpt'],
			author_id: $values['author_id'],
			terms: $terms,
			supports: $this->facts->supports( $post_type ),
			default_category_id: $this->facts->default_category_id( $post_type ),
			users: array(
				$author  => $this->facts->is_valid_user( $author ),
				$deleted => $this->facts->is_valid_user( $deleted ),
			),
		);

		return Engine::validate( $context );
	}

	/**
	 * Outcome value of one rule in a decision, or ''.
	 *
	 * @param ValidationDecision $decision Decision.
	 * @param string             $rule_id  Rule ID.
	 */
	private function outcome( ValidationDecision $decision, string $rule_id ): string {
		foreach ( $decision->results as $result ) {
			if ( $rule_id === $result->rule_id ) {
				return $result->outcome->value;
			}
		}

		return '';
	}

	/**
	 * Whether a result list contains a message code.
	 *
	 * @param array<int, \PublishGuard\Domain\RuleResult> $results Results.
	 * @param string                                       $code    Message code.
	 */
	private function has( array $results, string $code ): bool {
		foreach ( $results as $result ) {
			if ( $code === $result->message_code ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Message codes of a decision, for failure output.
	 *
	 * @param ValidationDecision $decision Decision.
	 */
	private function codes( ValidationDecision $decision ): string {
		$line = static fn ( array $results ): string => implode( ', ', array_map( static fn ( $result ): string => $result->message_code, $results ) );

		return sprintf( 'allow=%s blockers=[%s] warnings=[%s] all=[%s]', $decision->allow ? 'yes' : 'no', $line( $decision->blockers ), $line( $decision->warnings ), $line( $decision->results ) );
	}
}
