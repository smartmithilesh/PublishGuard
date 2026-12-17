<?php
/**
 * Policy evaluation tests (sprint 2 acceptance gate).
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PublishGuard\Domain\Field;
use PublishGuard\Domain\GlobalMode;
use PublishGuard\Domain\MessageCode;
use PublishGuard\Domain\Outcome;
use PublishGuard\Domain\ParameterSpec;
use PublishGuard\Domain\RuleRegistry;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationDecision;
use PublishGuard\Domain\Validator;
use PublishGuard\Tests\Unit\Support\FakeRule;
use PublishGuard\Tests\Unit\Support\Fixtures;

/**
 * @covers \PublishGuard\Domain\Validator
 * @covers \PublishGuard\Domain\ValidationDecision
 */
final class ValidatorTest extends TestCase {

	/**
	 * @param FakeRule ...$rules Rules to register.
	 */
	private function validator( FakeRule ...$rules ): Validator {
		$registry = new RuleRegistry();
		foreach ( $rules as $rule ) {
			$registry->register( $rule );
		}
		$registry->lock();

		return new Validator( $registry );
	}

	/**
	 * @return list<string>
	 */
	private static function ids( array $results ): array {
		return array_map( static fn ( RuleResult $result ): string => $result->rule_id, $results );
	}

	public function test_no_rules_configured_allows_with_no_results(): void {
		$decision = $this->validator()->validate( Fixtures::context(), Fixtures::settings() );

		$this->assertTrue( $decision->applicable );
		$this->assertTrue( $decision->allow );
		$this->assertSame( array(), $decision->results );
		$this->assertSame( array(), $decision->blockers );
		$this->assertSame( array(), $decision->warnings );
	}

	public function test_default_settings_never_run_registered_rules(): void {
		$rule = new FakeRule( 'featured_image', Outcome::FAIL );

		$decision = $this->validator( $rule )->validate( Fixtures::context(), false );

		$this->assertTrue( $decision->allow );
		$this->assertSame( 0, $rule->calls, 'Rules are disabled by default.' );
	}

	public function test_global_mode_off_skips_without_running_rules(): void {
		$rule     = new FakeRule( 'featured_image', Outcome::FAIL );
		$decision = $this->validator( $rule )->validate(
			Fixtures::context(),
			Fixtures::settings( array( 'featured_image' => 'block' ), array( 'global_mode' => 'off' ) )
		);

		$this->assertFalse( $decision->applicable );
		$this->assertSame( MessageCode::SKIP_GLOBAL_OFF, $decision->skip_reason );
		$this->assertTrue( $decision->allow );
		$this->assertSame( 0, $rule->calls );
	}

	public function test_global_mode_warnings_only_turns_blockers_into_warnings(): void {
		$settings = Fixtures::settings(
			array(
				'a_block' => 'block',
				'b_warn'  => 'warn',
			),
			array( 'global_mode' => 'warnings_only' )
		);

		$decision = $this->validator( new FakeRule( 'a_block', Outcome::FAIL ), new FakeRule( 'b_warn', Outcome::FAIL ) )
			->validate( Fixtures::context(), $settings );

		$this->assertTrue( $decision->allow );
		$this->assertSame( GlobalMode::WARNINGS_ONLY, $decision->global_mode );
		$this->assertSame( array(), $decision->blockers );
		$this->assertSame( array( 'a_block', 'b_warn' ), self::ids( $decision->warnings ) );
		$this->assertSame( 'block', $settings['rules']['a_block']['action'], 'The override never changes configuration.' );
	}

	public function test_post_type_not_enabled_is_skipped(): void {
		$rule     = new FakeRule( 'featured_image', Outcome::FAIL );
		$decision = $this->validator( $rule )->validate(
			Fixtures::context( array( 'post_type' => 'page' ) ),
			Fixtures::settings( array( 'featured_image' => 'block' ) )
		);

		$this->assertSame( MessageCode::SKIP_POST_TYPE, $decision->skip_reason );
		$this->assertTrue( $decision->allow );
		$this->assertSame( 0, $rule->calls );
	}

