<?php
/**
 * Unit tests for the image rules R01–R05.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Rules;

use PHPUnit\Framework\TestCase;
use PublishGuard\Domain\AttachmentFacts;
use PublishGuard\Domain\Availability;
use PublishGuard\Domain\Field;
use PublishGuard\Domain\Outcome;
use PublishGuard\Domain\Parameters;
use PublishGuard\Domain\RuleInterface;
use PublishGuard\Domain\RuleRegistry;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationContext;
use PublishGuard\Rules\CoreRules;
use PublishGuard\Rules\FeaturedImageRule;
use PublishGuard\Rules\ImageAltRule;
use PublishGuard\Rules\ImageDimensionsRule;
use PublishGuard\Rules\ImageFormatRule;
use PublishGuard\Rules\ImageSizeRule;
use PublishGuard\Tests\Unit\Support\Fixtures;

/**
 * @covers \PublishGuard\Rules\FeaturedImageCheck
 * @covers \PublishGuard\Rules\FeaturedImageRule
 * @covers \PublishGuard\Rules\ImageDimensionsRule
 * @covers \PublishGuard\Rules\ImageSizeRule
 * @covers \PublishGuard\Rules\ImageFormatRule
 * @covers \PublishGuard\Rules\ImageAltRule
 * @covers \PublishGuard\Rules\CoreRules
 */
final class ImageRulesTest extends TestCase {

	private const IMAGE_ID = 10;

	/**
	 * A context whose featured image has the given facts.
	 *
	 * @param array<string, mixed> $facts    AttachmentFacts named arguments (id/availability defaulted).
	 * @param array<string, mixed> $context  Extra context arguments.
	 */
	private static function with_image( array $facts = array(), array $context = array() ): ValidationContext {
		$facts = new AttachmentFacts(
			...array_merge(
				array(
					'id'           => self::IMAGE_ID,
					'availability' => Availability::LOCAL,
					'width'        => 1200,
					'height'       => 630,
					'bytes'        => 2048,
					'mime'         => 'image/jpeg',
					'alt'          => 'A red bicycle against a wall',
					'file_mime'    => 'image/jpeg',
				),
				$facts
			)
		);

		return Fixtures::context(
			array_merge(
				array(
					'supports'          => array( 'title', 'editor', 'thumbnail' ),
					'featured_image_id' => Field::proposed( self::IMAGE_ID ),
					'attachments'       => array( self::IMAGE_ID => $facts ),
				),
				$context
			)
		);
	}

	/**
	 * Evaluate with stored parameters resolved exactly as the validator does.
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

	/* ----- R01 featured image ----- */

	public function test_r01_passes_for_existing_image(): void {
		self::assert_result( self::evaluate( new FeaturedImageRule(), self::with_image() ), Outcome::PASS, 'featured_image.present' );
	}

	public function test_r01_fails_without_featured_image_including_explicit_clear(): void {
		$never_set = Fixtures::context(
			array(
				'supports'          => array( 'thumbnail' ),
				'featured_image_id' => Field::stored( 0 ),
			)
		);
		$cleared   = self::with_image( context: array( 'featured_image_id' => Field::proposed( 0 ) ) );

		self::assert_result( self::evaluate( new FeaturedImageRule(), $never_set ), Outcome::FAIL, 'featured_image.missing' );
		self::assert_result( self::evaluate( new FeaturedImageRule(), $cleared ), Outcome::FAIL, 'featured_image.missing' );
	}

	public function test_r01_fails_for_deleted_attachment(): void {
		$context = Fixtures::context(
			array(
				'supports'          => array( 'thumbnail' ),
				'featured_image_id' => Field::stored( self::IMAGE_ID ),
				'attachments'       => array( self::IMAGE_ID => new AttachmentFacts( self::IMAGE_ID, Availability::MISSING ) ),
			)
		);

		$result = self::evaluate( new FeaturedImageRule(), $context );
		self::assert_result( $result, Outcome::FAIL, 'featured_image.deleted' );
		$this->assertSame( self::IMAGE_ID, $result->details['actual'] );
	}

	public function test_r01_fails_for_non_image_attachment(): void {
		self::assert_result(
			self::evaluate( new FeaturedImageRule(), self::with_image( array( 'mime' => 'application/pdf' ) ) ),
			Outcome::FAIL,
			'featured_image.not_image'
		);
	}

