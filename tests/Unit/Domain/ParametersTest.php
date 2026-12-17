<?php
/**
 * Rule parameter specification tests.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PublishGuard\Domain\ParameterSpec;
use PublishGuard\Domain\Parameters;

/**
 * @covers \PublishGuard\Domain\ParameterSpec
 * @covers \PublishGuard\Domain\Parameters
 */
final class ParametersTest extends TestCase {

	public function test_integer_bounds_are_inclusive_and_strict(): void {
		$spec = ParameterSpec::integer( 10, 1, 100 );

		$this->assertTrue( $spec->accepts( 1 ) );
		$this->assertTrue( $spec->accepts( 100 ) );
		$this->assertFalse( $spec->accepts( 0 ) );
		$this->assertFalse( $spec->accepts( 101 ) );
		$this->assertFalse( $spec->accepts( '10' ) );
		$this->assertFalse( $spec->accepts( 10.0 ) );
		$this->assertFalse( $spec->accepts( true ) );
	}

	public function test_boolean_string_and_choice(): void {
		$this->assertTrue( ParameterSpec::boolean( false )->accepts( true ) );
		$this->assertFalse( ParameterSpec::boolean( false )->accepts( 1 ) );

		$string = ParameterSpec::string( '', 5 );
		$this->assertTrue( $string->accepts( 'abcde' ) );
		$this->assertFalse( $string->accepts( 'abcdef' ) );

		$choice = ParameterSpec::choice( array( 'count', 'ignore' ), 'count' );
		$this->assertTrue( $choice->accepts( 'ignore' ) );
		$this->assertFalse( $choice->accepts( 'other' ) );
	}

	/**
	 * @dataProvider provide_inconsistent_specs
	 */
	public function test_inconsistent_specs_are_rejected( \Closure $make ): void {
		$this->expectException( \InvalidArgumentException::class );
		$make();
	}

	/**
	 * @return array<string, array{\Closure}>
	 */
	public static function provide_inconsistent_specs(): array {
		return array(
			'default below minimum'   => array( static fn () => ParameterSpec::integer( 0, 1, 10 ) ),
			'minimum above maximum'   => array( static fn () => ParameterSpec::integer( 5, 10, 1 ) ),
			'default too long'        => array( static fn () => ParameterSpec::string( 'abcdef', 5 ) ),
			'string bound too large'  => array( static fn () => ParameterSpec::string( '', 5000 ) ),
			'default not a choice'    => array( static fn () => ParameterSpec::choice( array( 'a', 'b' ), 'c' ) ),
			'duplicate choices'       => array( static fn () => ParameterSpec::choice( array( 'a', 'a' ), 'a' ) ),
			'choice not a key'        => array( static fn () => ParameterSpec::choice( array( 'Not A Key' ), 'Not A Key' ) ),
		);
	}

	public function test_resolve_fills_defaults_reports_invalid_and_ignores_unknown(): void {
		$specs = array(
			'min_width'  => ParameterSpec::integer( 1200, 1 ),
			'min_height' => ParameterSpec::integer( 630, 1 ),
			'strict'     => ParameterSpec::boolean( false ),
		);

		$resolved = Parameters::resolve(
			$specs,
			array(
				'min_width'  => 0,
				'strict'     => true,
				'from_newer' => 'ignored',
			)
		);

		$this->assertSame( array( 'min_width' ), $resolved['invalid'] );
		$this->assertSame(
			array(
				'min_height' => 630,
				'strict'     => true,
			),
			$resolved['values']
		);
	}

	public function test_resolve_rejects_malformed_specification(): void {
		$this->expectException( \InvalidArgumentException::class );
		Parameters::resolve( array( 'min' => 'not a spec' ), array() );
	}
}
