<?php
/**
 * Unit tests for the settings schema.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit;

use PHPUnit\Framework\TestCase;
use PublishGuard\Settings\SettingsSchema;

/**
 * @covers \PublishGuard\Settings\SettingsSchema
 */
final class SettingsSchemaTest extends TestCase {

	public function test_defaults_enable_no_rules_and_target_posts_only(): void {
		$defaults = SettingsSchema::defaults();

		$this->assertSame( array(), $defaults['rules'], 'No rule may be enabled on a fresh install.' );
		$this->assertSame( array( 'post' ), $defaults['enabled_post_types'] );
		$this->assertSame( 'normal', $defaults['global_mode'] );
		$this->assertSame( 'warn', $defaults['unknown_policy'] );
		$this->assertSame( SettingsSchema::SCHEMA_VERSION, $defaults['schema_version'] );
	}

	public function test_defaults_keep_data_on_uninstall(): void {
		$this->assertFalse( SettingsSchema::defaults()['uninstall_delete_data'] );
		$this->assertFalse( SettingsSchema::should_delete_data_on_uninstall( SettingsSchema::defaults() ) );
	}

	/**
	 * @dataProvider provide_non_array_option_values
	 */
	public function test_normalize_returns_defaults_when_option_is_missing_or_corrupt( mixed $stored ): void {
		$this->assertSame( SettingsSchema::defaults(), SettingsSchema::normalize( $stored ) );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function provide_non_array_option_values(): array {
		return array(
			'missing option (get_option false)' => array( false ),
			'null'                               => array( null ),
			'string'                             => array( 'a:1:{s:5:"rules";}' ),
			'integer'                            => array( 42 ),
		);
	}

	public function test_normalize_keeps_valid_fields_and_drops_invalid_ones(): void {
		$stored = array(
			'schema_version'     => 1,
			'enabled_post_types' => array( 'post', 'page' ),
			'global_mode'        => 'bogus',
			'unknown_policy'     => 'block',
			'rules'              => array(
				'featured_image' => array(
					'action'     => 'block',
					'parameters' => array(),
				),
				'word_count'     => array(
					'action'     => 'explode',
					'parameters' => array(),
				),
				'excerpt'        => array(
					'action'     => 'warn',
					'parameters' => array( 'nested' => array( 'not' => 'allowed' ) ),
				),
				'Bad-ID'         => array( 'action' => 'warn' ),
			),
		);

		$settings = SettingsSchema::normalize( $stored );

		$this->assertSame( array( 'post', 'page' ), $settings['enabled_post_types'] );
		$this->assertSame( 'normal', $settings['global_mode'], 'Invalid enum falls back to the default.' );
		$this->assertSame( 'block', $settings['unknown_policy'] );
		$this->assertSame(
			array(
				'featured_image' => array(
					'action'     => 'block',
					'parameters' => array(),
				),
			),
			$settings['rules'],
			'Invalid rule entries are dropped, which leaves those rules disabled.'
		);
	}

	public function test_migrate_stamps_unversioned_settings_and_is_idempotent(): void {
		$unversioned = array(
			'global_mode' => 'warnings_only',
			'rules'       => array(),
		);

		$once  = SettingsSchema::migrate( $unversioned );
		$twice = SettingsSchema::migrate( $once );

		$this->assertSame( 0, SettingsSchema::stored_version( $unversioned ) );
		$this->assertSame( SettingsSchema::SCHEMA_VERSION, $once['schema_version'] );
		$this->assertSame( 'warnings_only', $once['global_mode'] );
		$this->assertSame( $once, $twice );
	}

	public function test_migrate_leaves_newer_schema_untouched(): void {
		$future = array(
			'schema_version' => SettingsSchema::SCHEMA_VERSION + 1,
			'new_field'      => array( 'kept' ),
		);

		$this->assertSame( $future, SettingsSchema::migrate( $future ) );
	}

	public function test_sanitize_accepts_valid_payload_and_canonicalizes_post_types(): void {
		$result = SettingsSchema::sanitize(
			array(
				'enabled_post_types'    => array( 'Post', ' page ', 'post' ),
				'global_mode'           => 'warnings_only',
				'unknown_policy'        => 'block',
				'uninstall_delete_data' => true,
				'rules'                 => array(
					'image_dimensions' => array(
						'action'     => 'warn',
						'parameters' => array(
							'min_width'  => 1200,
							'min_height' => 630,
						),
					),
				),
			),
			SettingsSchema::defaults()
		);

		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( array( 'post', 'page' ), $result['settings']['enabled_post_types'] );
		$this->assertSame( 'warnings_only', $result['settings']['global_mode'] );
		$this->assertSame( 'block', $result['settings']['unknown_policy'] );
		$this->assertTrue( $result['settings']['uninstall_delete_data'] );
		$this->assertSame( 'warn', $result['settings']['rules']['image_dimensions']['action'] );
		$this->assertSame( 1200, $result['settings']['rules']['image_dimensions']['parameters']['min_width'] );
	}

	public function test_sanitize_keeps_fields_missing_from_the_payload(): void {
		$previous                = SettingsSchema::defaults();
		$previous['global_mode'] = 'off';

		$result = SettingsSchema::sanitize( array( 'unknown_policy' => 'block' ), $previous );

		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( 'off', $result['settings']['global_mode'] );
		$this->assertSame( 'block', $result['settings']['unknown_policy'] );
	}

	public function test_sanitize_ignores_submitted_schema_version(): void {
		$result = SettingsSchema::sanitize( array( 'schema_version' => 999 ), SettingsSchema::defaults() );

		$this->assertSame( SettingsSchema::SCHEMA_VERSION, $result['settings']['schema_version'] );
	}

	/**
	 * @dataProvider provide_checkbox_values
	 */
	public function test_sanitize_accepts_checkbox_values( mixed $submitted, bool $expected ): void {
		$result = SettingsSchema::sanitize( array( 'uninstall_delete_data' => $submitted ), SettingsSchema::defaults() );

		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( $expected, $result['settings']['uninstall_delete_data'] );
	}

	/**
	 * @return array<string, array{mixed, bool}>
	 */
	public static function provide_checkbox_values(): array {
		return array(
			'string 1' => array( '1', true ),
			'string 0' => array( '0', false ),
			'int 1'    => array( 1, true ),
			'bool'     => array( false, false ),
		);
	}

	/**
	 * Any invalid field rejects the whole submission, so a half-applied
	 * configuration can never be stored.
	 *
	 * @dataProvider provide_invalid_payloads
	 */
	public function test_sanitize_rejects_whole_payload_on_any_invalid_field( mixed $input, string $error ): void {
		$previous                = SettingsSchema::defaults();
		$previous['global_mode'] = 'warnings_only';

		$result = SettingsSchema::sanitize( $input, $previous );

		$this->assertSame( $previous, $result['settings'], 'Previous settings must be kept unchanged.' );
		$this->assertContains( $error, $result['errors'] );
	}

	/**
	 * @return array<string, array{mixed, string}>
	 */
	public static function provide_invalid_payloads(): array {
		$rule = static fn ( array $entry ): array => array(
			'global_mode' => 'normal',
			'rules'       => array( 'featured_image' => $entry ),
		);

		return array(
			'payload not an array'          => array( 'global_mode=off', 'invalid_payload' ),
			'unknown global mode'           => array( array( 'global_mode' => 'block' ), 'invalid_global_mode' ),
			'global mode wrong type'        => array( array( 'global_mode' => array( 'normal' ) ), 'invalid_global_mode' ),
			'unknown unknown_policy'        => array( array( 'unknown_policy' => 'disabled' ), 'invalid_unknown_policy' ),
			'post types not a list'         => array( array( 'enabled_post_types' => 'post' ), 'invalid_post_types' ),
			'nested post type'              => array( array( 'enabled_post_types' => array( array( 'post' ) ) ), 'invalid_post_types' ),
			'post type with markup'         => array( array( 'enabled_post_types' => array( '<script>' ) ), 'invalid_post_types' ),
			'post type over 20 chars'       => array( array( 'enabled_post_types' => array( str_repeat( 'a', 21 ) ) ), 'invalid_post_types' ),
			'uninstall flag free text'      => array( array( 'uninstall_delete_data' => 'yes' ), 'invalid_uninstall_delete_data' ),
			'rules not a map'               => array( array( 'rules' => 'featured_image' ), 'invalid_rules' ),
			'rule id not an identifier'     => array( array( 'rules' => array( 'Featured Image' => array( 'action' => 'warn' ) ) ), 'invalid_rules' ),
			'rule id numeric'               => array( array( 'rules' => array( array( 'action' => 'warn' ) ) ), 'invalid_rules' ),
			'rule action unknown'           => array( $rule( array( 'action' => 'error' ) ), 'invalid_rules' ),
			'rule action missing'           => array( $rule( array( 'parameters' => array() ) ), 'invalid_rules' ),
			'nested rule parameter'         => array(
				$rule(
					array(
						'action'     => 'warn',
						'parameters' => array( 'min' => array( 1 ) ),
					)
				),
				'invalid_rules',
			),
			'non-finite rule parameter'     => array(
				$rule(
					array(
						'action'     => 'warn',
						'parameters' => array( 'min' => NAN ),
					)
				),
				'invalid_rules',
			),
			'oversized rule parameter'      => array(
				$rule(
					array(
						'action'     => 'warn',
						'parameters' => array( 'label' => str_repeat( 'x', SettingsSchema::MAX_STRING_LENGTH + 1 ) ),
					)
				),
				'invalid_rules',
			),
			'too many rules'                => array(
				array(
					'rules' => array_fill_keys(
						array_map( static fn ( int $i ): string => 'rule_' . $i, range( 0, SettingsSchema::MAX_RULES ) ),
						array( 'action' => 'warn' )
					),
				),
				'invalid_rules',
			),
		);
	}

	/**
	 * Uninstall must only delete data on an explicit, stored boolean opt-in.
	 *
	 * @dataProvider provide_uninstall_flags
	 */
	public function test_uninstall_deletes_data_only_on_explicit_opt_in( mixed $stored, bool $expected ): void {
		$this->assertSame( $expected, SettingsSchema::should_delete_data_on_uninstall( $stored ) );
	}

	/**
	 * @return array<string, array{mixed, bool}>
	 */
	public static function provide_uninstall_flags(): array {
		return array(
			'explicit true'  => array( array( 'uninstall_delete_data' => true ), true ),
			'false'          => array( array( 'uninstall_delete_data' => false ), false ),
			'string 1'       => array( array( 'uninstall_delete_data' => '1' ), false ),
			'int 1'          => array( array( 'uninstall_delete_data' => 1 ), false ),
			'flag missing'   => array( array(), false ),
			'option missing' => array( false, false ),
		);
	}
}
