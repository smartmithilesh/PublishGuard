<?php
/**
 * Tests for the immutable engine value objects.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PublishGuard\Domain\AttachmentFacts;
use PublishGuard\Domain\Availability;
use PublishGuard\Domain\Field;
use PublishGuard\Domain\GlobalMode;
use PublishGuard\Domain\Outcome;
use PublishGuard\Domain\Provenance;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationDecision;
use PublishGuard\Tests\Unit\Support\Fixtures;

/**
 * @covers \PublishGuard\Domain\Field
 * @covers \PublishGuard\Domain\AttachmentFacts
 * @covers \PublishGuard\Domain\RuleResult
 * @covers \PublishGuard\Domain\ValidationContext
 * @covers \PublishGuard\Domain\ValidationDecision
 */
final class ValueObjectsTest extends TestCase {

	public function test_field_provenance_distinguishes_clear_unchanged_and_unknown(): void {
		$cleared   = Field::proposed( '' );
		$unchanged = Field::stored( 'Saved excerpt' );
		$unknown   = Field::unknown();

		$this->assertSame( Provenance::PROPOSED, $cleared->provenance );
		$this->assertTrue( $cleared->is_known() );
		$this->assertSame( '', $cleared->value );
		$this->assertSame( Provenance::STORED, $unchanged->provenance );
		$this->assertFalse( $unknown->is_known() );
		$this->assertNull( $unknown->value );
	}

	public function test_field_rejects_null_known_value_and_valued_unknown(): void {
		$this->expectException( \InvalidArgumentException::class );
		Field::proposed( null );
	}

	public function test_unknown_field_cannot_carry_a_value(): void {
		$this->expectException( \InvalidArgumentException::class );
		new Field( 'value', Provenance::UNKNOWN );
	}

	public function test_context_is_immutable_and_with_extra_returns_a_copy(): void {
		$context = Fixtures::context( array( 'title' => Field::proposed( 'Hello' ) ) );
		$copy    = $context->with_extra( 'acme.seo_title', Field::stored( 'SEO title' ) );

		$this->assertNotSame( $context, $copy );
		$this->assertFalse( $context->extra( 'acme.seo_title' )->is_known(), 'The original is unchanged.' );
		$this->assertSame( 'SEO title', $copy->extra( 'acme.seo_title' )->value );
		$this->assertEquals( $context, $copy->without_extras() );

		$this->expectException( \Error::class );
		$context->post_type = 'page'; // @phpstan-ignore-line -- readonly assignment must fail.
	}

	public function test_context_accessors(): void {
		$facts   = new AttachmentFacts( 12, Availability::LOCAL, 1200, 630, 1024, 'image/jpeg', 'Alt' );
		$context = Fixtures::context(
			array(
				'supports'    => array( 'title', 'thumbnail' ),
				'terms'       => array( 'category' => Field::proposed( array( 3, 5 ) ) ),
				'attachments' => array( 12 => $facts ),
			)
		);

		$this->assertTrue( $context->supports( 'thumbnail' ) );
		$this->assertFalse( $context->supports( 'excerpt' ) );
		$this->assertSame( array( 3, 5 ), $context->terms_for( 'category' )->value );
		$this->assertSame( array( 4, 'new tag' ), Fixtures::context( array( 'terms' => array( 'post_tag' => Field::proposed( array( 4, 'new tag' ) ) ) ) )->terms_for( 'post_tag' )->value, 'New term names are allowed.' );
		$this->assertFalse( $context->terms_for( 'post_tag' )->is_known(), 'An unresolved taxonomy is unknown, not empty.' );
		$this->assertSame( $facts, $context->attachment( 12 ) );
		$this->assertNull( $context->attachment( 13 ) );
		$this->assertNull( $facts->file_mime, 'Detected content type defaults to unknown.' );
		$this->assertTrue( $context->has_taxonomy( 'category' ) );
		$this->assertFalse( $context->has_taxonomy( 'post_tag' ), 'Absent taxonomies do not apply.' );

		$people = Fixtures::context(
			array(
				'default_category_id' => 1,
				'users'               => array(
					3 => true,
					4 => false,
				),
			)
		);
		$this->assertTrue( $people->is_valid_user( 3 ) );
		$this->assertFalse( $people->is_valid_user( 4 ) );
		$this->assertNull( $people->is_valid_user( 5 ) );
		$copy = $people->with_extra( 'acme.flag', Field::stored( true ) );
		$this->assertSame( 1, $copy->default_category_id, 'Copies keep the default category.' );
		$this->assertSame( $people->users, $copy->users, 'Copies keep user facts.' );
		$this->assertEquals( $people, $copy->without_extras() );
		$this->assertSame( 'image/png', ( new AttachmentFacts( 12, Availability::LOCAL, mime: 'image/png', file_mime: 'image/png' ) )->file_mime );
	}

