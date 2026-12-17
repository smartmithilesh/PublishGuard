<?php
/**
 * Registry of available rules.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Holds rules by ID.
 *
 * Registration never throws: in a WordPress request an exception from one
 * extension would stop every later registration and could break saving.
 * Rejected registrations are recorded instead, and the first rule registered
 * under an ID keeps it. After lock() nothing can be added, so the rule set
 * is fixed for the rest of the request.
 */
final class RuleRegistry {

	/**
	 * Registered rules keyed by ID.
	 *
	 * @var array<string, RuleInterface>
	 */
	private array $rules = array();

	/**
	 * Rejected registrations.
	 *
	 * @var list<array{id: string, reason: string}>
	 */
	private array $rejections = array();

	/**
	 * Whether registration is closed.
	 *
	 * @var bool
	 */
	private bool $locked = false;

	/**
	 * Register a rule.
	 *
	 * @param RuleInterface $rule Rule.
	 * @return bool Whether the rule was registered.
	 */
	public function register( RuleInterface $rule ): bool {
		$id = $rule->id();

		if ( $this->locked ) {
			return $this->reject( $id, MessageCode::REJECT_LOCKED );
		}

		if ( ! Identifier::is_key( $id ) ) {
			return $this->reject( $id, MessageCode::REJECT_INVALID_ID );
		}

		if ( isset( $this->rules[ $id ] ) ) {
			return $this->reject( $id, MessageCode::REJECT_DUPLICATE );
		}

		$this->rules[ $id ] = $rule;

		return true;
	}

	/**
	 * Close registration.
	 *
	 * @return void
	 */
	public function lock(): void {
		$this->locked = true;
	}

	/**
	 * Whether registration is closed.
	 *
	 * @return bool
	 */
	public function is_locked(): bool {
		return $this->locked;
	}

	/**
	 * Rule registered under an ID, or null.
	 *
	 * @param string $id Rule ID.
	 * @return RuleInterface|null
	 */
	public function get( string $id ): ?RuleInterface {
		return $this->rules[ $id ] ?? null;
	}

	/**
	 * Registered rule IDs, sorted.
	 *
	 * @return list<string>
	 */
	public function ids(): array {
		$ids = array_keys( $this->rules );
		sort( $ids );

		return $ids;
	}

	/**
	 * Rejected registrations, in order.
	 *
	 * @return list<array{id: string, reason: string}>
	 */
	public function rejections(): array {
		return $this->rejections;
	}

	/**
	 * Record a rejection.
	 *
	 * @param string $id     Rule ID as given.
	 * @param string $reason MessageCode::REJECT_* value.
	 * @return false
	 */
	private function reject( string $id, string $reason ): bool {
		$this->rejections[] = array(
			'id'     => substr( $id, 0, 64 ),
			'reason' => $reason,
		);

		return false;
	}
}
