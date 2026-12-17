<?php
/**
 * Builds validation contexts from WordPress save paths.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Publishing;

use PublishGuard\Context\SiteFacts;
use PublishGuard\Domain\Field;
use PublishGuard\Domain\Identifier;
use PublishGuard\Domain\Source;
use PublishGuard\Domain\ValidationContext;
use PublishGuard\Media\AttachmentFactsResolver;
use PublishGuard\Media\WordPressAttachmentStore;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the effective proposed post state for one save, mirroring how core
 * will apply it (verified against WordPress 7.2 source):
 *
 * - REST (`rest_pre_insert_{type}`): fields present in the prepared post or
 *   request are proposed; terms and featured_media come from the request
 *   because the controller applies them only after wp_insert_post(); anything
 *   absent is the saved value (update) or core's default (create).
 * - Core (`wp_insert_post_data`): `$data` holds the effective fields (core and
 *   wp_update_post() already merged saved values); categories, tags_input,
 *   tax_input and _thumbnail_id from `$postarr` are applied as core will,
 *   including the capability check on tax_input and the default category.
 * - Stored (`publish_future_post`): everything from the database.
 *
 * Reads only; never writes.
 */
final class ContextFactory {

	/**
	 * Site facts.
	 *
	 * @var SiteFacts
	 */
	private SiteFacts $facts;

	/**
	 * Attachment facts resolver (cached per request).
	 *
	 * @var AttachmentFactsResolver
	 */
	private AttachmentFactsResolver $attachments;

	/**
	 * Correlation ID shared by contexts built in this request.
	 *
	 * @var string
	 */
	private string $correlation_id;

	/**
	 * Constructor.
	 *
	 * @param SiteFacts|null               $facts       Site facts.
	 * @param AttachmentFactsResolver|null $attachments Attachment facts resolver.
	 */
	public function __construct( ?SiteFacts $facts = null, ?AttachmentFactsResolver $attachments = null ) {
		$this->facts          = $facts ?? new SiteFacts();
		$this->attachments    = $attachments ?? new AttachmentFactsResolver( new WordPressAttachmentStore() );
		$this->correlation_id = 'pg' . bin2hex( random_bytes( 8 ) );
	}

	/**
	 * Context for a REST create or update.
	 *
	 * @param \stdClass        $prepared  Prepared post from prepare_item_for_database().
	 * @param \WP_REST_Request $request   Request.
	 * @param string           $post_type Post type of the controller.
	 * @param Source           $source    Source to report (preview requests reuse this path).
	 */
	public function from_rest( \stdClass $prepared, \WP_REST_Request $request, string $post_type, Source $source = Source::REST ): ValidationContext {
		$post_id  = isset( $prepared->ID ) ? (int) $prepared->ID : 0;
		$existing = $post_id > 0 ? get_post( $post_id ) : null;
		$existing = $existing instanceof \WP_Post ? $existing : null;

		$previous  = null !== $existing ? $existing->post_status : 'new';
		$requested = isset( $prepared->post_status ) && is_string( $prepared->post_status ) && '' !== $prepared->post_status
			? $prepared->post_status
			: ( $existing ? $existing->post_status : 'draft' );

		$field = static function ( string $name ) use ( $prepared, $existing ): Field {
			if ( isset( $prepared->{$name} ) ) {
				return Field::proposed( (string) $prepared->{$name} );
			}
			return Field::stored( null !== $existing ? (string) $existing->{$name} : '' );
		};

		$author = isset( $prepared->post_author )
			? Field::proposed( (int) $prepared->post_author )
			: Field::stored( null !== $existing ? (int) $existing->post_author : get_current_user_id() );

		if ( isset( $request['featured_media'] ) ) {
			$featured = Field::proposed( max( 0, (int) $request['featured_media'] ) );
		} else {
			$featured = Field::stored( null !== $existing ? (int) get_post_thumbnail_id( $existing ) : 0 );
		}

		$terms           = array();
		$explicit_cats   = false;
		$rest_taxonomies = array();
		foreach ( get_object_taxonomies( $post_type, 'objects' ) as $taxonomy ) {
			if ( ! empty( $taxonomy->show_in_rest ) ) {
				$rest_taxonomies[ $taxonomy->name ] = ! empty( $taxonomy->rest_base ) ? $taxonomy->rest_base : $taxonomy->name;
			}
		}

		foreach ( $this->facts->taxonomies( $post_type ) as $taxonomy ) {
			$base = $rest_taxonomies[ $taxonomy ] ?? null;
			if ( null !== $base && isset( $request[ $base ] ) ) {
				$terms[ $taxonomy ] = Field::proposed( self::term_list( (array) $request[ $base ], $taxonomy ) );
				$explicit_cats      = $explicit_cats || 'category' === $taxonomy;
			} else {
				$terms[ $taxonomy ] = Field::stored( null !== $existing ? self::stored_terms( $existing->ID, $taxonomy ) : array() );
			}
		}

		// The default category is always identified (the rule does not count it).
		// An empty list gets it from wp_insert_post(), unless the request sent an
		// explicit list, which the REST terms handler applies afterwards.
		$default_category = $this->facts->default_category_id( $post_type );

		return $this->build(
			$post_type,
			$previous,
			$requested,
			$source,
			$existing ? $existing->ID : null,
			array(
				'title'     => $field( 'post_title' ),
				'content'   => $field( 'post_content' ),
				'excerpt'   => $field( 'post_excerpt' ),
				'author_id' => $author,
				'featured'  => $featured,
				'terms'     => $terms,
				'default'   => $default_category,
				'implicit'  => ! $explicit_cats,
			)
		);
	}

