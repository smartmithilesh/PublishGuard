<?php
/**
 * Messages and REST payloads built from decisions.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Publishing;

use PHPUnit\Framework\TestCase;
use PublishGuard\Domain\GlobalMode;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationDecision;
use PublishGuard\Publishing\Enforcer;
use PublishGuard\Publishing\Notices;

final class DecisionOutputTest extends TestCase {

	public function test_message_uses_rule_message_and_falls_back_to_code(): void {
		$this->assertSame( 'Add a title.', Notices::message( RuleResult::fail( 'title_required', 'title_required.missing', 'Add a title.' ) ) );
		$this->assertSame( 'Check title_required.missing.', Notices::message( RuleResult::fail( 'title_required', 'title_required.missing', '' ) ) );
	}

	public function test_message_is_capped_at_300_characters_without_breaking_utf8(): void {
		$message = Notices::message( RuleResult::fail( 'a', 'a.long', str_repeat( 'é', 400 ) ) );

		$this->assertSame( 300, mb_strlen( $message ) );
		$this->assertTrue( mb_check_encoding( $message, 'UTF-8' ) );
	}

	public function test_summary_lists_only_blockers(): void {
		$this->assertSame(
			'PublishGuard stopped publishing: Add a title. Choose a category.',
			Enforcer::summary( $this->decision() )
		);
	}

	public function test_payload_is_structured_and_separates_blockers_from_warnings(): void {
		$payload = Enforcer::payload( $this->decision() );

		$this->assertFalse( $payload['allow'] );
		$this->assertSame( 'v1', $payload['policy_version'] );
		$this->assertSame( array( 'title_required', 'categories_required' ), array_column( $payload['blockers'], 'rule' ) );
		$this->assertSame(
			array(
				'rule'    => 'tags_required',
				'outcome' => 'fail',
				'code'    => 'tags_required.too_few',
				'message' => 'Add a tag.',
				'details' => array( 'minimum' => 1 ),
			),
			$payload['warnings'][0]
		);
		$this->assertSame( array( 'rule', 'outcome', 'code', 'message', 'details' ), array_keys( $payload['blockers'][0] ) );
	}

	public function test_allowed_decision_payload(): void {
		$decision = new ValidationDecision( true, null, array(), array(), array(), 'v1', GlobalMode::NORMAL );
		$payload  = Enforcer::payload( $decision );

		$this->assertTrue( $payload['allow'] );
		$this->assertSame( array(), $payload['blockers'] );
		$this->assertSame( array(), $payload['warnings'] );
	}

	private function decision(): ValidationDecision {
		$title    = RuleResult::fail( 'title_required', 'title_required.missing', 'Add a title.' );
		$category = RuleResult::fail( 'categories_required', 'categories_required.too_few', 'Choose a category.' );
		$tags     = RuleResult::fail( 'tags_required', 'tags_required.too_few', 'Add a tag.', array( 'minimum' => 1 ) );

		return new ValidationDecision( true, null, array( $title, $category, $tags ), array( $title, $category ), array( $tags ), 'v1', GlobalMode::NORMAL );
	}
}
