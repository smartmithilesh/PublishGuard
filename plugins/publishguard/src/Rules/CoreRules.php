<?php
/**
 * The rules shipped with PublishGuard.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rules;

use PublishGuard\Domain\RuleInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Core rules, registered before publishguard_register_rules fires so that
 * extensions cannot take their IDs.
 */
final class CoreRules {

	/**
	 * New instances of every core rule.
	 *
	 * @return RuleInterface[]
	 */
	public static function all(): array {
		return array(
			new FeaturedImageRule(),
			new ImageDimensionsRule(),
			new ImageSizeRule(),
			new ImageFormatRule(),
			new ImageAltRule(),
			new TitleRule(),
			new ContentRule(),
			new WordCountRule(),
			new CategoriesRule(),
			new TagsRule(),
			new ExcerptRule(),
			new AuthorRule(),
		);
	}
}