	/**
	 * Context for wp_insert_post_data (classic editor, Quick/Bulk Edit,
	 * programmatic wp_insert_post()/wp_update_post(), XML-RPC, WP-CLI).
	 *
	 * @param array<string, mixed> $data    Slashed post data about to be saved.
	 * @param array<string, mixed> $postarr Slashed, sanitized arguments.
	 * @param Source               $source  Source to report.
	 */
	public function from_insert_data( array $data, array $postarr, Source $source ): ValidationContext {
		$data      = wp_unslash( $data );
		$postarr   = wp_unslash( $postarr );
		$post_type = (string) ( $data['post_type'] ?? 'post' );
		$post_id   = (int) ( $postarr['ID'] ?? 0 );
		$update    = $post_id > 0;
		$previous  = $update ? (string) get_post_field( 'post_status', $post_id, 'raw' ) : 'new';
		$previous  = '' === $previous ? 'new' : $previous;

		if ( isset( $postarr['_thumbnail_id'] ) ) {
			$thumbnail = (int) $postarr['_thumbnail_id'];
			$featured  = Field::proposed( $thumbnail > 0 ? $thumbnail : 0 );
		} else {
			$featured = Field::stored( $update ? (int) get_post_meta( $post_id, '_thumbnail_id', true ) : 0 );
		}

		$terms            = array();
		$default_category = $this->facts->default_category_id( $post_type );
		$implicit         = true;
		foreach ( $this->facts->taxonomies( $post_type ) as $taxonomy ) {
			$terms[ $taxonomy ] = $this->insert_terms( $taxonomy, $postarr, $update ? $post_id : 0, $implicit );
		}

		return $this->build(
			$post_type,
			$previous,
			(string) ( $data['post_status'] ?? 'draft' ),
			$source,
			$update ? $post_id : null,
			array(
				'title'     => Field::proposed( (string) ( $data['post_title'] ?? '' ) ),
				'content'   => Field::proposed( (string) ( $data['post_content'] ?? '' ) ),
				'excerpt'   => Field::proposed( (string) ( $data['post_excerpt'] ?? '' ) ),
				'author_id' => Field::proposed( (int) ( $data['post_author'] ?? 0 ) ),
				'featured'  => $featured,
				'terms'     => $terms,
				'default'   => $default_category,
				'implicit'  => $implicit,
			)
		);
	}

