<?php
/**
 * Checks run by tests/wordpress/smoke.php after WordPress is loaded.
 *
 * Output is TAP-like: "ok N - ..." / "not ok N - ...", then "1..N".
 *
 * @package PublishGuard
 */

declare(strict_types=1);

/**
 * Smoke and lifecycle checks for PublishGuard on a real WordPress install.
 */
final class PublishGuardSmokeRunner {

	private const PLUGIN          = 'publishguard/publishguard.php';
	private const SETTINGS_OPTION = 'publishguard_settings';
	private const VERSION_OPTION  = 'publishguard_version';

	/**
	 * PHP errors raised from PublishGuard files, collected by the error handler.
	 *
	 * @var list<string>
	 */
	public static array $php_errors = array();

	private int $count    = 0;
	private int $failures = 0;

	/**
	 * Constructor.
	 *
	 * @param string $kit_dir Plugin source directory in the development repository.
	 */
	public function __construct( private string $kit_dir ) {
	}

	/**
	 * Run all checks.
	 *
	 * @param bool $lifecycle Whether to run the deactivate/activate/uninstall cycle.
	 * @param bool $media     Whether to run the real-WordPress image rule scenarios.
	 * @param bool $content   Whether to run the real-WordPress content rule scenarios.
	 * @param bool $publish   Whether to run the real save-path scenarios (one rolled-back transaction).
	 * @param bool $admin     Whether to run the settings screen scenarios (one rolled-back transaction).
	 * @return int Process exit code.
	 */
	public function run( bool $lifecycle, bool $media = false, bool $content = false, bool $publish = false, bool $admin = false ): int {
		global $wpdb;

		$this->diag( sprintf( 'WordPress %s at %s', get_bloginfo( 'version' ), ABSPATH ) );
		$this->diag( sprintf( 'PHP %s (%s), database server %s', PHP_VERSION, PHP_BINARY, $wpdb->db_server_info() ) );
		$this->diag( sprintf( 'Site %s, multisite %s', home_url(), is_multisite() ? 'yes' : 'no' ) );

		$this->check_installed_copy_matches_source();

		$active = is_plugin_active( self::PLUGIN );
		$this->ok(
			$active || $lifecycle || $media || $content || $publish || $admin,
			$active ? 'PublishGuard is active' : 'PublishGuard is inactive (left as found; --lifecycle/--media/--content/--publishing/--admin do not need it active)',
			'inactive: activate it, or run with --lifecycle, --media, --content, --publishing or --admin'
		);

		if ( $active ) {
			$this->check_loaded();
			$this->check_front_end_footprint();
			$this->check_settings();
			$this->check_settings_page();
			$this->check_engine();
		} elseif ( $media || $content || $publish || $admin ) {
			// Leave the site's activation state alone: load only the installed
			// copy's classes (no hooks, no activation) for the media checks.
			$this->diag( 'PublishGuard is inactive; loading its classes only (no hooks) for these checks.' );
			require_once WP_PLUGIN_DIR . '/publishguard/src/Autoloader.php';
			\PublishGuard\Autoloader::register( 'PublishGuard\\', WP_PLUGIN_DIR . '/publishguard/src' );
			$this->check_engine();
		}

		if ( $media ) {
			( new PublishGuardMediaChecks(
				fn ( bool $passed, string $description, string $detail = '' ) => $this->ok( $passed, $description, $detail ),
				fn ( string $message ) => $this->diag( $message ),
				dirname( $this->kit_dir, 2 ) . '/tests/fixtures/images'
			) )->run();
		}

		if ( $content ) {
			( new PublishGuardContentChecks(
				fn ( bool $passed, string $description, string $detail = '' ) => $this->ok( $passed, $description, $detail ),
				fn ( string $message ) => $this->diag( $message )
			) )->run();
		}

		if ( $publish ) {
			( new PublishGuardPublishingChecks(
				fn ( bool $passed, string $description, string $detail = '' ) => $this->ok( $passed, $description, $detail ),
				fn ( string $message ) => $this->diag( $message )
			) )->run();
		}

		if ( $admin ) {
			( new PublishGuardAdminChecks(
				fn ( bool $passed, string $description, string $detail = '' ) => $this->ok( $passed, $description, $detail ),
				fn ( string $message ) => $this->diag( $message )
			) )->run();
		}

		if ( $lifecycle ) {
			$this->check_lifecycle();
		}

		$this->ok( array() === self::$php_errors, 'no PHP errors, warnings or deprecations from PublishGuard files', implode( "\n", self::$php_errors ) );

		printf( "1..%d\n", $this->count );
		$this->diag( 0 === $this->failures ? 'All checks passed.' : "{$this->failures} check(s) failed." );

		return 0 === $this->failures ? 0 : 1;
	}

