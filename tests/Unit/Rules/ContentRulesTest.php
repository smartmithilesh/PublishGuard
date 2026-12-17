<?php
/**
 * Unit tests for the content rules R06–R10.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Rules;

use PHPUnit\Framework\TestCase;
use PublishGuard\Domain\Field;
use PublishGuard\Domain\MessageCode;
use PublishGuard\Domain\Outcome;
use PublishGuard\Domain\Parameters;
use PublishGuard\Domain\RuleInterface;
use PublishGuard\Domain\RuleRegistry;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationContext;
use PublishGuard\Domain\Validator;
use PublishGuard\Rules\AuthorRule;
use PublishGuard\Rules\CategoriesRule;
use PublishGuard\Rules\ContentRule;
use PublishGuard\Rules\CoreRules;
use PublishGuard\Rules\ExcerptRule;
use PublishGuard\Rules\TagsRule;
use PublishGuard\Rules\TitleRule;
use PublishGuard\Rules\WordCountRule;
use PublishGuard\Tests\Unit\Support\Fixtures;

/**
 * @covers \PublishGuard\Rules\TextFieldCheck
 * @covers \PublishGuard\Rules\TitleRule
 * @covers \PublishGuard\Rules\ContentRule
 * @covers \PublishGuard\Rules\WordCountRule
 * @covers \PublishGuard\Rules\ExcerptRule
 * @covers \PublishGuard\Rules\AuthorRule
 * @covers \PublishGuard\Rules\TermCountCheck
 * @covers \PublishGuard\Rules\CategoriesRule
 * @covers \PublishGuard\Rules\TagsRule
 */
final class ContentRulesTest extends TestCase {

	private const UNCATEGORIZED = 1;

	/**
	 * A complete, valid post being published; override any argument.
	 *
	 * @param array<string, mixed> $args ValidationContext named arguments.
	 */
	private static function post( array $args = array() ): ValidationContext {
		return Fixtures::context(
			array_merge(
				array(
					'title'               => Field::proposed( 'A useful title' ),
					'content'             => Field::proposed( '<!-- wp:paragraph --><p>Five words of real content.</p><!-- /wp:paragraph -->' ),
					'excerpt'             => Field::proposed( 'A short summary.' ),
					'author_id'           => Field::stored( 3 ),
					'terms'               => array(
						'category'    => Field::proposed( array( 7 ) ),
						'post_tag'    => Field::proposed( array( 20, 21 ) ),
						'post_format' => Field::stored( array() ),
					),
					'supports'            => array( 'title', 'editor', 'author', 'thumbnail', 'excerpt' ),
					'default_category_id' => self::UNCATEGORIZED,
					'users'               => array( 3 => true ),
				),
				$args
			)
		);
	}

	/**
	 * Evaluate with stored parameters resolved as the validator does.
	 *
	 * @param array<string, mixed> $parameters Stored parameters.
	 */
	private static function evaluate( RuleInterface $rule, ValidationContext $context, array $parameters = array() ): RuleResult {
		$resolved = Parameters::resolve( $rule->parameters(), $parameters );
		self::assertSame( array(), $resolved['invalid'], 'Test parameters must be valid.' );

		return $rule->evaluate( $context, $resolved['values'] );
	}

	private static function assert_result( RuleResult $result, Outcome $outcome, string $code ): void {
		self::assertSame( $outcome, $result->outcome, $result->message_code . ': ' . $result->message );
		self::assertSame( $code, $result->message_code );
	}

	public function test_complete_post_passes_every_content_rule(): void {
		$rules = array( new TitleRule(), new ContentRule(), new ExcerptRule(), new AuthorRule(), new CategoriesRule(), new TagsRule() );
		foreach ( $rules as $rule ) {
			$this->assertSame( Outcome::PASS, self::evaluate( $rule, self::post() )->outcome, $rule->id() );
		}

		self::assert_result( self::evaluate( new WordCountRule(), self::post(), array( 'min_words' => 5 ) ), Outcome::PASS, 'content_min_words.ok' );
	}

	/* ----- R06 title ----- */

