<?php
/**
 * R08: tags required.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Rules;

defined( 'ABSPATH' ) || exit;

/**
 * At least min_count tags.
 */
final class TagsRule extends TermCountCheck {

	public const ID = 'tags_required';

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function label(): string {
		return __( 'Tags are added', 'publishguard' );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function taxonomy(): string {
		return 'post_tag';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int  $minimum          Required count.
	 * @param bool $default_excluded Unused: tags have no default.
	 */
	protected function failure_message( int $minimum, bool $default_excluded ): string {
		unset( $default_excluded );

		return sprintf(
			/* translators: %d: minimum number of tags. */
			_n( 'Add at least %d tag.', 'Add at least %d tags.', $minimum, 'publishguard' ),
			$minimum
		);
	}
}
