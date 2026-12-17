<?php
/**
 * Stable public values: message codes, enum values, contract versions.
 *
 * These values are stored in settings and audit data and used by integrations.
 * A failure here means a breaking change: add new values instead of renaming.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Domain;

use PHPUnit\Framework\TestCase;
use PublishGuard\Domain\Action;
use PublishGuard\Domain\Availability;
use PublishGuard\Domain\GlobalMode;
use PublishGuard\Domain\Identifier;
use PublishGuard\Domain\MessageCode;
use PublishGuard\Domain\Outcome;
use PublishGuard\Domain\Provenance;
use PublishGuard\Domain\Source;
use PublishGuard\Domain\UnknownPolicy;
use PublishGuard\Domain\ValidationContext;
use PublishGuard\Domain\ValidationDecision;
use PublishGuard\Settings\SettingsSchema;

/**
 * @coversNothing
 */
final class ContractsTest extends TestCase {

	public function test_message_codes_are_stable(): void {
		$this->assertSame(
			array(
				'RULE_NOT_REGISTERED' => 'engine.rule_not_registered',
				'INVALID_PARAMETERS'  => 'engine.invalid_parameters',
				'RULE_EXCEPTION'      => 'engine.rule_exception',
				'INVALID_RESULT'      => 'engine.invalid_result',
				'SKIP_GLOBAL_OFF'     => 'global_mode_off',
				'SKIP_POST_TYPE'      => 'post_type_not_enabled',
				'SKIP_TRANSITION'     => 'transition_not_checked',
				'REJECT_DUPLICATE'    => 'duplicate_id',
				'REJECT_INVALID_ID'   => 'invalid_id',
				'REJECT_LOCKED'       => 'registry_locked',
			),
			( new \ReflectionClass( MessageCode::class ) )->getConstants()
		);
	}

	public function test_result_message_codes_are_dotted_and_skip_codes_are_keys(): void {
		foreach ( ( new \ReflectionClass( MessageCode::class ) )->getConstants() as $name => $code ) {
			$this->assertTrue(
				str_starts_with( $name, 'SKIP_' ) || str_starts_with( $name, 'REJECT_' ) ? Identifier::is_key( $code ) : Identifier::is_dotted( $code ),
				$name
			);
		}
	}

	/**
	 * @dataProvider provide_enums
	 *
	 * @param class-string<\BackedEnum> $enum   Enum class.
	 * @param list<string>              $values Expected values in order.
	 */
	public function test_enum_values_are_stable( string $enum, array $values ): void {
		$this->assertSame( $values, array_map( static fn ( \BackedEnum $case ): string => (string) $case->value, $enum::cases() ) );
	}

	/**
	 * @return array<string, array{class-string, list<string>}>
	 */
	public static function provide_enums(): array {
		return array(
			'Outcome'       => array( Outcome::class, array( 'pass', 'fail', 'not_applicable', 'not_evaluated' ) ),
			'Action'        => array( Action::class, array( 'disabled', 'warn', 'block' ) ),
			'GlobalMode'    => array( GlobalMode::class, array( 'normal', 'warnings_only', 'off' ) ),
			'UnknownPolicy' => array( UnknownPolicy::class, array( 'warn', 'block' ) ),
			'Source'        => array( Source::class, array( 'rest', 'classic', 'core', 'cron', 'preview' ) ),
			'Provenance'    => array( Provenance::class, array( 'proposed', 'stored', 'unknown' ) ),
			'Availability'  => array( Availability::class, array( 'local', 'offloaded', 'missing', 'unknown' ) ),
		);
	}

	public function test_settings_schema_allowlists_match_engine_enums(): void {
		$values = static fn ( string $enum ): array => array_map( static fn ( \BackedEnum $case ): string => (string) $case->value, $enum::cases() );

		$this->assertSame( $values( GlobalMode::class ), SettingsSchema::GLOBAL_MODES );
		$this->assertSame( $values( Action::class ), SettingsSchema::RULE_ACTIONS );
		$this->assertSame( $values( UnknownPolicy::class ), SettingsSchema::UNKNOWN_POLICIES );
	}

	public function test_contract_versions(): void {
		$this->assertSame( 1, ValidationContext::CONTRACT_VERSION );
		$this->assertSame( 1, ValidationDecision::CONTRACT_VERSION );
		$this->assertSame( 1, SettingsSchema::SCHEMA_VERSION );
	}
}