	public function test_r01_offloaded_image_still_counts_as_present(): void {
		self::assert_result(
			self::evaluate( new FeaturedImageRule(), self::with_image( array( 'availability' => Availability::OFFLOADED, 'bytes' => null, 'file_mime' => null ) ) ),
			Outcome::PASS,
			'featured_image.present'
		);
	}

	public function test_r01_unknown_and_not_applicable_cases(): void {
		$rule = new FeaturedImageRule();

		self::assert_result( self::evaluate( $rule, self::with_image( context: array( 'supports' => array( 'title' ) ) ) ), Outcome::NOT_APPLICABLE, 'featured_image.no_thumbnail_support' );
		self::assert_result( self::evaluate( $rule, self::with_image( context: array( 'featured_image_id' => Field::unknown() ) ) ), Outcome::NOT_EVALUATED, 'featured_image.featured_image_unknown' );
		self::assert_result( self::evaluate( $rule, self::with_image( context: array( 'attachments' => array() ) ) ), Outcome::NOT_EVALUATED, 'featured_image.facts_unavailable' );
	}

	/* ----- Shared guards of the property rules ----- */

	/**
	 * @dataProvider provide_property_rules
	 */
	public function test_property_rules_leave_presence_to_r01( RuleInterface $rule ): void {
		$id      = $rule->id();
		$deleted = Fixtures::context(
			array(
				'supports'          => array( 'thumbnail' ),
				'featured_image_id' => Field::stored( self::IMAGE_ID ),
				'attachments'       => array( self::IMAGE_ID => new AttachmentFacts( self::IMAGE_ID, Availability::MISSING ) ),
			)
		);

		self::assert_result( self::evaluate( $rule, self::with_image( context: array( 'featured_image_id' => Field::proposed( 0 ) ) ) ), Outcome::NOT_APPLICABLE, $id . '.no_featured_image' );
		self::assert_result( self::evaluate( $rule, $deleted ), Outcome::NOT_APPLICABLE, $id . '.featured_image_deleted' );
		self::assert_result( self::evaluate( $rule, self::with_image( context: array( 'supports' => array() ) ) ), Outcome::NOT_APPLICABLE, $id . '.no_thumbnail_support' );
		self::assert_result( self::evaluate( $rule, self::with_image( context: array( 'featured_image_id' => Field::unknown() ) ) ), Outcome::NOT_EVALUATED, $id . '.featured_image_unknown' );
		self::assert_result( self::evaluate( $rule, self::with_image( context: array( 'attachments' => array() ) ) ), Outcome::NOT_EVALUATED, $id . '.facts_unavailable' );
	}

	/**
	 * @return array<string, array{RuleInterface}>
	 */
	public static function provide_property_rules(): array {
		return array(
			'R02' => array( new ImageDimensionsRule() ),
			'R03' => array( new ImageSizeRule() ),
			'R04' => array( new ImageFormatRule() ),
			'R05' => array( new ImageAltRule() ),
		);
	}

	/* ----- R02 dimensions ----- */

	/**
	 * Inclusive on both axes: exact boundary passes, one pixel below on either axis fails.
	 *
	 * @dataProvider provide_dimension_boundaries
	 */
	public function test_r02_boundaries( int $width, int $height, Outcome $expected ): void {
		$result = self::evaluate(
			new ImageDimensionsRule(),
			self::with_image(
				array(
					'width'  => $width,
					'height' => $height,
				)
			),
			array(
				'min_width'  => 1200,
				'min_height' => 630,
			)
		);

		$this->assertSame( $expected, $result->outcome );
		$this->assertSame( "{$width}x{$height}", $result->details['actual'] );
	}

	/**
	 * @return array<string, array{int, int, Outcome}>
	 */
	public static function provide_dimension_boundaries(): array {
		return array(
			'exact'                    => array( 1200, 630, Outcome::PASS ),
			'one above on both'        => array( 1201, 631, Outcome::PASS ),
			'one below width'          => array( 1199, 630, Outcome::FAIL ),
			'one below height'         => array( 1200, 629, Outcome::FAIL ),
			'wide enough but short'    => array( 4000, 100, Outcome::FAIL ),
		);
	}