	/**
	 * @dataProvider provide_blank_titles
	 */
	public function test_r06_blank_title_fails( string $title ): void {
		self::assert_result( self::evaluate( new TitleRule(), self::post( array( 'title' => Field::proposed( $title ) ) ) ), Outcome::FAIL, 'title_required.missing' );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_blank_titles(): array {
		return array(
			'explicit empty' => array( '' ),
			'spaces'         => array( '   ' ),
			'nbsp entity'    => array( '&nbsp;' ),
			'empty markup'   => array( '<strong> </strong>' ),
			'zero-width'     => array( "\u{200B}" ),
		);
	}

	public function test_r06_title_with_markup_or_multibyte_text_passes(): void {
		foreach ( array( '<em>Breaking</em>', '速報', '0', '&amp;' ) as $title ) {
			self::assert_result( self::evaluate( new TitleRule(), self::post( array( 'title' => Field::stored( $title ) ) ) ), Outcome::PASS, 'title_required.ok' );
		}
	}

	/* ----- R06 content ----- */

	/**
	 * @dataProvider provide_blank_content
	 */
	public function test_r06_blank_content_fails( string $content ): void {
		self::assert_result( self::evaluate( new ContentRule(), self::post( array( 'content' => Field::proposed( $content ) ) ) ), Outcome::FAIL, 'content_required.missing' );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_blank_content(): array {
		return array(
			'explicit empty'        => array( '' ),
			'empty paragraph block' => array( "<!-- wp:paragraph -->\n<p></p>\n<!-- /wp:paragraph -->" ),
			'nbsp and breaks'       => array( '<p>&nbsp;<br></p>' ),
			'comment only'          => array( '<!-- todo -->' ),
		);
	}

	public function test_r06_image_only_content_is_content(): void {
		$content = '<!-- wp:image --><figure class="wp-block-image"><img src="a.jpg" alt=""/></figure><!-- /wp:image -->';

		self::assert_result( self::evaluate( new ContentRule(), self::post( array( 'content' => Field::proposed( $content ) ) ) ), Outcome::PASS, 'content_required.ok' );
	}

	/* ----- R07 word count ----- */

	/**
	 * Inclusive: exactly the minimum passes, one fewer fails.
	 *
	 * @dataProvider provide_word_thresholds
	 */
	public function test_r07_threshold( int $words, Outcome $expected ): void {
		$content = '<p>' . implode( ' ', array_fill( 0, $words, 'word' ) ) . '</p>';
		$result  = self::evaluate( new WordCountRule(), self::post( array( 'content' => Field::proposed( $content ) ) ), array( 'min_words' => 300 ) );

		$this->assertSame( $expected, $result->outcome );
		$this->assertSame( 300, $result->details['expected'] );
		$this->assertSame( $words, $result->details['actual'] );
	}

	/**
	 * @return array<string, array{int, Outcome}>
	 */
	public static function provide_word_thresholds(): array {
		return array(
			'one below' => array( 299, Outcome::FAIL ),
			'exact'     => array( 300, Outcome::PASS ),
			'one above' => array( 301, Outcome::PASS ),
		);
	}

	public function test_r07_multibyte_counts_and_messages(): void {
		$chinese = self::evaluate( new WordCountRule(), self::post( array( 'content' => Field::proposed( '<p>你好世界</p>' ) ) ), array( 'min_words' => 4 ) );
		self::assert_result( $chinese, Outcome::PASS, 'content_min_words.ok' );

		$hindi = self::evaluate( new WordCountRule(), self::post( array( 'content' => Field::proposed( '<p>नमस्ते दुनिया</p>' ) ) ), array( 'min_words' => 3 ) );
		self::assert_result( $hindi, Outcome::FAIL, 'content_min_words.too_short' );
		$this->assertSame( 'The content has 2 words. Write at least 3 words.', $hindi->message );

		$one = self::evaluate( new WordCountRule(), self::post( array( 'content' => Field::proposed( 'Hi' ) ) ), array( 'min_words' => 2 ) );
		$this->assertSame( 'The content has 1 word. Write at least 2 words.', $one->message );

		$empty = self::evaluate( new WordCountRule(), self::post( array( 'content' => Field::proposed( '' ) ) ), array( 'min_words' => 1 ) );
		self::assert_result( $empty, Outcome::FAIL, 'content_min_words.too_short' );
	}

	public function test_r07_parameter_range_is_validated(): void {
		$specs = ( new WordCountRule() )->parameters();

		foreach ( array( 0, -1, 100001, '300', 3.5, true ) as $invalid ) {
			$this->assertSame( array( 'min_words' ), Parameters::resolve( $specs, array( 'min_words' => $invalid ) )['invalid'], var_export( $invalid, true ) );
		}
		foreach ( array( 1, 300, 100000 ) as $valid ) {
			$this->assertSame( array(), Parameters::resolve( $specs, array( 'min_words' => $valid ) )['invalid'] );
		}
	}

	/* ----- R08 categories and tags ----- */

	public function test_r08_default_category_does_not_count_by_default(): void {
		$rule = new CategoriesRule();

		$only_default = self::evaluate( $rule, self::post( array( 'terms' => array( 'category' => Field::proposed( array( self::UNCATEGORIZED ) ) ) ) ) );
		self::assert_result( $only_default, Outcome::FAIL, 'categories_required.too_few' );
		$this->assertSame( 0, $only_default->details['actual'] );
		$this->assertStringContainsString( 'other than the default category', $only_default->message );

		$counted = self::evaluate( $rule, self::post( array( 'terms' => array( 'category' => Field::proposed( array( self::UNCATEGORIZED ) ) ) ) ), array( 'count_default_category' => true ) );
		self::assert_result( $counted, Outcome::PASS, 'categories_required.ok' );

		$with_real = self::evaluate( $rule, self::post( array( 'terms' => array( 'category' => Field::proposed( array( self::UNCATEGORIZED, 7 ) ) ) ) ) );
		self::assert_result( $with_real, Outcome::PASS, 'categories_required.ok' );
		$this->assertSame( 1, $with_real->details['actual'] );
	}

	public function test_r08_empty_categories_get_the_default_only_where_wordpress_assigns_it(): void {
		$rule  = new CategoriesRule();
		$empty = array( 'category' => Field::proposed( array() ) );

		$post = self::evaluate( $rule, self::post( array( 'terms' => $empty ) ) );
		self::assert_result( $post, Outcome::FAIL, 'categories_required.too_few' );
		$this->assertStringContainsString( 'other than the default category', $post->message, 'WordPress would store Uncategorized.' );

		self::assert_result(
			self::evaluate( $rule, self::post( array( 'terms' => $empty ) ), array( 'count_default_category' => true ) ),
			Outcome::PASS,
			'categories_required.ok'
		);

		$no_default = self::evaluate( $rule, self::post( array( 'terms' => $empty, 'default_category_id' => 0 ) ), array( 'count_default_category' => true ) );
		self::assert_result( $no_default, Outcome::FAIL, 'categories_required.too_few' );
		$this->assertSame( 'Choose at least 1 category.', $no_default->message );
	}

	public function test_r08_explicit_category_clear_gets_no_implicit_default(): void {
		// REST `categories: []` leaves the post with no category at all, so even
		// a configuration that counts the default category must fail.
		$cleared = self::post(
			array(
				'terms'                     => array( 'category' => Field::proposed( array() ) ),
				'default_category_implicit' => false,
			)
		);
		self::assert_result( self::evaluate( new CategoriesRule(), $cleared, array( 'count_default_category' => true ) ), Outcome::FAIL, 'categories_required.too_few' );

		// An ordinary empty selection gets the default category from WordPress.
		$implicit = self::post( array( 'terms' => array( 'category' => Field::proposed( array() ) ) ) );
		self::assert_result( self::evaluate( new CategoriesRule(), $implicit, array( 'count_default_category' => true ) ), Outcome::PASS, 'categories_required.ok' );

		// A saved post whose only category is the default: identified, not counted.
		$saved_default = self::post( array( 'terms' => array( 'category' => Field::stored( array( self::UNCATEGORIZED ) ) ) ) );
		self::assert_result( self::evaluate( new CategoriesRule(), $saved_default ), Outcome::FAIL, 'categories_required.too_few' );
	}

	public function test_r08_explicit_empty_terms_are_not_replaced_by_saved_terms(): void {
		// The adapter reports the request's explicit clear as proposed []; the
		// rule must count that, whatever was saved before.
		$cleared = self::post( array( 'terms' => array( 'post_tag' => Field::proposed( array() ) ) ) );

		$result = self::evaluate( new TagsRule(), $cleared );
		self::assert_result( $result, Outcome::FAIL, 'tags_required.too_few' );
		$this->assertSame( 'Add at least 1 tag.', $result->message );
	}

	public function test_r08_thresholds_duplicates_and_applicability(): void {
		$tags = new TagsRule();

		self::assert_result( self::evaluate( $tags, self::post(), array( 'min_count' => 2 ) ), Outcome::PASS, 'tags_required.ok' );
		$short = self::evaluate( $tags, self::post(), array( 'min_count' => 3 ) );
		self::assert_result( $short, Outcome::FAIL, 'tags_required.too_few' );
		$this->assertSame( 'Add at least 3 tags.', $short->message );

		$duplicates = self::post( array( 'terms' => array( 'post_tag' => Field::proposed( array( 20, 20 ) ) ) ) );
		self::assert_result( self::evaluate( $tags, $duplicates, array( 'min_count' => 2 ) ), Outcome::FAIL, 'tags_required.too_few' );

		// Names of tags the same request creates count like existing term IDs.
		$new_names = self::post( array( 'terms' => array( 'post_tag' => Field::proposed( array( 20, 'launch notes', 'launch notes' ) ) ) ) );
		self::assert_result( self::evaluate( $tags, $new_names, array( 'min_count' => 2 ) ), Outcome::PASS, 'tags_required.ok' );
		self::assert_result( self::evaluate( $tags, $new_names, array( 'min_count' => 3 ) ), Outcome::FAIL, 'tags_required.too_few' );

		$page = self::post(
			array(
				'post_type'           => 'page',
				'terms'               => array(),
				'default_category_id' => 0,
			)
		);
		self::assert_result( self::evaluate( $tags, $page ), Outcome::NOT_APPLICABLE, 'tags_required.taxonomy_not_applicable' );
		self::assert_result( self::evaluate( new CategoriesRule(), $page ), Outcome::NOT_APPLICABLE, 'categories_required.taxonomy_not_applicable' );

		$unknown = self::post( array( 'terms' => array( 'category' => Field::unknown() ) ) );
		self::assert_result( self::evaluate( new CategoriesRule(), $unknown ), Outcome::NOT_EVALUATED, 'categories_required.unknown' );
	}

	/* ----- R09 excerpt ----- */

	public function test_r09_excerpt(): void {
		$rule = new ExcerptRule();

		self::assert_result( self::evaluate( $rule, self::post( array( 'excerpt' => Field::proposed( '' ) ) ) ), Outcome::FAIL, 'excerpt_required.missing' );
		self::assert_result( self::evaluate( $rule, self::post( array( 'excerpt' => Field::stored( " \u{00A0} " ) ) ) ), Outcome::FAIL, 'excerpt_required.missing' );
		self::assert_result( self::evaluate( $rule, self::post( array( 'excerpt' => Field::stored( 'Résumé' ) ) ) ), Outcome::PASS, 'excerpt_required.ok' );
	}

	/* ----- R10 author ----- */

	public function test_r10_author(): void {
		$rule = new AuthorRule();

		$deleted = self::evaluate( $rule, self::post( array( 'users' => array( 3 => false ) ) ) );
		self::assert_result( $deleted, Outcome::FAIL, 'author_required.invalid' );
		$this->assertSame( 3, $deleted->details['actual'] );

		self::assert_result( self::evaluate( $rule, self::post( array( 'author_id' => Field::proposed( 0 ) ) ) ), Outcome::FAIL, 'author_required.missing' );
		self::assert_result( self::evaluate( $rule, self::post( array( 'users' => array() ) ) ), Outcome::NOT_EVALUATED, 'author_required.author_unknown' );
		self::assert_result( self::evaluate( $rule, self::post( array( 'author_id' => Field::unknown() ) ) ), Outcome::NOT_EVALUATED, 'author_required.unknown' );
	}

	/* ----- Shared: unsupported features, unknown and unreadable values ----- */

	public function test_unsupported_post_type_features_are_not_applicable(): void {
		$bare = self::post( array( 'supports' => array() ) );

		self::assert_result( self::evaluate( new TitleRule(), $bare ), Outcome::NOT_APPLICABLE, 'title_required.no_title_support' );
		self::assert_result( self::evaluate( new ContentRule(), $bare ), Outcome::NOT_APPLICABLE, 'content_required.no_editor_support' );
		self::assert_result( self::evaluate( new WordCountRule(), $bare ), Outcome::NOT_APPLICABLE, 'content_min_words.no_editor_support' );
		self::assert_result( self::evaluate( new ExcerptRule(), $bare ), Outcome::NOT_APPLICABLE, 'excerpt_required.no_excerpt_support' );
		self::assert_result( self::evaluate( new AuthorRule(), $bare ), Outcome::NOT_APPLICABLE, 'author_required.no_author_support' );
	}

	public function test_unknown_and_unreadable_text_is_not_evaluated(): void {
		$unknown = self::post(
			array(
				'title'   => Field::unknown(),
				'content' => Field::unknown(),
				'excerpt' => Field::unknown(),
			)
		);
		self::assert_result( self::evaluate( new TitleRule(), $unknown ), Outcome::NOT_EVALUATED, 'title_required.unknown' );
		self::assert_result( self::evaluate( new ContentRule(), $unknown ), Outcome::NOT_EVALUATED, 'content_required.unknown' );
		self::assert_result( self::evaluate( new WordCountRule(), $unknown ), Outcome::NOT_EVALUATED, 'content_min_words.unknown' );
		self::assert_result( self::evaluate( new ExcerptRule(), $unknown ), Outcome::NOT_EVALUATED, 'excerpt_required.unknown' );

		$broken = self::post(
			array(
				'title'   => Field::proposed( "\xC3\x28" ),
				'content' => Field::proposed( "\xFF" ),
				'excerpt' => Field::proposed( "\xE2\x82" ),
			)
		);
		self::assert_result( self::evaluate( new TitleRule(), $broken ), Outcome::NOT_EVALUATED, 'title_required.unreadable' );
		self::assert_result( self::evaluate( new ContentRule(), $broken ), Outcome::NOT_EVALUATED, 'content_required.unreadable' );
		self::assert_result( self::evaluate( new WordCountRule(), $broken ), Outcome::NOT_EVALUATED, 'content_min_words.unreadable' );
		self::assert_result( self::evaluate( new ExcerptRule(), $broken ), Outcome::NOT_EVALUATED, 'excerpt_required.unreadable' );
	}

	/* ----- Through the validator ----- */

	/**
	 * Every content rule enabled as a blocker, on an empty post.
	 *
	 * @return array<string, mixed>
	 */
	private static function blocking_settings(): array {
		$ids = array( 'title_required', 'content_required', 'content_min_words', 'categories_required', 'tags_required', 'excerpt_required', 'author_required' );

		return Fixtures::settings( array_fill_keys( $ids, 'block' ) );
	}

	private static function empty_post( string $previous, string $requested ): ValidationContext {
		return self::post(
			array(
				'previous_status'  => $previous,
				'requested_status' => $requested,
				'title'            => Field::proposed( '' ),
				'content'          => Field::proposed( '' ),
				'excerpt'          => Field::proposed( '' ),
				'author_id'        => Field::proposed( 0 ),
				'terms'            => array(
					'category' => Field::proposed( array() ),
					'post_tag' => Field::proposed( array() ),
				),
			)
		);
	}

	private static function validator(): Validator {
		$registry = new RuleRegistry();
		foreach ( CoreRules::all() as $rule ) {
			$registry->register( $rule );
		}
		$registry->lock();

		return new Validator( $registry );
	}

	public function test_empty_post_is_blocked_by_every_content_rule_when_published(): void {
		$decision = self::validator()->validate( self::empty_post( 'draft', 'publish' ), self::blocking_settings() );

		$this->assertFalse( $decision->allow );
		$this->assertCount( 7, $decision->blockers );
		$this->assertSame( array(), $decision->warnings );
	}

	/**
	 * @dataProvider provide_unchecked_saves
	 */
	public function test_drafts_and_other_saves_are_unaffected( string $previous, string $requested ): void {
		$decision = self::validator()->validate( self::empty_post( $previous, $requested ), self::blocking_settings() );

		$this->assertTrue( $decision->allow );
		$this->assertFalse( $decision->applicable );
		$this->assertSame( MessageCode::SKIP_TRANSITION, $decision->skip_reason );
		$this->assertSame( array(), $decision->results );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function provide_unchecked_saves(): array {
		return array(
			'new draft'           => array( 'new', 'draft' ),
			'draft to draft'      => array( 'draft', 'draft' ),
			'draft to pending'    => array( 'draft', 'pending' ),
			'draft to private'    => array( 'draft', 'private' ),
			'published edit'      => array( 'publish', 'publish' ),
			'unpublish to draft'  => array( 'publish', 'draft' ),
			'trash'               => array( 'draft', 'trash' ),
		);
	}

	public function test_scheduling_is_checked(): void {
		$this->assertFalse( self::validator()->validate( self::empty_post( 'draft', 'future' ), self::blocking_settings() )->allow );
	}
}
