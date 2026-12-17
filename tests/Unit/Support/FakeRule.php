<?php
/**
 * Scriptable rule for engine tests.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Support;

use PublishGuard\Domain\Outcome;
use PublishGuard\Domain\ParameterSpec;
use PublishGuard\Domain\RuleInterface;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationContext;

/**
 * Returns a fixed outcome, or whatever a closure returns, and counts calls.
 */
final class FakeRule implements RuleInterface {

	public int $calls = 0;

	/** @var array<string, int|bool|string>|null */
	public ?array $last_parameters = null;

	/**
	 * @param string                       $id         Rule ID.
	 * @param Outcome|\Closure             $behaviour  Outcome to return, or closure( context, parameters ).
	 * @param array<string, ParameterSpec> $parameters Parameter specs.
	 */
	public function __construct(
		private string $id,
		private Outcome|\Closure $behaviour = Outcome::PASS,
		private array $parameters = array(),
	) {
	}

	public function id(): string {
		return $this->id;
	}

	public function label(): string {
		return 'Fake ' . $this->id;
	}

	public function parameters(): array {
		return $this->parameters;
	}

	public function evaluate( ValidationContext $context, array $parameters ): RuleResult {
		++$this->calls;
		$this->last_parameters = $parameters;

		if ( $this->behaviour instanceof \Closure ) {
			return ( $this->behaviour )( $context, $parameters );
		}

		$code = $this->id . '.' . $this->behaviour->value;

		return match ( $this->behaviour ) {
			Outcome::PASS           => RuleResult::pass( $this->id, $code ),
			Outcome::FAIL           => RuleResult::fail( $this->id, $code, 'Failed.', array( 'expected' => 1, 'actual' => 0 ) ),
			Outcome::NOT_APPLICABLE => RuleResult::not_applicable( $this->id, $code ),
			Outcome::NOT_EVALUATED  => RuleResult::not_evaluated( $this->id, $code, 'Unknown.' ),
		};
	}
}
