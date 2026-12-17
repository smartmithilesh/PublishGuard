<?php
/**
 * Rule registry tests.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PublishGuard\Domain\MessageCode;
use PublishGuard\Domain\Outcome;
use PublishGuard\Domain\RuleRegistry;
use PublishGuard\Tests\Unit\Support\FakeRule;

/**
 * @covers \PublishGuard\Domain\RuleRegistry
 */
final class RuleRegistryTest extends TestCase {

	public function test_registers_and_lists_rules_sorted(): void {
		$registry = new RuleRegistry();

		$this->assertTrue( $registry->register( new FakeRule( 'word_count' ) ) );
		$this->assertTrue( $registry->register( new FakeRule( 'featured_image' ) ) );

		$this->assertSame( array( 'featured_image', 'word_count' ), $registry->ids() );
		$this->assertSame( 'word_count', $registry->get( 'word_count' )?->id() );
		$this->assertNull( $registry->get( 'missing' ) );
		$this->assertSame( array(), $registry->rejections() );
	}

	public function test_duplicate_id_is_rejected_and_first_registration_wins(): void {
		$registry = new RuleRegistry();
		$first    = new FakeRule( 'featured_image', Outcome::PASS );
		$second   = new FakeRule( 'featured_image', Outcome::FAIL );

		$this->assertTrue( $registry->register( $first ) );
		$this->assertFalse( $registry->register( $second ) );

		$this->assertSame( $first, $registry->get( 'featured_image' ) );
		$this->assertSame(
			array(
				array(
					'id'     => 'featured_image',
					'reason' => MessageCode::REJECT_DUPLICATE,
				),
			),
			$registry->rejections()
		);
	}

	/**
	 * @dataProvider provide_invalid_ids
	 */
	public function test_invalid_ids_are_rejected( string $id ): void {
		$registry = new RuleRegistry();

		$this->assertFalse( $registry->register( new FakeRule( $id ) ) );
		$this->assertSame( array(), $registry->ids() );
		$this->assertSame( MessageCode::REJECT_INVALID_ID, $registry->rejections()[0]['reason'] );
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provide_invalid_ids(): array {
		return array(
			'empty'        => array( '' ),
			'uppercase'    => array( 'FeaturedImage' ),
			'dash'         => array( 'featured-image' ),
			'dot'          => array( 'acme.rule' ),
			'leading digit' => array( '1rule' ),
			'too long'     => array( 'a' . str_repeat( 'b', 64 ) ),
		);
	}

	public function test_locked_registry_rejects_new_rules(): void {
		$registry = new RuleRegistry();
		$registry->register( new FakeRule( 'featured_image' ) );
		$registry->lock();

		$this->assertTrue( $registry->is_locked() );
		$this->assertFalse( $registry->register( new FakeRule( 'late_rule' ) ) );
		$this->assertSame( array( 'featured_image' ), $registry->ids() );
		$this->assertSame( MessageCode::REJECT_LOCKED, $registry->rejections()[0]['reason'] );
	}
}