	/**
	 * Only transitions to publish/future from a non-published status are checked.
	 *
	 * @dataProvider provide_transitions
	 */
	public function test_only_new_public_transitions_are_checked( string $from, string $to, bool $checked ): void {
		$rule     = new FakeRule( 'featured_image', Outcome::FAIL );
		$decision = $this->validator( $rule )->validate(
			Fixtures::context(
				array(
					'previous_status'  => $from,
					'requested_status' => $to,
				)
			),
			Fixtures::settings( array( 'featured_image' => 'block' ) )
		);

		$this->assertSame( $checked, $decision->applicable );
		$this->assertSame( ! $checked, $decision->allow );
		$this->assertSame( $checked ? 1 : 0, $rule->calls );
		if ( ! $checked ) {
			$this->assertSame( MessageCode::SKIP_TRANSITION, $decision->skip_reason );
		}
	}

	/**
	 * @return array<string, array{string, string, bool}>
	 */
	public static function provide_transitions(): array {
		return array(
			'new post published'          => array( 'new', 'publish', true ),
			'auto-draft published'        => array( 'auto-draft', 'publish', true ),
			'draft published'             => array( 'draft', 'publish', true ),
			'pending published'           => array( 'pending', 'publish', true ),
			'private made public'         => array( 'private', 'publish', true ),
			'draft scheduled'             => array( 'draft', 'future', true ),
			'scheduled post edited'       => array( 'future', 'future', true ),
			'scheduled post goes live'    => array( 'future', 'publish', true ),
			'draft saved'                 => array( 'draft', 'draft', false ),
			'auto-draft autosaved'        => array( 'auto-draft', 'auto-draft', false ),
			'submitted for review'        => array( 'draft', 'pending', false ),
			'made private'                => array( 'draft', 'private', false ),
			'trashed'                     => array( 'draft', 'trash', false ),
			'revision'                    => array( 'inherit', 'inherit', false ),
			'published post edited'       => array( 'publish', 'publish', false ),
			'published post unpublished'  => array( 'publish', 'draft', false ),
			'published post rescheduled'  => array( 'publish', 'future', false ),
		);
	}

	/**
	 * Every action × outcome × unknown policy combination.
	 *
	 * @dataProvider provide_action_outcome_matrix
	 */
	public function test_action_outcome_matrix( string $action, Outcome $outcome, string $unknown_policy, ?string $expected ): void {
		$rule     = new FakeRule( 'rule_a', $outcome );
		$decision = $this->validator( $rule )->validate(
			Fixtures::context(),
			Fixtures::settings( array( 'rule_a' => $action ), array( 'unknown_policy' => $unknown_policy ) )
		);

		$this->assertSame( 'disabled' === $action ? 0 : 1, $rule->calls, 'Disabled rules are never evaluated.' );
		$this->assertSame( 'blocker' === $expected ? array( 'rule_a' ) : array(), self::ids( $decision->blockers ) );
		$this->assertSame( 'warning' === $expected ? array( 'rule_a' ) : array(), self::ids( $decision->warnings ) );
		$this->assertSame( 'blocker' !== $expected, $decision->allow );
	}