	public function test_r02_failure_message_and_unknown_dimensions(): void {
		$fail = self::evaluate( new ImageDimensionsRule(), self::with_image( array( 'width' => 800, 'height' => 600 ) ) );
		self::assert_result( $fail, Outcome::FAIL, 'image_dimensions.too_small' );
		$this->assertSame( '1200x630', $fail->details['expected'] );
		$this->assertStringContainsString( '800 × 600', $fail->message );
		$this->assertStringContainsString( '1200 × 630', $fail->message );

		self::assert_result(
			self::evaluate( new ImageDimensionsRule(), self::with_image( array( 'width' => null, 'height' => null ) ) ),
			Outcome::NOT_EVALUATED,
			'image_dimensions.unknown'
		);
	}

	/* ----- R03 file size ----- */

	/**
	 * KiB = 1024 bytes; exact comparison, inclusive.
	 *
	 * @dataProvider provide_size_boundaries
	 */
	public function test_r03_boundaries( int $bytes, Outcome $expected ): void {
		$result = self::evaluate( new ImageSizeRule(), self::with_image( array( 'bytes' => $bytes ) ), array( 'max_kib' => 2 ) );

		$this->assertSame( $expected, $result->outcome );
		$this->assertSame( 2048, $result->details['expected_bytes'] );
	}

	/**
	 * @return array<string, array{int, Outcome}>
	 */
	public static function provide_size_boundaries(): array {
		return array(
			'one byte below' => array( 2047, Outcome::PASS ),
			'exact'          => array( 2048, Outcome::PASS ),
			'one byte above' => array( 2049, Outcome::FAIL ),
			'empty file'     => array( 0, Outcome::PASS ),
		);
	}

	public function test_r03_unknown_offloaded_size_is_not_evaluated(): void {
		$result = self::evaluate(
			new ImageSizeRule(),
			self::with_image(
				array(
					'availability' => Availability::OFFLOADED,
					'bytes'        => null,
					'file_mime'    => null,
				)
			)
		);

		self::assert_result( $result, Outcome::NOT_EVALUATED, 'image_file_size.unknown' );
		$this->assertSame( 'offloaded', $result->details['availability'] );
	}

	public function test_r03_message_never_shows_an_oversized_file_as_equal_to_the_limit(): void {
		$result = self::evaluate( new ImageSizeRule(), self::with_image( array( 'bytes' => 2049 ) ), array( 'max_kib' => 2 ) );

		$this->assertStringContainsString( '2.1 KiB', $result->message );
		$this->assertSame( '2', ImageSizeRule::kib( 2048 ) );
		$this->assertSame( '2.1', ImageSizeRule::kib( 2049 ) );
		$this->assertSame( '1536', ImageSizeRule::kib( 1572864 ) );
		$this->assertSame( '0', ImageSizeRule::kib( 0 ) );
	}

	/* ----- R04 format ----- */

	public function test_r04_default_allowlist(): void {
		$rule = new ImageFormatRule();

		foreach ( array( 'image/jpeg', 'image/png', 'image/webp', 'image/avif' ) as $mime ) {
			self::assert_result(
				self::evaluate( $rule, self::with_image( array( 'mime' => $mime, 'file_mime' => $mime ) ) ),
				Outcome::PASS,
				'image_format.ok'
			);
		}

		$gif = self::evaluate( $rule, self::with_image( array( 'mime' => 'image/gif', 'file_mime' => 'image/gif' ) ) );
		self::assert_result( $gif, Outcome::FAIL, 'image_format.not_allowed' );
		$this->assertSame( 'image/gif', $gif->details['actual'] );
	}

	public function test_r04_unsupported_type_and_configured_allowlist(): void {
		$rule = new ImageFormatRule();

		self::assert_result( self::evaluate( $rule, self::with_image( array( 'mime' => 'image/bmp', 'file_mime' => 'image/bmp' ) ) ), Outcome::FAIL, 'image_format.not_allowed' );
		self::assert_result( self::evaluate( $rule, self::with_image( array( 'mime' => 'application/octet-stream' ) ) ), Outcome::FAIL, 'image_format.not_allowed' );
		self::assert_result(
			self::evaluate( $rule, self::with_image( array( 'mime' => 'image/png', 'file_mime' => 'image/png' ) ), array( 'allow_png' => false ) ),
			Outcome::FAIL,
			'image_format.not_allowed'
		);
		self::assert_result(
			self::evaluate( $rule, self::with_image( array( 'mime' => 'image/gif', 'file_mime' => 'image/gif' ) ), array( 'allow_gif' => true ) ),
			Outcome::PASS,
			'image_format.ok'
		);
	}

