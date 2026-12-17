<?php
/**
 * Immutable description of the proposed post state being validated.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Everything a rule may look at, already resolved by a save-path adapter.
 *
 * The context describes the PROPOSED state, not the database: adapters merge
 * incoming values over saved ones and mark each field's provenance, so an
 * explicit clear in the request (PROPOSED '') is never confused with an
 * unchanged field (STORED) or a value that could not be resolved (UNKNOWN).
 *
 * Field value types when known:
 * - title, content, excerpt: string (raw, unrendered; rules never execute
 *   shortcodes or blocks)
 * - author_id, featured_image_id: int >= 0 (0 = none)
 * - terms[taxonomy]: list<int> of term IDs (may be empty)
 * - extras[key]: scalar or list of scalars
 *
 * Contract version 1. Construction validates everything and throws
 * \InvalidArgumentException on bad input, which is a bug in the adapter.
 */
final readonly class ValidationContext {

	public const CONTRACT_VERSION = 1;

	/**
	 * Constructor.
	 *
	 * @param string                      $post_type        Post type key.
	 * @param string                      $previous_status  Status before this save ('new' for a new post).
	 * @param string                      $requested_status Status the save would produce.
	 * @param Source                      $source           Save path or caller.
	 * @param string                      $correlation_id   Request correlation ID, 1–64 of [A-Za-z0-9_-].
	 * @param int|null                    $post_id          Post ID, null before insertion.
	 * @param int                         $actor_id         Acting user ID, 0 for system/cron.
	 * @param Field                       $title            Effective title.
	 * @param Field                       $content          Effective content.
	 * @param Field                       $excerpt          Effective explicit excerpt.
	 * @param Field                       $author_id        Effective author user ID.
	 * @param Field                       $featured_image_id Effective featured image ID.
	 * @param array<string, Field>        $terms            Term IDs (or names of terms to be created) for every taxonomy registered for the post
	 *                                                      type (Field::unknown() when unresolved). A taxonomy
	 *                                                      absent from this map does not apply to the post type.
	 * @param string[]                    $supports         post_type_supports() features.
	 * @param array<int, AttachmentFacts> $attachments      Facts keyed by attachment ID.
	 * @param array<string, Field>        $extras           Integration facts keyed by dotted key.
	 * @param int                         $default_category_id The site's default category: assigned when a post is saved
	 *                                                      with none (see $default_category_implicit) and not counted by
	 *                                                      the categories rule unless configured; 0 when none applies.
	 * @param array<int, bool>            $users            Whether each listed user ID is a valid author on this site
	 *                                                      (exists; on multisite, belongs to the site). Absent = unknown.
	 * @param bool                        $default_category_implicit Whether WordPress will store the default category
	 *                                                      when the category list is empty (true for ordinary saves).
	 *                                                      False when the save explicitly clears the categories so
	 *                                                      the post ends with none (REST `categories: []`,
	 *                                                      `tax_input['category'] = []`). Added in 0.7.0.
	 * @throws \InvalidArgumentException On invalid values.
	 */
	public function __construct(
		public string $post_type,
		public string $previous_status,
		public string $requested_status,
		public Source $source,
		public string $correlation_id,
		public ?int $post_id = null,
		public int $actor_id = 0,
		public Field $title = new Field(),
		public Field $content = new Field(),
		public Field $excerpt = new Field(),
		public Field $author_id = new Field(),
		public Field $featured_image_id = new Field(),
		public array $terms = array(),
		public array $supports = array(),
		public array $attachments = array(),
		public array $extras = array(),
		public int $default_category_id = 0,
		public array $users = array(),
		public bool $default_category_implicit = true,
	) {
		foreach ( array( $post_type, $previous_status, $requested_status ) as $key ) {
			self::check( Identifier::is_wp_key( $key ), 'Post type and statuses must be WordPress keys.' );
		}

		self::check( 1 === preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $correlation_id ), 'Invalid correlation ID.' );
		self::check( null === $post_id || $post_id > 0, 'Post ID must be positive or null.' );
		self::check( $actor_id >= 0, 'Actor ID cannot be negative.' );

		foreach ( array( $title, $content, $excerpt ) as $field ) {
			self::check( ! $field->is_known() || is_string( $field->value ), 'Title, content and excerpt must be strings.' );
		}

		foreach ( array( $author_id, $featured_image_id ) as $field ) {
			self::check( ! $field->is_known() || ( is_int( $field->value ) && $field->value >= 0 ), 'IDs must be non-negative integers.' );
		}

		foreach ( $terms as $taxonomy => $field ) {
			self::check( Identifier::is_wp_key( $taxonomy ) && $field instanceof Field, 'Terms must map taxonomy keys to fields.' );
			self::check( ! $field->is_known() || self::is_term_list( $field->value ), 'Terms must be lists of positive term IDs or new term names.' );
		}

		self::check( array_is_list( $supports ), 'Supports must be a list.' );
		foreach ( $supports as $feature ) {
			self::check( Identifier::is_wp_key( $feature ), 'Supported features must be keys.' );
		}

		foreach ( $attachments as $id => $facts ) {
			self::check( $facts instanceof AttachmentFacts && $facts->id === $id, 'Attachments must be AttachmentFacts keyed by their own ID.' );
		}

		self::check( $default_category_id >= 0, 'Default category ID cannot be negative.' );

		foreach ( $users as $user_id => $valid ) {
			self::check( is_int( $user_id ) && $user_id > 0 && is_bool( $valid ), 'Users must map positive user IDs to booleans.' );
		}

		foreach ( $extras as $key => $field ) {
			self::check( Identifier::is_dotted( $key ) && $field instanceof Field, 'Extras must map dotted keys to fields.' );
			self::check( ! $field->is_known() || self::is_extra_value( $field->value ), 'Extra values must be scalars or lists of scalars.' );
		}
	}

	/**
	 * Whether the post type supports a feature (title, editor, author, thumbnail, excerpt...).
	 *
	 * @param string $feature Feature key.
	 * @return bool
	 */
	public function supports( string $feature ): bool {
		return in_array( $feature, $this->supports, true );
	}

	/**
	 * Term IDs for a taxonomy; unknown when the taxonomy was not resolved.
	 *
	 * @param string $taxonomy Taxonomy key.
	 * @return Field
	 */
	public function terms_for( string $taxonomy ): Field {
		return $this->terms[ $taxonomy ] ?? Field::unknown();
	}

	/**
	 * Facts for an attachment, or null when none were resolved.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return AttachmentFacts|null
	 */
	public function attachment( int $attachment_id ): ?AttachmentFacts {
		return $this->attachments[ $attachment_id ] ?? null;
	}

	/**
	 * Whether a taxonomy applies to this post type.
	 *
	 * @param string $taxonomy Taxonomy key.
	 */
	public function has_taxonomy( string $taxonomy ): bool {
		return isset( $this->terms[ $taxonomy ] );
	}

	/**
	 * Whether a user is a valid author: true, false, or null when unknown.
	 *
	 * @param int $user_id User ID.
	 */
	public function is_valid_user( int $user_id ): ?bool {
		return $this->users[ $user_id ] ?? null;
	}

	/**
	 * An integration fact; unknown when absent.
	 *
	 * @param string $key Dotted key.
	 * @return Field
	 */
	public function extra( string $key ): Field {
		return $this->extras[ $key ] ?? Field::unknown();
	}

	/**
	 * Copy with one integration fact added or replaced. Core fields never change.
	 *
	 * @param string $key   Dotted key, namespaced by the integration (acme.seo_title).
	 * @param Field  $field Fact.
	 * @return self
	 */
	public function with_extra( string $key, Field $field ): self {
		$extras         = $this->extras;
		$extras[ $key ] = $field;

		return $this->copy( $extras );
	}

	/**
	 * Copy without integration facts, for comparing core fields.
	 *
	 * @return self
	 */
	public function without_extras(): self {
		return $this->copy( array() );
	}

	/**
	 * Whether the post would be public or scheduled after this save.
	 *
	 * @return bool
	 */
	public function is_transition_to_public(): bool {
		return in_array( $this->requested_status, array( 'publish', 'future' ), true )
			&& 'publish' !== $this->previous_status;
	}

	/**
	 * Copy with different extras.
	 *
	 * @param array<string, Field> $extras Extras.
	 * @return self
	 */
	private function copy( array $extras ): self {
		return new self(
			post_type: $this->post_type,
			previous_status: $this->previous_status,
			requested_status: $this->requested_status,
			source: $this->source,
			correlation_id: $this->correlation_id,
			post_id: $this->post_id,
			actor_id: $this->actor_id,
			title: $this->title,
			content: $this->content,
			excerpt: $this->excerpt,
			author_id: $this->author_id,
			featured_image_id: $this->featured_image_id,
			terms: $this->terms,
			supports: $this->supports,
			attachments: $this->attachments,
			extras: $extras,
			default_category_id: $this->default_category_id,
			users: $this->users,
			default_category_implicit: $this->default_category_implicit,
		);
	}

	/**
	 * Throw unless a condition holds.
	 *
	 * @param bool   $condition Condition.
	 * @param string $message   Error message.
	 * @return void
	 * @throws \InvalidArgumentException When the condition is false.
	 */
	private static function check( bool $condition, string $message ): void {
		if ( ! $condition ) {
			// Messages are fixed developer-facing literals from this class and are never output.
			throw new \InvalidArgumentException( $message ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	/**
	 * Whether a value is a list of positive term IDs or names of terms that
	 * WordPress will create on save (non-empty strings, at most 200 bytes).
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	private static function is_term_list( mixed $value ): bool {
		if ( ! is_array( $value ) || ! array_is_list( $value ) ) {
			return false;
		}

		foreach ( $value as $term ) {
			$valid = is_int( $term ) ? $term > 0 : is_string( $term ) && '' !== trim( $term ) && strlen( $term ) <= 200;
			if ( ! $valid ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Whether a value is a scalar or a list of scalars.
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	private static function is_extra_value( mixed $value ): bool {
		if ( is_scalar( $value ) ) {
			return true;
		}

		if ( ! is_array( $value ) || ! array_is_list( $value ) || count( $value ) > 100 ) {
			return false;
		}

		foreach ( $value as $item ) {
			if ( ! is_scalar( $item ) ) {
				return false;
			}
		}

		return true;
	}
}
