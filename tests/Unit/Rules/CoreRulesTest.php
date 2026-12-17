<?php
/**
 * Registration contract of the core rules.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Rules;

use PHPUnit\Framework\TestCase;
use PublishGuard\Domain\Parameters;
use PublishGuard\Domain\RuleRegistry;
use PublishGuard\Rules\CoreRules;

/**
 * @covers \PublishGuard\Rules\CoreRules
 */
final class CoreRulesTest extends TestCase {

	/**
	 * Rule IDs are stored in settings: never rename or reuse them.
	 */
	private const IDS = array(
		'author_required',
		'categories_required',
		'content_min_words',
		'content_required',
		'excerpt_required',
		'featured_image',
		'image_alt',
		'image_dimensions',
		'image_file_size',
		'image_format',
		'tags_required',
		'title_required',
	);

	public function test_core_rules_register_with_stable_unique_ids_and_valid_defaults(): void {
		$registry = new RuleRegistry();
		foreach ( CoreRules::all() as $rule ) {
			$this->assertTrue( $registry->register( $rule ), $rule->id() );
			$this->assertSame( array(), Parameters::resolve( $rule->parameters(), array() )['invalid'], $rule->id() );
			$this->assertNotSame( '', $rule->label() );
		}

		$this->assertSame( self::IDS, $registry->ids() );
		$this->assertSame( array(), $registry->rejections() );
	}

	public function test_core_rules_are_fresh_instances(): void {
		$this->assertNotSame( CoreRules::all()[0], CoreRules::all()[0] );
	}
}
