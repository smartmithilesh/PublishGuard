<?php
/**
 * Opt-in data removal on uninstall.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard;

use PublishGuard\Settings\SettingsRepository;
use PublishGuard\Settings\SettingsSchema;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes plugin data only on sites whose administrator opted in.
 */
final class Uninstaller {

	private const SITE_BATCH = 100;

	/**
	 * Uninstall every site this installation covers.
	 *
	 * Settings are per site, so on multisite each site's own opt-in decides.
	 *
	 * @return void
	 */
	public static function run(): void {
		if ( ! is_multisite() ) {
			self::uninstall_site();
			return;
		}

		$offset = 0;
		do {
			$site_ids = get_sites(
				array(
					'fields'                 => 'ids',
					'number'                 => self::SITE_BATCH,
					'offset'                 => $offset,
					'update_site_meta_cache' => false,
				)
			);

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::uninstall_site();
				restore_current_blog();
			}

			$offset    += self::SITE_BATCH;
			$batch_full = count( $site_ids ) === self::SITE_BATCH;
		} while ( $batch_full );
	}

	/**
	 * Remove the current site's data if, and only if, it opted in.
	 *
	 * @return bool Whether data was deleted.
	 */
	public static function uninstall_site(): bool {
		if ( ! SettingsSchema::should_delete_data_on_uninstall( get_option( SettingsRepository::OPTION, false ) ) ) {
			return false;
		}

		delete_option( SettingsRepository::OPTION );
		delete_option( Lifecycle::VERSION_OPTION );
		delete_post_meta_by_key( \PublishGuard\Publishing\Notices::META_KEY );

		return true;
	}
}