	/**
	 * Context for publishing a saved post as it is (scheduled publication).
	 *
	 * @param \WP_Post $post      Post.
	 * @param string   $requested Requested status.
	 * @param Source   $source    Source to report.
	 */
	public function from_stored( \WP_Post $post, string $requested, Source $source ): ValidationContext {
		$terms = array();
		foreach ( $this->facts->taxonomies( $post->post_type ) as $taxonomy ) {
			$terms[ $taxonomy ] = Field::stored( self::stored_terms( $post->ID, $taxonomy ) );
		}

		// wp_publish_post() adds the default category to any post type in the
		// category taxonomy that has none.
		$default = isset( $terms['category'] ) ? $this->facts->default_category_id( 'post' ) : 0;

		return $this->build(
			$post->post_type,
			$post->post_status,
			$requested,
			$source,
			$post->ID,
			array(
				'title'     => Field::stored( (string) $post->post_title ),
				'content'   => Field::stored( (string) $post->post_content ),
				'excerpt'   => Field::stored( (string) $post->post_excerpt ),
				'author_id' => Field::stored( (int) $post->post_author ),
				'featured'  => Field::stored( (int) get_post_thumbnail_id( $post ) ),
				'terms'     => $terms,
				'default'   => $default,
			)
		);
	}

	/**
	 * Assemble the context with supports, attachment and user facts.
	 *
	 * @param string               $post_type Post type.
	 * @param string               $previous  Previous status.
	 * @param string               $requested Requested status.
	 * @param Source               $source    Source.
	 * @param int|null             $post_id   Post ID.
	 * @param array<string, mixed> $fields    Resolved fields.
	 */
	private function build( string $post_type, string $previous, string $requested, Source $source, ?int $post_id, array $fields ): ValidationContext {
		$supports = $this->facts->supports( $post_type );
		if ( ! current_theme_supports( 'post-thumbnails', $post_type ) ) {
			// Core ignores _thumbnail_id and hides the box without theme support.
			$supports = array_values( array_diff( $supports, array( 'thumbnail' ) ) );
		}

		$attachments = array();
		$featured_id = (int) $fields['featured']->value;
		if ( $featured_id > 0 ) {
			$attachments[ $featured_id ] = $this->attachments->resolve( $featured_id );
		}

		$users     = array();
		$author_id = (int) $fields['author_id']->value;
		if ( $author_id > 0 ) {
			$users[ $author_id ] = $this->facts->is_valid_user( $author_id );
		}

		return new ValidationContext(
			post_type: self::key( $post_type, 'post' ),
			previous_status: self::key( $previous, 'new' ),
			requested_status: self::key( $requested, 'draft' ),
			source: $source,
			correlation_id: $this->correlation_id,
			post_id: null !== $post_id && $post_id > 0 ? $post_id : null,
			actor_id: max( 0, get_current_user_id() ),
			title: $fields['title'],
			content: $fields['content'],
			excerpt: $fields['excerpt'],
			author_id: $fields['author_id'],
			featured_image_id: $fields['featured'],
			terms: $fields['terms'],
			supports: $supports,
			attachments: $attachments,
			default_category_id: (int) $fields['default'],
			default_category_implicit: (bool) ( $fields['implicit'] ?? true ),
			users: $users,
		);
	}

	/**
	 * Effective terms of one taxonomy for wp_insert_post(), as core applies them.
	 *
	 * @param string               $taxonomy         Taxonomy.
	 * @param array<string, mixed> $postarr          Unslashed arguments.
	 * @param int                  $post_id          Post ID, 0 when new.
	 * @param bool                 $implicit         Set to false when an explicit category list replaces the default.
	 */
	private function insert_terms( string $taxonomy, array $postarr, int $post_id, bool &$implicit ): Field {
		$tax_object = get_taxonomy( $taxonomy );
		$can_assign = $tax_object instanceof \WP_Taxonomy && current_user_can( $tax_object->cap->assign_terms );
		$tax_input  = $postarr['tax_input'][ $taxonomy ] ?? null;

		// tax_input is applied last and only when the user may assign terms.
		if ( null !== $tax_input && $can_assign ) {
			if ( 'category' === $taxonomy ) {
				$implicit = false; // An explicit list replaces the default, even an empty one.
			}
			return Field::proposed( self::term_list( is_array( $tax_input ) ? $tax_input : self::split_names( (string) $tax_input ), $taxonomy ) );
		}

		if ( 'category' === $taxonomy ) {
			if ( ! empty( $postarr['post_category'] ) && is_array( $postarr['post_category'] ) ) {
				// A non-empty list replaces the default even if none of its IDs exist
				// (wp_set_post_categories() then stores no category at all).
				$implicit = false;
				return Field::proposed( self::term_list( $postarr['post_category'], $taxonomy ) );
			}
			if ( $post_id > 0 && ! isset( $postarr['post_category'] ) ) {
				return Field::stored( self::stored_terms( $post_id, $taxonomy ) );
			}
			return Field::proposed( array() ); // Core stores the default category for posts.
		}

		if ( 'post_tag' === $taxonomy && isset( $postarr['tags_input'] ) ) {
			$tags = $postarr['tags_input'];
			return Field::proposed( self::term_list( is_array( $tags ) ? $tags : self::split_names( (string) $tags ), $taxonomy ) );
		}

		return Field::stored( $post_id > 0 ? self::stored_terms( $post_id, $taxonomy ) : array() );
	}

