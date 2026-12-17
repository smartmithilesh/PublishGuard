<?php
/**
 * Settings screen checks (T14 roles/CSRF, T15 malicious input) on the
 * existing site, inside one database transaction that is always rolled back.
 *
 * The Settings API sanitize callback, the reset handler and the rendered form
 * run for real. options.php itself is not executed (it needs a browser
 * session); its capability and nonce checks are repeated inside the sanitize
 * callback and tested here.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

use PublishGuard\Admin\SettingsPage;
use PublishGuard\Domain\ParameterSpec;
use PublishGuard\Domain\RuleInterface;
use PublishGuard\Domain\RuleRegistry;
use PublishGuard\Domain\RuleResult;
use PublishGuard\Domain\ValidationContext;
use PublishGuard\Engine;
use PublishGuard\Settings\SettingsRepository;

/**
 * Admin scenarios, reported through the smoke runner's ok() and diag().
 */
final class PublishGuardAdminChecks {

	private const OPTION = SettingsRepository::OPTION;

	/**
	 * Settings page under test.
	 *
	 * @var SettingsPage
	 */
	private SettingsPage $page;

	/**
	 * Constructor.
	 *
	 * @param \Closure $ok   Records a check: ( bool $passed, string $description, string $detail = '' ).
	 * @param \Closure $diag Prints a diagnostic line.
	 */
	public function __construct( private \Closure $ok, private \Closure $diag ) {
		$this->page = new SettingsPage( new SettingsRepository() );
	}

	/**
	 * Run all scenarios in a rolled-back transaction.
	 */
	public function run(): void {
		global $wpdb;
		$ok = $this->ok;

		$engines = $wpdb->get_col( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
		if ( array() === $engines || array( 'InnoDB' ) !== array_values( array_unique( $engines ) ) ) {
			$ok( false, 'admin: every WordPress table is InnoDB (needed for rollback)', 'scenarios not run' );
			return;
		}

		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		if ( array() === $admins ) {
			$ok( false, 'admin: an administrator account exists', 'scenarios not run' );
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/admin.php';
		require_once ABSPATH . 'wp-admin/includes/template.php';

		$stored_before = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ), ARRAY_A );
		$before_user   = get_current_user_id();
		$transactions  = array();
		$guard         = static function ( string $query ) use ( &$transactions ): string {
			if ( preg_match( '/^\s*(ALTER|CREATE|DROP|TRUNCATE|RENAME|COMMIT|ROLLBACK|START\s+TRANSACTION|BEGIN|SET\s+(?:@@)?autocommit|LOCK\s|UNLOCK\s|SAVEPOINT|RELEASE)\b/i', $query ) ) {
				$transactions[] = substr( $query, 0, 120 );
				return 'SELECT 1';
			}
			return $query;
		};
		$die           = static fn (): callable => static function ( $message ): void {
			throw new RuntimeException( 'wp_die: ' . ( is_string( $message ) ? $message : 'non-string' ) );
		};
		$redirect      = static function ( $location ): void {
			throw new RuntimeException( 'redirect: ' . (string) $location );
		};
		$http          = array();
		$block_http    = static function ( $preempt, $args, $url ) use ( &$http ) {
			$http[] = $url;
			return new WP_Error( 'publishguard_smoke_offline', 'HTTP is blocked during admin checks.' );
		};
		$saved_post    = $_POST;
		$saved_request = $_REQUEST;
		$saved_get     = $_GET;

		$wpdb->query( 'START TRANSACTION' );
		if ( '1' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ) {
			$wpdb->query( 'ROLLBACK' );
			$ok( false, 'admin: a transaction is open before any write', 'scenarios not run' );
			return;
		}
		add_filter( 'query', $guard, PHP_INT_MAX );
		add_filter( 'wp_die_handler', $die, PHP_INT_MAX );
		add_filter( 'wp_redirect', $redirect, PHP_INT_MAX );
		add_filter( 'pre_http_request', $block_http, PHP_INT_MAX, 3 );
		add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );

		try {
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			$this->page->register_setting();
			$this->role_scenarios( (int) $admins[0] );
			$this->admin_scenarios( (int) $admins[0] );
			$this->malicious_rule_scenario( (int) $admins[0] );
		} catch ( Throwable $throwable ) {
			$ok( false, 'admin: scenarios completed without exceptions', get_class( $throwable ) . ': ' . $throwable->getMessage() . ' @ ' . $throwable->getFile() . ':' . $throwable->getLine() );
		} finally {
			remove_filter( 'query', $guard, PHP_INT_MAX );
			$wpdb->query( 'ROLLBACK' );
			wp_cache_flush();
			remove_filter( 'wp_die_handler', $die, PHP_INT_MAX );
			remove_filter( 'wp_redirect', $redirect, PHP_INT_MAX );
			remove_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
			remove_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
			unregister_setting( SettingsPage::GROUP, self::OPTION );
			$_POST    = $saved_post;
			$_REQUEST = $saved_request;
			$_GET     = $saved_get;
			wp_set_current_user( $before_user );
			Engine::reset();
		}

		$stored_after = $wpdb->get_row( $wpdb->prepare( "SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ), ARRAY_A );
		$ok( $stored_before === $stored_after, 'admin: stored settings are exactly as before the run (rolled back)' );
		$ok( array() === $transactions, 'admin: nothing tried to end the transaction (DDL/COMMIT/LOCK)', implode( "\n", $transactions ) );
		$ok( array() === $http, 'admin: no HTTP requests attempted', implode( "\n", $http ) );
	}

	/* ===== T14: roles and CSRF ===== */

	private function role_scenarios( int $admin ): void {
		$ok    = $this->ok;
		$users = array( 'anonymous' => 0 );
		foreach ( array( 'editor', 'author', 'contributor', 'subscriber' ) as $role ) {
			$id = wp_insert_user(
				array(
					'user_login' => 'pg_smoke_' . $role,
					'user_pass'  => wp_generate_password( 24 ),
					'user_email' => 'pg_smoke_' . $role . '@example.invalid',
					'role'       => $role,
				)
			);
			if ( is_wp_error( $id ) ) {
				throw new RuntimeException( 'wp_insert_user failed: ' . $id->get_error_message() );
			}
			$users[ $role ] = (int) $id;
		}

		$malicious = $this->form_from_page( $admin );
		$malicious['global_mode'] = 'off';

		foreach ( $users as $role => $id ) {
			wp_set_current_user( $id );
			$this->reset_errors();
			$before = $this->raw();

			$this->set_nonce( wp_create_nonce( SettingsPage::GROUP . '-options' ) );
			update_option( self::OPTION, $malicious );
			$saved = $before === $this->raw();

			$render = $this->outcome( fn () => $this->render() );
			$_POST  = array( 'publishguard_confirm_reset' => '1' );
			$this->set_nonce( wp_create_nonce( SettingsPage::RESET_ACTION ) );
			$reset = $this->outcome( fn () => $this->page->handle_reset() );

			$ok(
				$saved && in_array( 'publishguard_forbidden', $this->error_codes(), true ) && str_starts_with( $render, 'wp_die' ) && str_starts_with( $reset, 'wp_die' ) && $before === $this->raw(),
				"T14 {$role}: cannot save, view or reset settings (own valid nonce, settings unchanged)",
				"render={$render}; reset={$reset}"
			);
		}

		wp_set_current_user( $admin );
		$this->reset_errors();
		$before = $this->raw();
		$this->set_nonce( 'forged' );
		update_option( self::OPTION, $malicious );
		$ok( $before === $this->raw() && in_array( 'publishguard_forbidden', $this->error_codes(), true ), 'T14 administrator with a forged nonce (CSRF): nothing saved' );

		$this->set_nonce( wp_create_nonce( SettingsPage::RESET_ACTION ) );
		update_option( self::OPTION, $malicious );
		$ok( $before === $this->raw(), 'T14 administrator with a nonce for another action: nothing saved' );

		$_POST = array( 'publishguard_confirm_reset' => '1' );
		$this->set_nonce( 'forged' );
		$reset = $this->outcome( fn () => $this->page->handle_reset() );
		$ok( str_starts_with( $reset, 'wp_die' ) && $before === $this->raw(), 'T14 administrator reset with a forged nonce is refused', $reset );
	}

	/* ===== Administrator: save, validation, round trip, reset ===== */

	private function admin_scenarios( int $admin ): void {
		$ok = $this->ok;
		wp_set_current_user( $admin );
		$repository = new SettingsRepository();

		// Round trip: submitting the rendered form unchanged changes nothing.
		$before_settings = $repository->get();
		$form            = $this->form_from_page( $admin );
		$this->save( $form );
		$after_trip = $this->effective( $repository->get() );
		$ok( array() === $this->error_codes() && $this->effective( $before_settings ) === $after_trip, 'settings round trip: submitting the rendered form unchanged keeps the policy', wp_json_encode( array( $this->error_codes(), $before_settings, $after_trip ) ) );

		// Configure every kind of field.
		$form['global_mode']                                                         = 'warnings_only';
		$form['unknown_policy']                                                      = 'block';
		$form['enabled_post_types']                                                  = array( 'post', 'page' );
		$form['rules']['content_min_words']['action']                                = 'warn';
		$form['rules']['content_min_words']['parameters']['min_words']               = '450';
		$form['rules']['image_format']['parameters']['allow_gif']                    = '1';
		$form['rules']['categories_required']['parameters']['count_default_category'] = '1';
		$this->save( $form );
		$saved = $repository->get();
		$ok(
			array() === $this->error_codes()
				&& 'warnings_only' === $saved['global_mode'] && 'block' === $saved['unknown_policy']
				&& array( 'post', 'page' ) === $saved['enabled_post_types']
				&& array( 'action' => 'warn', 'parameters' => array( 'min_words' => 450 ) ) === $saved['rules']['content_min_words']
				&& true === $saved['rules']['image_format']['parameters']['allow_gif']
				&& true === $saved['rules']['categories_required']['parameters']['count_default_category'],
			'administrator saves modes, post types, actions and typed parameters',
			wp_json_encode( $this->error_codes() )
		);
		$ok( 'off' === $this->autoload() || 'no' === $this->autoload(), 'saved settings stay out of autoload', (string) $this->autoload() );

		$html = $this->render();
		$ok(
			str_contains( $html, 'Content minimum word count' ) && str_contains( $html, 'value="450"' ) && str_contains( $html, 'Warnings only: blocking rules only warn' ),
			'policy summary and form show the saved values'
		);

		// T15: invalid submissions are rejected as a whole, with field names, and nothing changes.
		$cases = array(
			'script in a number'         => array( 'rules', 'content_min_words', 'parameters', 'min_words', '<script>alert(1)</script>' ),
			'SQL in a number'            => array( 'rules', 'image_dimensions', 'parameters', 'min_width', "1' OR '1'='1" ),
			'number above maximum'       => array( 'rules', 'tags_required', 'parameters', 'min_count', '101' ),
			'unknown action'             => array( 'rules', 'title_required', 'action', 'drop' ),
			'unknown global mode'        => array( 'global_mode', 'panic' ),
			'unregistered post type'     => array( 'enabled_post_types', array( 'post', 'pg_no_such_type' ) ),
			'path in post type'          => array( 'enabled_post_types', array( '../../etc' ) ),
			'boolean not on/off'         => array( 'rules', 'image_format', 'parameters', 'allow_png', 'yes' ),
			'unregistered rule injected' => array( 'rules', 'acme_injected', array( 'action' => 'block' ) ),
		);
		$before = $this->raw();
		foreach ( $cases as $label => $path ) {
			$bad   = $form;
			$value = array_pop( $path );
			$ref   = &$bad;
			foreach ( $path as $key ) {
				$ref = &$ref[ $key ];
			}
			$ref = $value;
			unset( $ref );

			$this->save( $bad );
			$messages = $this->error_messages();
			$ok(
				$before === $this->raw() && in_array( 'publishguard_not_saved', $this->error_codes(), true ) && ! str_contains( implode( ' ', $messages ), '<script' ),
				"T15 rejected without saving anything: {$label}",
				implode( ' | ', $messages )
			);
		}

		$this->save( array( 'form' => '1' ) + array( 'global_mode' => array( 'x' => str_repeat( 'A', 100000 ) ) ) );
		$ok( $before === $this->raw(), 'T15 oversized nested payload rejected' );

		// Error messages name the field.
		$bad                                                     = $form;
		$bad['rules']['image_dimensions']['parameters']['min_width'] = '0';
		$this->save( $bad );
		$ok(
			in_array( 'Featured image minimum dimensions — Minimum width: Enter a whole number from 1 to 20,000.', $this->error_messages(), true ),
			'error messages name the rule and field in words (not colour only)',
			implode( ' | ', $this->error_messages() )
		);

		// Reset requires confirmation.
		$_POST = array();
		$this->set_nonce( wp_create_nonce( SettingsPage::RESET_ACTION ) );
		$unconfirmed = $this->outcome( fn () => $this->page->handle_reset() );
		$ok( str_contains( $unconfirmed, 'publishguard_reset=unconfirmed' ) && $before === $this->raw(), 'reset without the confirmation box changes nothing', $unconfirmed );

		$_POST = array( 'publishguard_confirm_reset' => '1' );
		$this->set_nonce( wp_create_nonce( SettingsPage::RESET_ACTION ) );
		$confirmed = $this->outcome( fn () => $this->page->handle_reset() );
		wp_cache_delete( self::OPTION, 'options' );
		$ok( str_contains( $confirmed, 'publishguard_reset=done' ) && \PublishGuard\Settings\SettingsSchema::defaults() === $repository->get(), 'confirmed reset restores defaults (every rule disabled)', $confirmed );

		// Screen structure.
		$html = $this->render();
		$ok( ! preg_match( '/<script|<style|<link/i', $html ), 'settings screen outputs no scripts, styles or external assets' );
		$ok( '' === $this->unlabelled_controls( $html ), 'every form control has a label', $this->unlabelled_controls( $html ) );
		$ok( 1 === preg_match_all( '/name=[\'"]option_page[\'"] value=[\'"]publishguard[\'"]/', $html ) && str_contains( $html, 'name="_wpnonce"' ), 'form posts to the Settings API with its nonce' );

		set_current_screen( 'settings_page_publishguard' );
		$this->page->add_help();
		$ok( 3 === count( get_current_screen()->get_help_tabs() ), 'contextual help tabs are added' );
	}

	/* ===== T15: hostile third-party rule labels are escaped ===== */

	private function malicious_rule_scenario( int $admin ): void {
		$ok = $this->ok;
		wp_set_current_user( $admin );
		Engine::reset();

		$register = static function ( RuleRegistry $registry ): void {
			$registry->register(
				new class() implements RuleInterface {
					/**
					 * {@inheritDoc}
					 */
					public function id(): string {
						return 'acme_hostile';
					}

					/**
					 * {@inheritDoc}
					 */
					public function label(): string {
						return '<script>alert("label")</script><img src=x onerror=alert(1)>';
					}

					/**
					 * {@inheritDoc}
					 */
					public function parameters(): array {
						return array( 'note' => ParameterSpec::string( '"><script>alert(2)</script>', 200 ) );
					}

					/**
					 * {@inheritDoc}
					 *
					 * @param ValidationContext $context    Context.
					 * @param array             $parameters Parameters.
					 */
					public function evaluate( ValidationContext $context, array $parameters ): RuleResult {
						return RuleResult::pass( 'acme_hostile', 'acme_hostile.ok' );
					}
				}
			);
		};
		add_action( 'publishguard_register_rules', $register );
		$html = $this->render();
		remove_action( 'publishguard_register_rules', $register );
		Engine::reset();

		$ok(
			str_contains( $html, '&lt;script&gt;alert(&quot;label&quot;)' ) && ! preg_match( '/<script|<img/i', $html ),
			'T15 a third-party rule label and parameter default are escaped'
		);
	}

	/* ===== Helpers ===== */

	/**
	 * Submit like options.php: sanitize callback via update_option().
	 *
	 * @param mixed $form Form value.
	 */
	private function save( mixed $form ): void {
		$this->reset_errors();
		$this->set_nonce( wp_create_nonce( SettingsPage::GROUP . '-options' ) );
		update_option( self::OPTION, $form );
		wp_cache_delete( self::OPTION, 'options' );
	}

	/**
	 * Render the screen and capture the HTML.
	 */
	private function render(): string {
		$GLOBALS['title'] = 'PublishGuard'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- get_admin_page_title() reads it.
		ob_start();
		try {
			$this->page->render();
		} finally {
			$html = (string) ob_get_clean();
		}

		return $html;
	}

	/**
	 * Run and describe how it ended (wp_die, redirect or normal return).
	 *
	 * @param callable $callback Callback.
	 */
	private function outcome( callable $callback ): string {
		ob_start();
		try {
			$callback();
			return 'returned';
		} catch ( RuntimeException $exception ) {
			return $exception->getMessage();
		} finally {
			ob_end_clean();
		}
	}

	/**
	 * Build the form exactly as a browser would submit the rendered page.
	 *
	 * @param int $admin Administrator ID.
	 * @return array<string, mixed>
	 */
	private function form_from_page( int $admin ): array {
		$user = get_current_user_id();
		wp_set_current_user( $admin );
		$html = $this->render();
		wp_set_current_user( $user );

		$document = new DOMDocument();
		libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();

		$pairs = array();
		$xpath = new DOMXPath( $document );
		foreach ( $xpath->query( '//form[contains(@action, "options.php")]//input | //form[contains(@action, "options.php")]//select' ) as $node ) {
			$name = $node->getAttribute( 'name' );
			if ( '' === $name ) {
				continue;
			}
			if ( 'select' === $node->nodeName ) {
				$selected = $xpath->query( './/option[@selected]', $node );
				$option   = $selected->length > 0 ? $selected->item( 0 ) : $xpath->query( './/option', $node )->item( 0 );
				$pairs[]  = rawurlencode( $name ) . '=' . rawurlencode( $option->getAttribute( 'value' ) );
				continue;
			}
			$type = strtolower( $node->getAttribute( 'type' ) );
			if ( in_array( $type, array( 'checkbox', 'radio' ), true ) && ! $node->hasAttribute( 'checked' ) ) {
				continue;
			}
			if ( 'submit' === $type ) {
				continue;
			}
			$pairs[] = rawurlencode( $name ) . '=' . rawurlencode( $node->getAttribute( 'value' ) );
		}

		parse_str( implode( '&', $pairs ), $fields );

		return is_array( $fields[ self::OPTION ] ?? null ) ? $fields[ self::OPTION ] : array();
	}

	/**
	 * Controls without a label (for= or wrapping label), as a list.
	 *
	 * @param string $html Screen HTML.
	 */
	private function unlabelled_controls( string $html ): string {
		$document = new DOMDocument();
		libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		$xpath = new DOMXPath( $document );

		$missing = array();
		foreach ( $xpath->query( '//input[not(@type="hidden") and not(@type="submit")] | //select' ) as $node ) {
			$id      = $node->getAttribute( 'id' );
			$wrapped = $xpath->query( 'ancestor::label', $node )->length > 0;
			$for     = '' !== $id && $xpath->query( '//label[@for="' . $id . '"]' )->length > 0;
			if ( ! $wrapped && ! $for ) {
				$missing[] = $node->getAttribute( 'name' );
			}
		}

		return implode( ', ', $missing );
	}

	/**
	 * The effective policy: every registered rule with its action (none =
	 * disabled) and parameters with defaults filled in, sorted by rule ID.
	 * Two settings with the same effective policy behave identically.
	 *
	 * @param array<string, mixed> $settings Normalized settings.
	 * @return array<string, mixed>
	 */
	private function effective( array $settings ): array {
		$rules = array();
		foreach ( Engine::registry()->ids() as $rule_id ) {
			$specs    = Engine::registry()->get( $rule_id )->parameters();
			$stored   = $settings['rules'][ $rule_id ] ?? array( 'action' => 'disabled', 'parameters' => array() );
			$defaults = array_map( static fn ( ParameterSpec $spec ) => $spec->default_value, $specs );
			$params   = array_intersect_key( $stored['parameters'], $defaults ) + $defaults;
			ksort( $params );

			$rules[ $rule_id ] = array(
				'action'     => $stored['action'],
				'parameters' => $params,
			);
		}
		$settings['rules'] = $rules;

		return $settings;
	}

	/**
	 * Raw stored option row value.
	 */
	private function raw(): ?string {
		global $wpdb;

		return $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );
	}

	/**
	 * Stored autoload flag.
	 */
	private function autoload(): ?string {
		global $wpdb;

		return $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );
	}

	/**
	 * Put a nonce where options.php, admin-post.php and check_admin_referer() look.
	 *
	 * @param string $nonce Nonce.
	 */
	private function set_nonce( string $nonce ): void {
		$_POST['_wpnonce']    = $nonce;
		$_REQUEST['_wpnonce'] = $nonce;
	}

	private function reset_errors(): void {
		$GLOBALS['wp_settings_errors'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Settings error codes reported for the group.
	 *
	 * @return string[]
	 */
	private function error_codes(): array {
		return array_column( get_settings_errors( SettingsPage::GROUP ), 'code' );
	}

	/**
	 * Settings error messages reported for the group.
	 *
	 * @return string[]
	 */
	private function error_messages(): array {
		return array_column( get_settings_errors( SettingsPage::GROUP ), 'message' );
	}
}