	/**
	 * @return array<string, array{string, Outcome, string, string|null}>
	 */
	public static function provide_action_outcome_matrix(): array {
		$expected = array(
			// action => outcome => [unknown_policy warn, unknown_policy block].
			'disabled' => array(
				'pass'           => array( null, null ),
				'fail'           => array( null, null ),
				'not_applicable' => array( null, null ),
				'not_evaluated'  => array( null, null ),
			),
			'warn'     => array(
				'pass'           => array( null, null ),
				'fail'           => array( 'warning', 'warning' ),
				'not_applicable' => array( null, null ),
				'not_evaluated'  => array( 'warning', 'warning' ),
			),
			'block'    => array(
				'pass'           => array( null, null ),
				'fail'           => array( 'blocker', 'blocker' ),
				'not_applicable' => array( null, null ),
				'not_evaluated'  => array( 'warning', 'blocker' ),
			),
		);

		$cases = array();
		foreach ( $expected as $action => $outcomes ) {
			foreach ( $outcomes as $outcome => $by_policy ) {
				foreach ( array( 'warn', 'block' ) as $index => $policy ) {
					$cases[ "{$action} rule, {$outcome}, unknown policy {$policy}" ] = array( $action, Outcome::from( $outcome ), $policy, $by_policy[ $index ] );
				}
			}
		}

		return $cases;
	}

	public function test_mixed_results_are_sorted_into_lists_in_rule_id_order(): void {
		$validator = $this->validator(
			new FakeRule( 'e_pass', Outcome::PASS ),
			new FakeRule( 'd_block_fail', Outcome::FAIL ),
			new FakeRule( 'c_warn_fail', Outcome::FAIL ),
			new FakeRule( 'b_not_applicable', Outcome::NOT_APPLICABLE ),
			new FakeRule( 'a_block_unknown', Outcome::NOT_EVALUATED ),
			new FakeRule( 'f_disabled', Outcome::FAIL ),
		);

		$decision = $validator->validate(
			Fixtures::context(),
			Fixtures::settings(
				array(
					'f_disabled'       => 'disabled',
					'e_pass'           => 'block',
					'd_block_fail'     => 'block',
					'c_warn_fail'      => 'warn',
					'b_not_applicable' => 'block',
					'a_block_unknown'  => 'block',
				)
			)
		);

		$this->assertFalse( $decision->allow );
		$this->assertSame( array( 'a_block_unknown', 'b_not_applicable', 'c_warn_fail', 'd_block_fail', 'e_pass' ), self::ids( $decision->results ) );
		$this->assertSame( array( 'd_block_fail' ), self::ids( $decision->blockers ) );
		$this->assertSame( array( 'a_block_unknown', 'c_warn_fail' ), self::ids( $decision->warnings ) );
	}

	public function test_enabled_rule_that_is_not_registered_is_not_evaluated(): void {
		$settings = Fixtures::settings( array( 'pro_rule' => 'block' ) );

		$warn  = $this->validator()->validate( Fixtures::context(), $settings );
		$block = $this->validator()->validate( Fixtures::context(), array( 'unknown_policy' => 'block' ) + $settings );

		$this->assertSame( MessageCode::RULE_NOT_REGISTERED, $warn->warnings[0]->message_code );
		$this->assertSame( Outcome::NOT_EVALUATED, $warn->warnings[0]->outcome );
		$this->assertTrue( $warn->allow, 'By default an unavailable rule warns.' );
		$this->assertSame( MessageCode::RULE_NOT_REGISTERED, $block->blockers[0]->message_code, 'Fail-closed policy blocks.' );
	}

	public function test_parameters_are_resolved_with_defaults_before_evaluation(): void {
		$rule = new FakeRule(
			'image_dimensions',
			Outcome::PASS,
			array(
				'min_width'  => ParameterSpec::integer( 1200, 1, 10000 ),
				'min_height' => ParameterSpec::integer( 630, 1, 10000 ),
			)
		);

		$this->validator( $rule )->validate(
			Fixtures::context(),
			Fixtures::settings(
				array(
					'image_dimensions' => array(
						'action'     => 'warn',
						'parameters' => array(
							'min_width' => 800,
							'unknown'   => 'ignored',
						),
					),
				)
			)
		);

		$this->assertSame(
			array(
				'min_width'  => 800,
				'min_height' => 630,
			),
			$rule->last_parameters
		);
	}