	/**
	 * The plugin WordPress runs must be the code in this repository.
	 */
	private function check_installed_copy_matches_source(): void {
		$installed = WP_PLUGIN_DIR . '/publishguard';

		$this->ok( is_dir( $installed ) && ! is_link( $installed ), 'installed plugin is a real directory, not a symlink', $installed );
		$this->ok(
			$this->tree_hashes( $this->kit_dir ) === $this->tree_hashes( $installed ),
			'installed copy matches the repository source',
			'run scripts/sync-plugin.sh'
		);
	}

	/**
	 * The bootstrap loaded and booted.
	 */
	private function check_loaded(): void {
		$header = get_plugin_data( WP_PLUGIN_DIR . '/' . self::PLUGIN, false, false );

		$this->ok( defined( 'PublishGuard\\VERSION' ) && \PublishGuard\VERSION === $header['Version'], 'bootstrap loaded; VERSION matches header ' . $header['Version'] );
		$this->ok( class_exists( 'PublishGuard\\Plugin', false ), 'Plugin class booted on plugins_loaded' );
	}

	/**
	 * Outside the admin, PublishGuard must register nothing beyond its bootstrap.
	 */
	private function check_front_end_footprint(): void {
		global $wp_filter;

		// Save-path hooks act only on publish/future saves and print nothing.
		$expected = array( 'plugins_loaded', 'activate_' . self::PLUGIN, 'deactivate_' . self::PLUGIN, 'rest_api_init', 'wp_insert_post_data', 'wp_insert_post', 'publish_future_post', 'transition_post_status' );
		$found    = array();

		foreach ( $wp_filter as $hook => $hook_object ) {
			foreach ( $hook_object->callbacks as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					if ( str_starts_with( ltrim( $this->callable_name( $callback['function'] ), '\\' ), 'PublishGuard\\' ) ) {
						$found[ $hook ] = true;
					}
				}
			}
		}