	/**
	 * Bad adapter input is a bug and must fail loudly at construction.
	 *
	 * @dataProvider provide_invalid_contexts
	 */
	public function test_context_rejects_invalid_input( array $args ): void {
		$this->expectException( \InvalidArgumentException::class );
		Fixtures::context( $args );
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function provide_invalid_contexts(): array {
		return array(
			'post type with markup'     => array( array( 'post_type' => '<b>post</b>' ) ),
			'empty status'              => array( array( 'requested_status' => '' ) ),
			'bad correlation ID'        => array( array( 'correlation_id' => 'has spaces' ) ),
			'zero post ID'              => array( array( 'post_id' => 0 ) ),
			'negative actor'            => array( array( 'actor_id' => -1 ) ),
			'title not a string'        => array( array( 'title' => Field::proposed( 123 ) ) ),
			'author as string'          => array( array( 'author_id' => Field::proposed( '5' ) ) ),
			'negative featured image'   => array( array( 'featured_image_id' => Field::stored( -3 ) ) ),
			'terms not a list'          => array( array( 'terms' => array( 'category' => Field::proposed( array( 'a' => 1 ) ) ) ) ),
			'term ID zero'              => array( array( 'terms' => array( 'category' => Field::proposed( array( 0 ) ) ) ) ),
			'term name empty'           => array( array( 'terms' => array( 'post_tag' => Field::proposed( array( ' ' ) ) ) ) ),
			'term not scalar'           => array( array( 'terms' => array( 'post_tag' => Field::proposed( array( 1.5 ) ) ) ) ),
			'terms not a field'         => array( array( 'terms' => array( 'category' => array( 1 ) ) ) ),
			'supports not a list'       => array( array( 'supports' => array( 'title' => true ) ) ),
			'attachment key mismatch'   => array( array( 'attachments' => array( 5 => new AttachmentFacts( 6, Availability::LOCAL ) ) ) ),
			'extra key not namespaced'  => array( array( 'extras' => array( 'seo_title' => Field::stored( 'x' ) ) ) ),
			'extra value nested'        => array( array( 'extras' => array( 'acme.data' => Field::stored( array( array( 1 ) ) ) ) ) ),
			'negative default category' => array( array( 'default_category_id' => -1 ) ),
			'user flag not boolean'     => array( array( 'users' => array( 3 => 1 ) ) ),
			'user ID not positive'      => array( array( 'users' => array( 0 => true ) ) ),
		);
	}

	/**
	 * @dataProvider provide_invalid_attachment_facts
	 */
	public function test_attachment_facts_reject_invalid_values( \Closure $make ): void {
		$this->expectException( \InvalidArgumentException::class );
		$make();
	}

	/**
	 * @return array<string, array{\Closure}>
	 */
	public static function provide_invalid_attachment_facts(): array {
		return array(
			'zero ID'               => array( static fn () => new AttachmentFacts( 0, Availability::LOCAL ) ),
			'negative width'        => array( static fn () => new AttachmentFacts( 1, Availability::LOCAL, -1 ) ),
			'mime from extension'   => array( static fn () => new AttachmentFacts( 1, Availability::LOCAL, mime: 'JPG' ) ),
			'missing with facts'    => array( static fn () => new AttachmentFacts( 1, Availability::MISSING, 100 ) ),
			'bad file mime'         => array( static fn () => new AttachmentFacts( 1, Availability::LOCAL, file_mime: 'png' ) ),
			'missing with file mime' => array( static fn () => new AttachmentFacts( 1, Availability::MISSING, file_mime: 'image/png' ) ),
		);
	}

	public function test_rule_result_factories_and_details(): void {
		$fail = RuleResult::fail(
			'image_dimensions',
			'image_dimensions.too_small',
			'Image is too small.',
			array(
				'expected' => '1200x630',
				'actual'   => '800x600',
			)
		);

		$this->assertSame( Outcome::FAIL, $fail->outcome );
		$this->assertSame( '800x600', $fail->details['actual'] );
		$this->assertSame( Outcome::PASS, RuleResult::pass( 'a', 'a.ok' )->outcome );
		$this->assertSame( Outcome::NOT_APPLICABLE, RuleResult::not_applicable( 'a', 'a.na' )->outcome );
		$this->assertSame( Outcome::NOT_EVALUATED, RuleResult::not_evaluated( 'a', 'a.unknown', 'Unknown.' )->outcome );
	}

	/**
	 * @dataProvider provide_invalid_results
	 */
	public function test_rule_result_rejects_invalid_values( \Closure $make ): void {
		$this->expectException( \InvalidArgumentException::class );
		$make();
	}

	/**
	 * @return array<string, array{\Closure}>
	 */
	public static function provide_invalid_results(): array {
		return array(
			'invalid rule ID'      => array( static fn () => RuleResult::pass( 'Bad ID', 'a.ok' ) ),
			'undotted code'        => array( static fn () => RuleResult::pass( 'a', 'ok' ) ),
			'code with spaces'     => array( static fn () => RuleResult::pass( 'a', 'a.not ok' ) ),
			'nested detail'        => array( static fn () => RuleResult::fail( 'a', 'a.x', 'X', array( 'actual' => array( 1 ) ) ) ),
			'non-finite detail'    => array( static fn () => RuleResult::fail( 'a', 'a.x', 'X', array( 'actual' => INF ) ) ),
			'detail key not a key' => array( static fn () => RuleResult::fail( 'a', 'a.x', 'X', array( 'Actual Value' => 1 ) ) ),
			'detail too long'      => array( static fn () => RuleResult::fail( 'a', 'a.x', 'X', array( 'actual' => str_repeat( 'x', 201 ) ) ) ),
			'too many details'     => array( static fn () => RuleResult::fail( 'a', 'a.x', 'X', array_fill_keys( array_map( static fn ( $i ) => 'k' . $i, range( 0, 20 ) ), 1 ) ) ),
		);
	}

	public function test_decision_allow_is_derived_from_blockers(): void {
		$blocker = RuleResult::fail( 'a', 'a.x', 'X' );

		$blocked = new ValidationDecision( true, null, array( $blocker ), array( $blocker ), array(), 'abc', GlobalMode::NORMAL );
		$allowed = new ValidationDecision( true, null, array( $blocker ), array(), array( $blocker ), 'abc', GlobalMode::NORMAL );
		$skipped = ValidationDecision::skipped( 'global_mode_off', 'abc', GlobalMode::OFF );

		$this->assertFalse( $blocked->allow );
		$this->assertTrue( $allowed->allow );
		$this->assertTrue( $skipped->allow );
		$this->assertFalse( $skipped->applicable );
	}

	public function test_decision_rejects_inconsistent_state(): void {
		$this->expectException( \InvalidArgumentException::class );
		new ValidationDecision( false, 'global_mode_off', array( RuleResult::pass( 'a', 'a.ok' ) ), array(), array(), 'abc', GlobalMode::OFF );
	}
}