	public function test_r04_content_must_match_declared_type_when_local(): void {
		$result = self::evaluate( new ImageFormatRule(), self::with_image( array( 'mime' => 'image/png', 'file_mime' => 'text/plain' ) ) );

		self::assert_result( $result, Outcome::FAIL, 'image_format.content_mismatch' );
		$this->assertSame( 'text/plain', $result->details['actual'] );
	}

	public function test_r04_trusts_metadata_only_when_offloaded(): void {
		$rule = new ImageFormatRule();

		$offloaded = self::evaluate( $rule, self::with_image( array( 'availability' => Availability::OFFLOADED, 'bytes' => null, 'file_mime' => null ) ) );
		self::assert_result( $offloaded, Outcome::PASS, 'image_format.ok' );
		$this->assertSame( 'metadata', $offloaded->details['verified'] );

		self::assert_result(
			self::evaluate( $rule, self::with_image( array( 'availability' => Availability::UNKNOWN, 'bytes' => null, 'file_mime' => null ) ) ),
			Outcome::NOT_EVALUATED,
			'image_format.file_unverified'
		);
		self::assert_result(
			self::evaluate( $rule, self::with_image( array( 'file_mime' => null ) ) ),
			Outcome::NOT_EVALUATED,
			'image_format.file_unverified'
		);
	}

	/* ----- R05 alt text ----- */

	/**
	 * @dataProvider provide_alt_texts
	 */
	public function test_r05_alt_text( string $alt, Outcome $expected ): void {
		$result = self::evaluate( new ImageAltRule(), self::with_image( array( 'alt' => $alt ) ) );

		$this->assertSame( $expected, $result->outcome );
	}

	/**
	 * @return array<string, array{string, Outcome}>
	 */
	public static function provide_alt_texts(): array {
		return array(
			'descriptive'             => array( 'A red bicycle', Outcome::PASS ),
			'single character'        => array( 'x', Outcome::PASS ),
			'non-latin'               => array( 'साइकिल', Outcome::PASS ),
			'padded'                  => array( '  Logo  ', Outcome::PASS ),
			'empty'                   => array( '', Outcome::FAIL ),
			'spaces'                  => array( '   ', Outcome::FAIL ),
			'tabs and newlines'       => array( "\t\n\r", Outcome::FAIL ),
			'non-breaking spaces'     => array( "\u{00A0}\u{00A0}", Outcome::FAIL ),
			'ideographic space'       => array( "\u{3000}", Outcome::FAIL ),
			'zero-width characters'   => array( "\u{200B}\u{FEFF}\u{00AD}", Outcome::FAIL ),
			'invalid UTF-8'           => array( "\xC3\x28", Outcome::FAIL ),
		);
	}

	public function test_r05_unknown_alt(): void {
		self::assert_result( self::evaluate( new ImageAltRule(), self::with_image( array( 'alt' => null ) ) ), Outcome::NOT_EVALUATED, 'image_alt.unknown' );
	}

	/* ----- Registration ----- */

	public function test_core_rules_register_with_stable_unique_ids_and_valid_defaults(): void {
		$registry = new RuleRegistry();
		foreach ( CoreRules::all() as $rule ) {
			$this->assertTrue( $registry->register( $rule ), $rule->id() );
			$this->assertSame( array(), Parameters::resolve( $rule->parameters(), array() )['invalid'] );
			$this->assertNotSame( '', $rule->label() );
		}

		$this->assertSame( array( 'featured_image', 'image_alt', 'image_dimensions', 'image_file_size', 'image_format' ), $registry->ids() );
	}

	public function test_core_rule_parameters_are_stable(): void {
		$this->assertSame( array( 'min_width', 'min_height' ), array_keys( ( new ImageDimensionsRule() )->parameters() ) );
		$this->assertSame( array( 'max_kib' ), array_keys( ( new ImageSizeRule() )->parameters() ) );
		$this->assertSame( array( 'allow_jpeg', 'allow_png', 'allow_webp', 'allow_avif', 'allow_gif' ), array_keys( ( new ImageFormatRule() )->parameters() ) );
		$this->assertSame( array(), ( new FeaturedImageRule() )->parameters() );
		$this->assertSame( array(), ( new ImageAltRule() )->parameters() );
	}
}