		$unexpected = array_diff( array_keys( $found ), $expected );
		$this->ok( array() === $unexpected, 'front end: only save-path hooks, none for scripts, styles or output', 'unexpected: ' . implode( ', ', $unexpected ) );
	}

	/**
	 * Stored settings are valid and nothing is enforced by default.
	 */
	private function check_settings(): void {
		$repository = new \PublishGuard\Settings\SettingsRepository();
		$settings   = $repository->get();
		$stored     = get_option( self::SETTINGS_OPTION, null );

		$this->ok(
			array() === \PublishGuard\Settings\SettingsSchema::sanitize( $settings, $settings )['errors'],
			'effective settings are valid against the schema'
		);

		if ( null === $stored ) {
			$this->diag( 'Settings option not stored yet; defaults apply until activation or the next admin request.' );
		} else {
			$this->ok( in_array( $this->autoload_of( self::SETTINGS_OPTION ), array( 'off', 'no' ), true ), 'settings option is not autoloaded' );
		}

		$enabled = array_filter( $settings['rules'], static fn ( array $rule ): bool => 'disabled' !== $rule['action'] );
		$this->diag( sprintf( 'Enabled rules: %d; post types: %s; global mode: %s', count( $enabled ), implode( ',', $settings['enabled_post_types'] ), $settings['global_mode'] ) );
	}

	/**
	 * The settings screen renders for administrators only.
	 */
	private function check_settings_page(): void {
		// A real wp-admin request has these loaded (settings_errors(), submit_button()).
		require_once ABSPATH . 'wp-admin/includes/admin.php';

		add_filter(
			'wp_die_handler',
			static fn (): callable => static function ( $message ): void {
				throw new RuntimeException( 'wp_die: ' . ( is_string( $message ) ? $message : 'non-string message' ) );
			}
		);

		$page = new \PublishGuard\Admin\SettingsPage( new \PublishGuard\Settings\SettingsRepository() );

		wp_set_current_user( 0 );
		ob_start();
		try {
			$page->render();
			$refused = false;
		} catch ( RuntimeException $exception ) {
			$refused = str_contains( $exception->getMessage(), 'not allowed' );
		}
		ob_end_clean();
		$this->ok( $refused, 'settings screen refuses a logged-out user' );

		$admins = get_users(
			array(
				'capability' => 'manage_options',
				'number'     => 1,
				'fields'     => 'ID',
			)
		);
		if ( array() === $admins ) {
			$this->diag( 'SKIP settings screen render: no user with manage_options.' );
			return;
		}

		// In-memory only: wp_set_current_user() writes nothing to the database.
		wp_set_current_user( (int) $admins[0] );
		$GLOBALS['pagenow']     = 'options-general.php';
		$GLOBALS['plugin_page'] = 'publishguard';
		$page->add_page();

		ob_start();
		$page->render();
		$html = (string) ob_get_clean();

		$this->ok(
			str_contains( $html, '<h1>PublishGuard</h1>' ) && str_contains( $html, '<th scope="row">Blocking rules</th>' ) && str_contains( $html, 'action="' . admin_url( 'options.php' ) . '"' ),
			'settings screen renders the policy summary and settings form for an administrator'
		);
		$this->ok( ! preg_match( '/<script|<style|<link/i', $html ), 'settings screen outputs no scripts, styles or external assets' );

		$links = $page->add_action_link( array() );
		$this->ok( 1 === count( $links ) && str_contains( $links[0], 'options-general.php?page=publishguard' ), 'Plugins screen gets a Settings link' );

		wp_set_current_user( 0 );
	}

	/**
	 * The engine's hooks work inside WordPress, and validation writes nothing.
	 *
	 * Settings are supplied in memory through pre_option_, so the stored option
	 * is never read or changed. Rules are anonymous test classes.
	 */
	private function check_engine(): void {
		$writes  = array();
		$capture = static function ( string $query ) use ( &$writes ): string {
			if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/i', $query ) ) {
				$writes[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $capture );

		$settings = static fn (): array => array(
			'schema_version'        => 1,
			'enabled_post_types'    => array( 'post' ),
			'global_mode'           => 'normal',
			'unknown_policy'        => 'warn',
			'uninstall_delete_data' => false,
			'rules'                 => array(
				'smoke_block_rule' => array(
					'action'     => 'block',
					'parameters' => array(),
				),
				'smoke_warn_rule'  => array(
					'action'     => 'warn',
					'parameters' => array(),
				),
			),
		);
		add_filter( 'pre_option_' . self::SETTINGS_OPTION, $settings );

		$saw_extra = false;
		$make_rule = static function ( string $id, bool $passes ) use ( &$saw_extra ): \PublishGuard\Domain\RuleInterface {
			return new class( $id, $passes, $saw_extra ) implements \PublishGuard\Domain\RuleInterface {
				public function __construct( private string $rule_id, private bool $passes, private bool &$saw_extra ) {}
				public function id(): string {
					return $this->rule_id;
				}
				public function label(): string {
					return 'Smoke rule';
				}
				public function parameters(): array {
					return array();
				}
				public function evaluate( \PublishGuard\Domain\ValidationContext $context, array $parameters ): \PublishGuard\Domain\RuleResult {
					$this->saw_extra = $this->saw_extra || true === $context->extra( 'smoke.flag' )->value;
					return $this->passes
						? \PublishGuard\Domain\RuleResult::pass( $this->rule_id, $this->rule_id . '.ok' )
						: \PublishGuard\Domain\RuleResult::fail( $this->rule_id, $this->rule_id . '.failed', 'Smoke failure.' );
				}
			};
		};

		$registered = array();
		$register   = static function ( \PublishGuard\Domain\RuleRegistry $registry ) use ( &$registered, $make_rule ): void {
			$registered[] = $registry->register( $make_rule( 'smoke_block_rule', false ) );
			$registered[] = $registry->register( $make_rule( 'smoke_block_rule', true ) );
			$registered[] = $registry->register( $make_rule( 'smoke_warn_rule', false ) );
		};
		add_action( 'publishguard_register_rules', $register );

		$add_extra = static fn ( $context ) => $context->with_extra( 'smoke.flag', \PublishGuard\Domain\Field::stored( true ) );
		add_filter( 'publishguard_validation_context', $add_extra );

		$summaries = array();
		$record    = static function ( array $summary ) use ( &$summaries ): void {
			$summaries[] = $summary;
		};
		add_action( 'publishguard_decision_recorded', $record );

		$wrong       = 0;
		$count_wrong = static function ( string $function_name ) use ( &$wrong ): void {
			if ( 'publishguard_validation_context' === $function_name ) {
				++$wrong;
			}
		};
		add_action( 'doing_it_wrong_run', $count_wrong );

		try {
			\PublishGuard\Engine::reset();
			$registry = \PublishGuard\Engine::registry();
			$this->ok(
				array( true, false, true ) === $registered && $registry->is_locked()
					&& array( 'author_required', 'categories_required', 'content_min_words', 'content_required', 'excerpt_required', 'featured_image', 'image_alt', 'image_dimensions', 'image_file_size', 'image_format', 'smoke_block_rule', 'smoke_warn_rule', 'tags_required', 'title_required' ) === $registry->ids(),
				'engine: core rules registered, publishguard_register_rules fires once, duplicate ID rejected, registry locked'
			);

			$context  = new \PublishGuard\Domain\ValidationContext(
				post_type: 'post',
				previous_status: 'draft',
				requested_status: 'publish',
				source: \PublishGuard\Domain\Source::PREVIEW,
				correlation_id: 'smoke-' . bin2hex( random_bytes( 6 ) ),
				title: \PublishGuard\Domain\Field::proposed( 'Smoke secret title' ),
			);
			$decision = \PublishGuard\Engine::validate( $context );
			$ids      = static fn ( array $results ): array => array_map( static fn ( $result ) => $result->rule_id, $results );

			$this->ok(
				! $decision->allow && array( 'smoke_block_rule' ) === $ids( $decision->blockers ) && array( 'smoke_warn_rule' ) === $ids( $decision->warnings ),
				'engine: blocking rule blocks, warning rule warns'
			);
			$this->ok( $saw_extra, 'engine: publishguard_validation_context extras reach rules' );

			\PublishGuard\Engine::validate( $context );
			$this->ok( 1 === count( $summaries ), 'engine: publishguard_decision_recorded fires once per decision (cached repeat not re-announced)' );
			$this->ok(
				isset( $summaries[0]['allow'] ) && false === $summaries[0]['allow'] && ! str_contains( (string) wp_json_encode( $summaries ), 'Smoke secret' ),
				'engine: decision summary is redacted'
			);

			$break = static fn () => 'not a context';
			add_filter( 'publishguard_validation_context', $break, 20 );
			$still = \PublishGuard\Engine::validate( $context->with_extra( 'smoke.other', \PublishGuard\Domain\Field::stored( 1 ) ) );
			remove_filter( 'publishguard_validation_context', $break, 20 );
			$this->ok( ! $still->allow && 1 === $wrong, 'engine: invalid context filter result is ignored and reported with _doing_it_wrong' );

			$throw = static fn ( $c ) => $c->with_extra( 'smoke.closure', \PublishGuard\Domain\Field::stored( 'x' ) ) && throw new RuntimeException( 'integration bug' );
			add_filter( 'publishguard_validation_context', $throw, 20 );
			$survived = \PublishGuard\Engine::validate( $context->with_extra( 'smoke.third', \PublishGuard\Domain\Field::stored( 1 ) ) );
			remove_filter( 'publishguard_validation_context', $throw, 20 );
			$this->ok( ! $survived->allow && 2 === $wrong, 'engine: a context filter that throws is contained (decision made, _doing_it_wrong reported)' );
		} catch ( Throwable $throwable ) {
			$this->ok( false, 'engine checks completed without exceptions', get_class( $throwable ) . ': ' . $throwable->getMessage() );
		} finally {
			remove_filter( 'query', $capture );
			remove_filter( 'pre_option_' . self::SETTINGS_OPTION, $settings );
			remove_action( 'publishguard_register_rules', $register );
			remove_filter( 'publishguard_validation_context', $add_extra );
			remove_action( 'publishguard_decision_recorded', $record );
			remove_action( 'doing_it_wrong_run', $count_wrong );
			\PublishGuard\Engine::reset();
		}

		$this->ok( array() === $writes, 'engine: no database writes during validation', implode( "\n", $writes ) );
	}

	/**
	 * Deactivate, activate, reactivate and uninstall, then restore the original state.
	 */
	private function check_lifecycle(): void {
		$missing         = new stdClass();
		$was_active      = is_plugin_active( self::PLUGIN );
		$active_plugins  = (array) get_option( 'active_plugins', array() );
		$original        = array(
			self::SETTINGS_OPTION => get_option( self::SETTINGS_OPTION, $missing ),
			self::VERSION_OPTION  => get_option( self::VERSION_OPTION, $missing ),
		);
		$original_loaded = array(
			self::SETTINGS_OPTION => $this->autoload_of( self::SETTINGS_OPTION ),
			self::VERSION_OPTION  => $this->autoload_of( self::VERSION_OPTION ),
		);

		try {
			if ( $was_active ) {
				deactivate_plugins( self::PLUGIN );
				$this->ok( ! is_plugin_active( self::PLUGIN ), 'deactivation succeeds' );
				$this->ok( get_option( self::SETTINGS_OPTION, $missing ) == $original[ self::SETTINGS_OPTION ], 'deactivation preserves settings' ); // phpcs:ignore Universal.Operators.StrictComparisons -- stdClass sentinel compared by value.
			}

			$result = activate_plugin( self::PLUGIN );
			$this->ok( null === $result, 'activation succeeds with no output or error', is_wp_error( $result ) ? $result->get_error_message() : '' );
			$this->ok( is_plugin_active( self::PLUGIN ), 'plugin is active after activation' );

			$stored = get_option( self::SETTINGS_OPTION, $missing );
			$this->ok( is_array( $stored ), 'activation stores settings' );

			if ( $original[ self::SETTINGS_OPTION ] === $missing ) {
				$this->ok( \PublishGuard\Settings\SettingsSchema::defaults() === $stored, 'fresh activation stores defaults' );
				$this->ok( is_array( $stored ) && array() === $stored['rules'] && false === $stored['uninstall_delete_data'], 'defaults: every rule disabled, data kept on uninstall' );
			} else {
				$this->ok( $original[ self::SETTINGS_OPTION ] === $stored, 'activation keeps existing settings' );
			}

			$this->ok( in_array( $this->autoload_of( self::SETTINGS_OPTION ), array( 'off', 'no' ), true ), 'settings option is not autoloaded' );
			$this->ok( \PublishGuard\VERSION === get_option( self::VERSION_OPTION ), 'version option records ' . \PublishGuard\VERSION );

			deactivate_plugins( self::PLUGIN );
			activate_plugin( self::PLUGIN );
			$this->ok( $stored === get_option( self::SETTINGS_OPTION, $missing ), 'reactivation is idempotent' );

			define( 'WP_UNINSTALL_PLUGIN', self::PLUGIN );
			include WP_PLUGIN_DIR . '/publishguard/uninstall.php';
			$this->ok( $stored === get_option( self::SETTINGS_OPTION, $missing ), 'uninstall.php keeps data without opt-in' );

			update_option( self::SETTINGS_OPTION, array_merge( $stored, array( 'uninstall_delete_data' => true ) ), false );
			if ( is_multisite() ) {
				\PublishGuard\Uninstaller::uninstall_site();
			} else {
				\PublishGuard\Uninstaller::run();
			}
			$this->ok(
				get_option( self::SETTINGS_OPTION, $missing ) === $missing && get_option( self::VERSION_OPTION, $missing ) === $missing,
				'uninstall deletes data after explicit opt-in'
			);
		} catch ( Throwable $throwable ) {
			$this->ok( false, 'lifecycle completed without exceptions', $throwable->getMessage() );
		} finally {
			if ( $was_active && ! is_plugin_active( self::PLUGIN ) ) {
				activate_plugin( self::PLUGIN, '', false, true );
			} elseif ( ! $was_active && is_plugin_active( self::PLUGIN ) ) {
				deactivate_plugins( self::PLUGIN, true );
			}

			foreach ( $original as $option => $value ) {
				delete_option( $option );
				if ( $value !== $missing ) {
					$autoload = match ( $original_loaded[ $option ] ) {
						'on', 'yes' => true,
						'off', 'no' => false,
						default     => null,
					};
					add_option( $option, $value, '', $autoload );
				}
			}

			$now = (array) get_option( 'active_plugins', array() );
			sort( $now );
			sort( $active_plugins );
			$this->ok( $now === $active_plugins, 'restored: original active plugins' );
			$this->ok(
				get_option( self::SETTINGS_OPTION, $missing ) == $original[ self::SETTINGS_OPTION ] // phpcs:ignore Universal.Operators.StrictComparisons -- stdClass sentinel compared by value.
					&& get_option( self::VERSION_OPTION, $missing ) == $original[ self::VERSION_OPTION ], // phpcs:ignore Universal.Operators.StrictComparisons -- see above.
				'restored: original PublishGuard options'
			);
		}
	}

	/**
	 * Autoload value of an option straight from the database, or null if absent.
	 *
	 * @param string $option Option name.
	 * @return string|null
	 */
	private function autoload_of( string $option ): ?string {
		global $wpdb;

		$value = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $option ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test-only read of the autoload flag.

		return null === $value ? null : (string) $value;
	}

	/**
	 * SHA-1 of every file under a directory, keyed by relative path.
	 *
	 * @param string $dir Directory.
	 * @return array<string, string>
	 */
	private function tree_hashes( string $dir ): array {
		$hashes = array();
		if ( ! is_dir( $dir ) ) {
			return $hashes;
		}

		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			$hashes[ substr( $file->getPathname(), strlen( $dir ) + 1 ) ] = (string) sha1_file( $file->getPathname() );
		}
		ksort( $hashes );

		return $hashes;
	}

	/**
	 * Printable name of a hook callback.
	 *
	 * @param mixed $callback Callback.
	 * @return string
	 */
	private function callable_name( mixed $callback ): string {
		if ( is_string( $callback ) ) {
			return $callback;
		}
		if ( is_array( $callback ) && isset( $callback[0], $callback[1] ) ) {
			return ( is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0] ) . '::' . $callback[1];
		}
		return $callback instanceof Closure ? 'Closure' : get_debug_type( $callback );
	}

	/**
	 * Record one check.
	 *
	 * @param bool   $passed      Whether the check passed.
	 * @param string $description What was checked.
	 * @param string $detail      Shown on failure.
	 */
	private function ok( bool $passed, string $description, string $detail = '' ): void {
		++$this->count;
		if ( ! $passed ) {
			++$this->failures;
		}

		printf( "%s %d - %s\n", $passed ? 'ok' : 'not ok', $this->count, $description );
		if ( ! $passed && '' !== $detail ) {
			$this->diag( $detail );
		}
	}

	/**
	 * Print a diagnostic line.
	 *
	 * @param string $message Message.
	 */
	private function diag( string $message ): void {
		foreach ( explode( "\n", $message ) as $line ) {
			printf( "# %s\n", $line );
		}
	}
}
