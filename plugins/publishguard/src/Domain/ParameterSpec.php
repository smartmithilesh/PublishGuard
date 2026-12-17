<?php
/**
 * Specification of one rule parameter.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Immutable parameter specification with a default and strict bounds.
 *
 * Values are strictly typed: an INTEGER parameter accepts an int, not "12".
 * Converting submitted form strings is the settings screen's job.
 */
final readonly class ParameterSpec {

	/**
	 * Constructor; use the named factories.
	 *
	 * @param ParameterType   $type       Type.
	 * @param int|bool|string $default_value    Default value, valid for this spec.
	 * @param int|null        $min        Inclusive minimum (integers).
	 * @param int|null        $max        Inclusive maximum (integers).
	 * @param string[]        $choices    Allowed values (choices).
	 * @param int             $max_length Maximum length in bytes (strings).
	 * @throws \InvalidArgumentException When the spec is inconsistent.
	 */
	private function __construct(
		public ParameterType $type,
		public int|bool|string $default_value,
		public ?int $min = null,
		public ?int $max = null,
		public array $choices = array(),
		public int $max_length = 0,
	) {
		if ( ! $this->accepts( $default_value ) ) {
			throw new \InvalidArgumentException( 'Parameter default does not satisfy its own specification.' );
		}
	}

	/**
	 * Integer with optional inclusive bounds.
	 *
	 * @param int      $default_value Default.
	 * @param int|null $min     Inclusive minimum.
	 * @param int|null $max     Inclusive maximum.
	 * @return self
	 * @throws \InvalidArgumentException When min is greater than max.
	 */
	public static function integer( int $default_value, ?int $min = null, ?int $max = null ): self {
		if ( null !== $min && null !== $max && $min > $max ) {
			throw new \InvalidArgumentException( 'Parameter minimum exceeds maximum.' );
		}

		return new self( ParameterType::INTEGER, $default_value, $min, $max );
	}

	/**
	 * Boolean.
	 *
	 * @param bool $default_value Default.
	 * @return self
	 */
	public static function boolean( bool $default_value ): self {
		return new self( ParameterType::BOOLEAN, $default_value );
	}

	/**
	 * String of bounded length.
	 *
	 * @param string $default_value    Default.
	 * @param int    $max_length Maximum length in bytes, 1–1024.
	 * @return self
	 * @throws \InvalidArgumentException When the length bound is out of range.
	 */
	public static function string( string $default_value = '', int $max_length = 200 ): self {
		if ( $max_length < 1 || $max_length > 1024 ) {
			throw new \InvalidArgumentException( 'String parameter length must be 1–1024.' );
		}

		return new self( ParameterType::STRING, $default_value, max_length: $max_length );
	}

	/**
	 * One of a fixed list of keys.
	 *
	 * @param string[] $choices Allowed keys.
	 * @param string   $default_value Default, one of the choices.
	 * @return self
	 * @throws \InvalidArgumentException When the choices are not unique keys.
	 */
	public static function choice( array $choices, string $default_value ): self {
		if ( array() === $choices || ! array_is_list( $choices ) || count( array_unique( $choices ) ) !== count( $choices ) ) {
			throw new \InvalidArgumentException( 'Choices must be a non-empty list of unique keys.' );
		}

		foreach ( $choices as $choice ) {
			if ( ! Identifier::is_key( $choice ) ) {
				throw new \InvalidArgumentException( 'Choices must be keys.' );
			}
		}

		return new self( ParameterType::CHOICE, $default_value, choices: $choices );
	}

	/**
	 * Whether a value satisfies this specification.
	 *
	 * @param mixed $value Candidate.
	 * @return bool
	 */
	public function accepts( mixed $value ): bool {
		return match ( $this->type ) {
			ParameterType::INTEGER => is_int( $value )
				&& ( null === $this->min || $value >= $this->min )
				&& ( null === $this->max || $value <= $this->max ),
			ParameterType::BOOLEAN => is_bool( $value ),
			ParameterType::STRING  => is_string( $value ) && strlen( $value ) <= $this->max_length,
			ParameterType::CHOICE  => is_string( $value ) && in_array( $value, $this->choices, true ),
		};
	}
}
