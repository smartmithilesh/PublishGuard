<?php
/**
 * One effective value in a validation context, with its provenance.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable value plus where it came from. See Provenance for the meanings.
 *
 * Type checks for each field happen in ValidationContext, which knows what
 * each field must hold.
 */
final readonly class Field {

	/**
	 * Constructor.
	 *
	 * @param mixed      $value      Effective value; null only when unknown.
	 * @param Provenance $provenance Where the value came from.
	 * @throws \InvalidArgumentException When the value and provenance disagree.
	 */
	public function __construct(
		public mixed $value = null,
		public Provenance $provenance = Provenance::UNKNOWN,
	) {
		if ( ( Provenance::UNKNOWN === $provenance ) !== ( null === $value ) ) {
			throw new \InvalidArgumentException( 'A field is unknown exactly when its value is null.' );
		}
	}

	/**
	 * Value supplied by the request being validated (including explicit clears).
	 *
	 * @param mixed $value Non-null value.
	 * @return self
	 */
	public static function proposed( mixed $value ): self {
		return new self( $value, Provenance::PROPOSED );
	}

	/**
	 * Value absent from the request; the saved value is effective.
	 *
	 * @param mixed $value Non-null value.
	 * @return self
	 */
	public static function stored( mixed $value ): self {
		return new self( $value, Provenance::STORED );
	}

	/**
	 * Value that could not be determined.
	 *
	 * @return self
	 */
	public static function unknown(): self {
		return new self();
	}

	/**
	 * Whether the effective value is known.
	 *
	 * @return bool
	 */
	public function is_known(): bool {
		return Provenance::UNKNOWN !== $this->provenance;
	}
}
