<?php
/**
 * Settings form translation: strict typing, no silent loss, atomic errors.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Admin;

use PHPUnit\Framework\TestCase;
use PublishGuard\Admin\SettingsForm;
use PublishGuard\Domain\ParameterSpec;
use PublishGuard\Rules\CoreRules;
use PublishGuard\Settings\SettingsSchema;

final class SettingsFormTest extends TestCase {

	/**
	 * Core rule specs, as the screen builds them.
	 *
	 * @return array<string, array<string, ParameterSpec>>
	 */
	private static function specs(): array {
		$specs = array();
		foreach ( CoreRules::all() as $rule ) {
			$specs[ $rule->id() ] = $rule->parameters();
		}
		ksort( $specs );

		return $specs;
	}

	/**
	 * A complete valid submission.
	 *
	 * @return array<string, mixed>
	 */
	private static function form(): array {
		return array(
			'form'                  => '1',
			'enabled_post_types'    => array( 'post', 'page' ),
			'global_mode'           => 'normal',
			'unknown_policy'        => 'warn',
			'uninstall_delete_data' => '1',
			'rules'                 => array(
				'title_required'      => array( 'action' => 'block' ),
				'image_dimensions'    => array(
					'action'     => 'warn',
					'parameters' => array(
						'min_width'  => '1600',
						'min_height' => ' 900 ',
					),
				),
				'categories_required' => array(
					'action'     => 'block',
					'parameters' => array(
						'min_count'              => '2',
						'count_default_category' => '1',
					),
				),
				'image_format'        => array(
					'action'     => 'disabled',
					'parameters' => array(
						'allow_jpeg' => '1',
						'allow_png'  => '0',
						'allow_webp' => '1',
						'allow_avif' => '1',
						'allow_gif'  => '0',
					),
				),
			),
		);
	}

	public function test_valid_form_becomes_canonical_settings(): void {
		$result = SettingsForm::to_input( self::form(), self::specs(), SettingsSchema::defaults() );
		$this->assertSame( array(), $result['errors'] );

		$input = $result['input'];
		$this->assertSame( array( 'post', 'page' ), $input['enabled_post_types'] );
		$this->assertTrue( $input['uninstall_delete_data'] );
		$this->assertSame(
			array(
				'action'     => 'warn',
				'parameters' => array(
					'min_width'  => 1600,
					'min_height' => 900,
				),
			),
			$input['rules']['image_dimensions']
		);
		$this->assertSame( 2, $input['rules']['categories_required']['parameters']['min_count'] );
		$this->assertTrue( $input['rules']['categories_required']['parameters']['count_default_category'] );
		$this->assertFalse( $input['rules']['image_format']['parameters']['allow_png'] );

		// Rules not in the submission get no entry (no entry means disabled).
		$this->assertSame( array( 'categories_required', 'image_dimensions', 'image_format', 'title_required' ), self::sorted( array_keys( $input['rules'] ) ) );
		$this->assertSame(
			array(
				'action'     => 'block',
				'parameters' => array(),
			),
			$input['rules']['title_required']
		);

		$saved = SettingsSchema::sanitize( $input, SettingsSchema::defaults() );
		$this->assertSame( array(), $saved['errors'] );
		$this->assertSame( $input['rules'], $saved['settings']['rules'] );
	}

	public function test_unchecked_boxes_mean_off_and_no_post_types_means_none(): void {
		$form = self::form();
		unset( $form['uninstall_delete_data'], $form['enabled_post_types'] );
		$form['rules']['categories_required']['parameters']['count_default_category'] = '0';

		$result = SettingsForm::to_input( $form, self::specs(), SettingsSchema::defaults() );
		$this->assertSame( array(), $result['errors'] );
		$this->assertFalse( $result['input']['uninstall_delete_data'] );
		$this->assertSame( array(), $result['input']['enabled_post_types'] );
		$this->assertFalse( $result['input']['rules']['categories_required']['parameters']['count_default_category'] );
	}

	public function test_hidden_zero_followed_by_checkbox_one_is_on(): void {
		// PHP keeps the last of duplicate names: hidden '0' then checkbox '1' arrive as '1'.
		$spec = ParameterSpec::boolean( false );
		$this->assertTrue( SettingsForm::convert( '1', $spec )['value'] );
		$this->assertFalse( SettingsForm::convert( '0', $spec )['value'] );
		$this->assertNotNull( SettingsForm::convert( null, $spec )['error'] );
		$this->assertNotNull( SettingsForm::convert( 'yes', $spec )['error'] );
		$this->assertNotNull( SettingsForm::convert( array( '1' ), $spec )['error'] );
	}

	/**
	 * @dataProvider provide_invalid_integers
	 *
	 * @param mixed $value Submitted value.
	 */
	public function test_integers_are_strict_and_never_clamped( mixed $value ): void {
		$result = SettingsForm::convert( $value, ParameterSpec::integer( 300, 1, 100000 ) );
		$this->assertNull( $result['value'] );
		$this->assertSame( 'Enter a whole number from 1 to 100000.', $result['error'] );
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function provide_invalid_integers(): array {
		return array(
			'below minimum'   => array( '0' ),
			'above maximum'   => array( '100001' ),
			'negative'        => array( '-5' ),
			'decimal'         => array( '12.5' ),
			'exponent'        => array( '1e3' ),
			'hex'             => array( '0x10' ),
			'text'            => array( 'many' ),
			'empty'           => array( '' ),
			'null'            => array( null ),
			'array'           => array( array( '5' ) ),
			'huge'            => array( '99999999999999999999' ),
			'script'          => array( '<script>alert(1)</script>' ),
			'sql'             => array( "1' OR '1'='1" ),
			'trailing junk'   => array( '300px' ),
			'internal spaces' => array( '3 00' ),
		);
	}

	public function test_integer_boundaries_are_inclusive(): void {
		$spec = ParameterSpec::integer( 300, 1, 100000 );
		$this->assertSame( 1, SettingsForm::convert( '1', $spec )['value'] );
		$this->assertSame( 100000, SettingsForm::convert( '100000', $spec )['value'] );
	}

	public function test_choice_and_string_parameters(): void {
		$choice = ParameterSpec::choice( array( 'small', 'large' ), 'small' );
		$this->assertSame( 'large', SettingsForm::convert( 'large', $choice )['value'] );
		$this->assertNotNull( SettingsForm::convert( 'LARGE', $choice )['error'] );

		$string = ParameterSpec::string( '', 5 );
		$this->assertSame( 'abc', SettingsForm::convert( 'abc', $string )['value'] );
		$this->assertSame( 'Enter at most 5 characters.', SettingsForm::convert( 'abcdef', $string )['error'] );
	}

	/**
	 * @dataProvider provide_invalid_forms
	 *
	 * @param \Closure $mutate Changes a valid form.
	 * @param string   $field  Expected error field.
	 */
	public function test_invalid_submissions_report_the_field( \Closure $mutate, string $field ): void {
		$result = SettingsForm::to_input( $mutate( self::form() ), self::specs(), SettingsSchema::defaults() );
		$this->assertContains( $field, array_column( $result['errors'], 'field' ) );
	}

	/**
	 * @return array<string, array{\Closure, string}>
	 */
	public static function provide_invalid_forms(): array {
		return array(
			'unknown global mode'    => array( static fn ( array $f ): array => array( 'global_mode' => 'panic' ) + $f, 'global_mode' ),
			'missing global mode'    => array(
				static function ( array $f ): array {
					unset( $f['global_mode'] );
					return $f;
				},
				'global_mode',
			),
			'unknown policy'         => array( static fn ( array $f ): array => array( 'unknown_policy' => array( 'block' ) ) + $f, 'unknown_policy' ),
			'post types not a list'  => array( static fn ( array $f ): array => array( 'enabled_post_types' => array( 'x' => 'post' ) ) + $f, 'enabled_post_types' ),
			'post types a string'    => array( static fn ( array $f ): array => array( 'enabled_post_types' => 'post' ) + $f, 'enabled_post_types' ),
			'unknown action'         => array(
				static function ( array $f ): array {
					$f['rules']['title_required']['action'] = 'delete';
					return $f;
				},
				'rules.title_required.action',
			),
			'out-of-range parameter' => array(
				static function ( array $f ): array {
					$f['rules']['image_dimensions']['parameters']['min_width'] = '20001';
					return $f;
				},
				'rules.image_dimensions.min_width',
			),
			'unregistered rule'      => array(
				static function ( array $f ): array {
					$f['rules']['evil_rule'] = array( 'action' => 'block' );
					return $f;
				},
				'rules',
			),
		);
	}

	public function test_errors_are_collected_together(): void {
		$form                                                   = self::form();
		$form['global_mode']                                    = 'x';
		$form['rules']['image_dimensions']['parameters']['min_width'] = 'x';
		$form['rules']['tags_required']                         = array(
			'action'     => 'block',
			'parameters' => array( 'min_count' => '0' ),
		);

		$fields = array_column( SettingsForm::to_input( $form, self::specs(), SettingsSchema::defaults() )['errors'], 'field' );
		$this->assertSame( array( 'global_mode', 'rules.image_dimensions.min_width', 'rules.tags_required.min_count' ), $fields );
	}

	public function test_rules_not_registered_now_keep_their_stored_settings(): void {
		$previous                         = SettingsSchema::defaults();
		$previous['rules']['acme_seo']    = array(
			'action'     => 'block',
			'parameters' => array( 'max' => 60 ),
		);
		$previous['rules']['image_alt']   = array(
			'action'     => 'block',
			'parameters' => array(),
		);

		$previous['rules']['image_dimensions'] = array(
			'action'     => 'block',
			'parameters' => array(
				'min_width'  => 2000,
				'min_height' => 999999,
			),
		);

		$form = self::form();
		unset( $form['rules']['image_dimensions']['parameters']['min_height'] );

		$result = SettingsForm::to_input( $form, self::specs(), $previous );
		$this->assertSame( array(), $result['errors'] );
		$this->assertSame( $previous['rules']['acme_seo'], $result['input']['rules']['acme_seo'] );
		// A registered rule missing from the submission keeps its stored entry.
		$this->assertSame( $previous['rules']['image_alt'], $result['input']['rules']['image_alt'] );
		// A missing parameter keeps the stored value only while it is still valid (999999 > 20000).
		$this->assertSame(
			array(
				'min_width'  => 1600,
				'min_height' => 630,
			),
			$result['input']['rules']['image_dimensions']['parameters']
		);
	}

	/**
	 * Sorted copy.
	 *
	 * @param string[] $values Values.
	 * @return string[]
	 */
	private static function sorted( array $values ): array {
		sort( $values );
		return $values;
	}

	public function test_non_array_form_is_rejected(): void {
		$result = SettingsForm::to_input( 'publishguard', self::specs(), SettingsSchema::defaults() );
		$this->assertSame( array(), $result['input'] );
		$this->assertSame( 'form', $result['errors'][0]['field'] );
	}
}