	/**
	 * @dataProvider provide_malformed_rule_configuration
	 */
	public function test_malformed_rule_configuration_is_not_evaluated( mixed $stored_value ): void {
		$rule     = new FakeRule( 'word_count', Outcome::PASS, array( 'minimum' => ParameterSpec::integer( 300, 0, 100000 ) ) );
		$decision = $this->validator( $rule )->validate(
			Fixtures::context(),
			Fixtures::settings(
				array(
					'word_count' => array(
						'action'     => 'block',
						'parameters' => array( 'minimum' => $stored_value ),
					),
				)
			)
		);

		$this->assertSame( 0, $rule->calls, 'A rule never runs with invalid parameters.' );
		$this->assertSame( MessageCode::INVALID_PARAMETERS, $decision->warnings[0]->message_code );
		$this->assertSame( 'minimum', $decision->warnings[0]->details['invalid'] );
		$this->assertTrue( $decision->allow );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function provide_malformed_rule_configuration(): array {
		return array(
			'numeric string' => array( '300' ),
			'below minimum'  => array( -1 ),
			'above maximum'  => array( 100001 ),
			'boolean'        => array( true ),
			'float'          => array( 300.0 ),
		);
	}

	/**
	 * @dataProvider provide_malformed_settings
	 */
	public function test_malformed_settings_never_break_validation_or_block( mixed $settings ): void {
		$rule     = new FakeRule( 'featured_image', Outcome::FAIL );
		$decision = $this->validator( $rule )->validate( Fixtures::context(), $settings );

		$this->assertTrue( $decision->allow );
		$this->assertSame( array(), $decision->blockers );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function provide_malformed_settings(): array {
		return array(
			'option missing'      => array( false ),
			'not an array'        => array( 'block everything' ),
			'unknown action'      => array( array( 'rules' => array( 'featured_image' => array( 'action' => 'explode' ) ) ) ),
			'rule not a map'      => array( array( 'rules' => array( 'featured_image' => 'block' ) ) ),
			'invalid global mode' => array(
				array(
					'global_mode' => 'strict',
					'rules'       => array( 'featured_image' => array( 'action' => 'warn' ) ),
				),
			),
		);
	}

	public function test_rule_exception_is_contained(): void {
		$rule = new FakeRule(
			'featured_image',
			static function (): never {
				throw new \RuntimeException( 'database exploded: secret details' );
			}
		);

		$decision = $this->validator( $rule )->validate( Fixtures::context(), Fixtures::settings( array( 'featured_image' => 'block' ) ) );

		$this->assertSame( MessageCode::RULE_EXCEPTION, $decision->warnings[0]->message_code );
		$this->assertSame( 'RuntimeException', $decision->warnings[0]->details['error'] );
		$this->assertStringNotContainsString( 'secret', $decision->warnings[0]->message, 'Exception messages are not exposed.' );
		$this->assertTrue( $decision->allow );
	}

	public function test_rule_returning_wrong_type_is_contained(): void {
		$rule = new FakeRule( 'featured_image', static fn (): string => 'not a result' );

		$decision = $this->validator( $rule )->validate( Fixtures::context(), Fixtures::settings( array( 'featured_image' => 'warn' ) ) );

		$this->assertSame( MessageCode::RULE_EXCEPTION, $decision->warnings[0]->message_code );
	}

	public function test_rule_returning_another_rules_result_is_rejected(): void {
		$rule = new FakeRule( 'featured_image', static fn (): RuleResult => RuleResult::pass( 'other_rule', 'other_rule.ok' ) );

		$decision = $this->validator( $rule )->validate(
			Fixtures::context(),
			Fixtures::settings( array( 'featured_image' => 'block' ), array( 'unknown_policy' => 'block' ) )
		);

		$this->assertSame( MessageCode::INVALID_RESULT, $decision->blockers[0]->message_code );
		$this->assertSame( 'featured_image', $decision->blockers[0]->rule_id );
	}

	public function test_rules_see_the_proposed_context(): void {
		$rule = new FakeRule(
			'excerpt',
			static fn ( $context ): RuleResult => '' === $context->excerpt->value
				? RuleResult::fail( 'excerpt', 'excerpt.missing', 'Add an excerpt.' )
				: RuleResult::pass( 'excerpt', 'excerpt.present' )
		);
		$validator = $this->validator( $rule );
		$settings  = Fixtures::settings( array( 'excerpt' => 'block' ) );

		$cleared = $validator->validate( Fixtures::context( array( 'excerpt' => Field::proposed( '' ) ) ), $settings );
		$kept    = $validator->validate( Fixtures::context( array( 'excerpt' => Field::stored( 'Saved excerpt' ) ) ), $settings );

		$this->assertFalse( $cleared->allow, 'An explicit clear in the request is validated, not the saved value.' );
		$this->assertTrue( $kept->allow );
	}

	public function test_decisions_are_cached_per_context_and_settings(): void {
		$rule      = new FakeRule( 'featured_image', Outcome::FAIL );
		$validator = $this->validator( $rule );
		$settings  = Fixtures::settings( array( 'featured_image' => 'block' ) );

		$first  = $validator->validate( Fixtures::context(), $settings );
		$second = $validator->validate( Fixtures::context(), $settings );
		$this->assertSame( $first, $second );
		$this->assertSame( 1, $rule->calls, 'Same proposed state in the same request is evaluated once.' );

		$validator->validate( Fixtures::context( array( 'title' => Field::proposed( 'Changed' ) ) ), $settings );
		$this->assertSame( 2, $rule->calls, 'A different proposed state is never served from the cache.' );

		$validator->validate( Fixtures::context(), Fixtures::settings( array( 'featured_image' => 'warn' ) ) );
		$this->assertSame( 3, $rule->calls, 'Different settings are never served from the cache.' );
	}

	public function test_policy_version_tracks_settings_and_ignores_rule_order(): void {
		$a = Fixtures::settings(
			array(
				'one' => 'warn',
				'two' => 'block',
			)
		);
		$b = Fixtures::settings(
			array(
				'two' => 'block',
				'one' => 'warn',
			)
		);
		$c = Fixtures::settings(
			array(
				'one' => 'block',
				'two' => 'block',
			)
		);

		$this->assertMatchesRegularExpression( '/^[0-9a-f]{12}$/', Validator::policy_version( $a ) );
		$this->assertSame( Validator::policy_version( $a ), Validator::policy_version( $b ) );
		$this->assertNotSame( Validator::policy_version( $a ), Validator::policy_version( $c ) );
	}

	public function test_summary_is_redacted(): void {
		$rule     = new FakeRule(
			'title',
			static fn (): RuleResult => RuleResult::fail( 'title', 'title.too_short', 'Title "Top secret plan" is too short.', array( 'actual' => 'Top secret plan' ) )
		);
		$context  = Fixtures::context(
			array(
				'post_id'  => 42,
				'actor_id' => 7,
				'title'    => Field::proposed( 'Top secret plan' ),
				'content'  => Field::proposed( 'Confidential body text' ),
			)
		);
		$decision = $this->validator( $rule )->validate( $context, Fixtures::settings( array( 'title' => 'block' ) ) );
		$summary  = $decision->summary( $context );
		$encoded  = (string) json_encode( $summary );

		$this->assertStringNotContainsString( 'secret', $encoded );
		$this->assertStringNotContainsString( 'Confidential', $encoded );
		$this->assertSame( ValidationDecision::CONTRACT_VERSION, $summary['contract_version'] );
		$this->assertFalse( $summary['allow'] );
		$this->assertSame( 42, $summary['post_id'] );
		$this->assertSame(
			array(
				array(
					'rule_id'      => 'title',
					'outcome'      => 'fail',
					'message_code' => 'title.too_short',
				),
			),
			$summary['blockers']
		);
	}
}
