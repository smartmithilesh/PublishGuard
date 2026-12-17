<?php
/**
 * Builders for engine test fixtures.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Support;

use PublishGuard\Domain\Source;
use PublishGuard\Domain\ValidationContext;
use PublishGuard\Settings\SettingsSchema;

/**
 * Fixture builders. Defaults describe a draft post being published over REST.
 */
final class Fixtures {

	/**
	 * @param array<string, mixed> $args ValidationContext named arguments to override.
	 */
	public static function context( array $args = array() ): ValidationContext {
		return new ValidationContext(
			...array_merge(
				array(
					'post_type'        => 'post',
					'previous_status'  => 'draft',
					'requested_status' => 'publish',
					'source'           => Source::REST,
					'correlation_id'   => 'test-request-1',
				),
				$args
			)
		);
	}

	/**
	 * Settings with the given rules ({id: action} or {id: {action, parameters}}).
	 *
	 * @param array<string, string|array<string, mixed>> $rules     Rules.
	 * @param array<string, mixed>                       $overrides Other settings.
	 * @return array<string, mixed>
	 */
	public static function settings( array $rules = array(), array $overrides = array() ): array {
		$settings          = array_merge( SettingsSchema::defaults(), $overrides );
		$settings['rules'] = array_map(
			static fn ( string|array $rule ): array => is_string( $rule )
				? array(
					'action'     => $rule,
					'parameters' => array(),
				)
				: $rule + array( 'parameters' => array() ),
			$rules
		);

		return $settings;
	}
}