	/**
	 * Saved term IDs of a post.
	 *
	 * @param int    $post_id  Post ID.
	 * @param string $taxonomy Taxonomy.
	 * @return int[]
	 */
	private static function stored_terms( int $post_id, string $taxonomy ): array {
		$ids = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );

		return is_array( $ids ) ? self::term_list( $ids, $taxonomy ) : array();
	}

	/**
	 * Normalize submitted terms the way core will store them, so a rule never
	 * counts a term that core is about to drop:
	 * - hierarchical taxonomies (categories): every value goes through intval(),
	 *   as in wp_set_post_terms(); 0 and names are dropped;
	 * - other taxonomies (tags): integers are IDs; strings are names, which
	 *   become the ID of an existing term or stay a name core will create.
	 * IDs that do not exist in the taxonomy are dropped, as wp_set_object_terms() does.
	 *
	 * @param array<int|string, mixed> $terms    Submitted terms.
	 * @param string                   $taxonomy Taxonomy.
	 * @return array<int, int|string>
	 */
	private static function term_list( array $terms, string $taxonomy ): array {
		$hierarchical = is_taxonomy_hierarchical( $taxonomy );
		$list         = array();
		foreach ( $terms as $term ) {
			if ( $hierarchical || is_int( $term ) ) {
				$id = is_scalar( $term ) ? (int) $term : 0;
				if ( $id > 0 ) {
					$list[] = $id;
				}
				continue;
			}

			if ( ! is_string( $term ) || '' === trim( $term ) ) {
				continue;
			}

			// At most 200 bytes, cut on a character boundary.
			$name   = function_exists( 'mb_strcut' ) ? mb_strcut( trim( $term ), 0, 200, 'UTF-8' ) : substr( trim( $term ), 0, 200 );
			$exists = term_exists( $name, $taxonomy );
			$list[] = is_array( $exists ) ? (int) $exists['term_id'] : $name;
		}

		$list = array_values( array_unique( $list, SORT_REGULAR ) );
		$ids  = array_values( array_filter( $list, 'is_int' ) );
		if ( array() === $ids ) {
			return $list;
		}

		$existing = array();
		foreach ( array_chunk( $ids, 500 ) as $chunk ) {
			$found = get_terms(
				array(
					'taxonomy'               => $taxonomy,
					'include'                => $chunk,
					'fields'                 => 'ids',
					'hide_empty'             => false,
					'update_term_meta_cache' => false,
				)
			);
			foreach ( is_array( $found ) ? $found : array() as $id ) {
				$existing[ (int) $id ] = true;
			}
		}

		return array_values( array_filter( $list, static fn ( $term ): bool => ! is_int( $term ) || isset( $existing[ $term ] ) ) );
	}

	/**
	 * Split a comma-separated list of term names (tags_input / tax_input string).
	 *
	 * @param string $names Names.
	 * @return string[]
	 */
	private static function split_names( string $names ): array {
		$comma = _x( ',', 'tag delimiter' ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- core's own delimiter string, as in taxonomy_meta_box_sanitize_cb_input().
		if ( ',' !== $comma ) {
			$names = str_replace( $comma, ',', $names );
		}

		return array_map( 'trim', explode( ',', trim( $names, " \n\t\r\0\x0B," ) ) );
	}

	/**
	 * A WordPress key, or a fallback when the value is not one.
	 *
	 * @param string $value    Value.
	 * @param string $fallback Fallback.
	 */
	private static function key( string $value, string $fallback ): string {
		return Identifier::is_wp_key( $value ) ? $value : $fallback;
	}
}
