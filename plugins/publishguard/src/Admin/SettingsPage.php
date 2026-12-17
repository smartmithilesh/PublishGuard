<?php
/**
 * Settings > PublishGuard admin screen.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Admin;

use PublishGuard\Domain\ParameterSpec;
use PublishGuard\Domain\ParameterType;
use PublishGuard\Engine;
use PublishGuard\Settings\SettingsRepository;
use PublishGuard\Settings\SettingsSchema;

use const PublishGuard\PLUGIN_FILE;

defined( 'ABSPATH' ) || exit;

/**
 * Settings API screen: policy summary, post types, global mode, unknown-fact
 * policy, per-rule action and typed parameters, data removal, reset.
 *
 * Saving goes through options.php (capability manage_options, nonce
 * `publishguard-options`). The sanitize callback checks both again and
 * rejects the whole submission on any invalid value, keeping the stored
 * settings. Reset goes through admin-post.php with its own nonce and an
 * explicit confirmation checkbox. No scripts or styles are loaded.
 */
final class SettingsPage {

	public const SLUG         = 'publishguard';
	public const CAPABILITY   = 'manage_options';
	public const GROUP        = 'publishguard';
	public const RESET_ACTION = 'publishguard_reset';

	/**
	 * Settings storage.
	 *
	 * @var SettingsRepository
	 */
	private SettingsRepository $settings;

	/**
	 * Constructor.
	 *
	 * @param SettingsRepository $settings Settings storage.
	 */
	public function __construct( SettingsRepository $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Hook the screen into the admin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_post_' . self::RESET_ACTION, array( $this, 'handle_reset' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( PLUGIN_FILE ), array( $this, 'add_action_link' ) );
	}

	/**
	 * Register the option with the Settings API.
	 *
	 * @return void
	 */
	public function register_setting(): void {
		register_setting(
			self::GROUP,
			SettingsRepository::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Add Settings > PublishGuard.
	 *
	 * @return void
	 */
	public function add_page(): void {
		$hook = add_options_page(
			__( 'PublishGuard', 'publishguard' ),
			__( 'PublishGuard', 'publishguard' ),
			self::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);

		if ( is_string( $hook ) && '' !== $hook ) {
			add_action( 'load-' . $hook, array( $this, 'add_help' ) );
		}
	}

	/**
	 * Add a Settings link to the plugin's row on the Plugins screen.
	 *
	 * @param array<string|int, string> $links Existing action links.
	 * @return array<string|int, string>
	 */
	public function add_action_link( array $links ): array {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return $links;
		}

		$link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=' . self::SLUG ) ),
			esc_html__( 'Settings', 'publishguard' )
		);

		array_unshift( $links, $link );

		return $links;
	}

	/**
	 * Sanitize callback for the option (Settings API).
	 *
	 * Only a submission from this screen (marked `form`) is translated. Any
	 * other update_option() call (activation, migration, reset) passes through,
	 * because those values are already canonical. On any problem the stored
	 * value is returned unchanged and the problems are reported.
	 *
	 * @param mixed $value Submitted value (unslashed by options.php).
	 * @return mixed
	 */
	public function sanitize( mixed $value ): mixed {
		if ( ! is_array( $value ) || ! array_key_exists( 'form', $value ) ) {
			return $value;
		}

		$stored = get_option( SettingsRepository::OPTION, false );

		// Defence in depth: options.php has already checked both.
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! current_user_can( self::CAPABILITY ) || false === wp_verify_nonce( $nonce, self::GROUP . '-options' ) ) {
			$this->report( 'forbidden', __( 'You are not allowed to change these settings. Nothing was saved.', 'publishguard' ) );
			return $stored;
		}

		$previous = $this->settings->get();
		$result   = SettingsForm::to_input( $value, $this->rule_specs(), $previous );
		$errors   = $result['errors'];

		$allowed = array_merge( array_keys( $this->selectable_post_types() ), $previous['enabled_post_types'] );
		foreach ( $result['input']['enabled_post_types'] ?? array() as $type ) {
			if ( ! is_string( $type ) || ! in_array( $type, $allowed, true ) ) {
				$errors[] = array(
					'field'   => 'enabled_post_types',
					'message' => __( 'A selected post type is not available on this site.', 'publishguard' ),
				);
				break;
			}
		}

		$checked = array(
			'settings' => $previous,
			'errors'   => array(),
		);
		if ( array() === $errors ) {
			$checked = SettingsSchema::sanitize( $result['input'], $previous );
			foreach ( $checked['errors'] as $code ) {
				$errors[] = array(
					'field'   => 'settings',
					/* translators: %s: error code. */
					'message' => sprintf( __( 'The settings could not be validated (%s).', 'publishguard' ), $code ),
				);
			}
		}

		if ( array() !== $errors ) {
			foreach ( $errors as $index => $error ) {
				$this->report( 'invalid_' . $index, trim( $this->field_label( $error['field'] ) . ' ' . $error['message'] ) );
			}
			$this->report( 'not_saved', __( 'Nothing was saved. Your previous settings are unchanged.', 'publishguard' ) );

			return $stored;
		}

		return $checked['settings'];
	}

	/**
	 * Reset to defaults (admin-post.php). Requires capability, nonce and confirmation.
	 *
	 * @return void
	 */
	public function handle_reset(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage these settings.', 'publishguard' ), 403 );
		}

		check_admin_referer( self::RESET_ACTION );

		$confirmed = isset( $_POST['publishguard_confirm_reset'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['publishguard_confirm_reset'] ) );
		if ( $confirmed ) {
			$this->settings->reset();
		}

		wp_safe_redirect(
			add_query_arg(
				'publishguard_reset',
				$confirmed ? 'done' : 'unconfirmed',
				admin_url( 'options-general.php?page=' . self::SLUG )
			)
		);
		exit;
	}

	/**
	 * Contextual help tabs.
	 *
	 * @return void
	 */
	public function add_help(): void {
		$screen = get_current_screen();
		if ( null === $screen ) {
			return;
		}

		$screen->add_help_tab(
			array(
				'id'      => 'publishguard-overview',
				'title'   => __( 'Overview', 'publishguard' ),
				'content' => '<p>' . esc_html__( 'PublishGuard checks posts when they are published or scheduled. Drafts, autosaves, revisions and edits to posts that are already published are never blocked.', 'publishguard' ) . '</p>'
					. '<p>' . esc_html__( 'Every rule can be Disabled, Warn (publishing continues and the problem is reported) or Block (publishing is stopped). Only the selected post types are checked.', 'publishguard' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'publishguard-modes',
				'title'   => __( 'Modes', 'publishguard' ),
				'content' => '<p>' . esc_html__( 'Global mode Warnings only turns every block into a warning without changing your rule settings; Off stops all checks. Use them while you introduce rules on a busy site.', 'publishguard' ) . '</p>'
					. '<p>' . esc_html__( 'Some facts cannot always be checked, for example the size of an image stored with a cloud media service. By default such checks only warn; choose Block to stop publishing in that case too.', 'publishguard' ) . '</p>',
			)
		);
		$screen->add_help_tab(
			array(
				'id'      => 'publishguard-paths',
				'title'   => __( 'What is checked', 'publishguard' ),
				'content' => '<p>' . esc_html__( 'The block editor and REST API refuse a blocked publish with the reasons. The classic editor, Quick Edit, Bulk Edit and other plugins save the post as a draft instead and show the reasons on the edit screen. Scheduled posts that became invalid are moved to draft when due.', 'publishguard' ) . '</p>'
					. '<p>' . esc_html__( 'Not checked: another plugin calling wp_publish_post() directly, and direct database changes.', 'publishguard' ) . '</p>',
			)
		);
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage these settings.', 'publishguard' ), 403 );
		}

		$settings = $this->settings->get();
		$specs    = $this->rule_specs();
		$name     = SettingsRepository::OPTION;
		// Display-only flag set by handle_reset() after its nonce check.
		$reset = isset( $_GET['publishguard_reset'] ) ? sanitize_key( wp_unslash( $_GET['publishguard_reset'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php settings_errors( self::GROUP ); ?>
			<?php if ( 'done' === $reset ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Settings were reset to the defaults: every rule is disabled.', 'publishguard' ); ?></p></div>
			<?php elseif ( 'unconfirmed' === $reset ) : ?>
				<div class="notice notice-error"><p><?php esc_html_e( 'Settings were not reset: tick the confirmation box first.', 'publishguard' ); ?></p></div>
			<?php endif; ?>

			<h2><?php esc_html_e( 'Current policy', 'publishguard' ); ?></h2>
			<table class="widefat striped">
				<tbody>
				<?php foreach ( $this->summary_rows( $settings, $specs ) as $label => $value ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $label ); ?></th>
						<td><?php echo esc_html( $value ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>

			<form method="post" action="<?php echo esc_url( admin_url( 'options.php' ) ); ?>">
				<?php settings_fields( self::GROUP ); ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>[form]" value="1" />

				<h2><?php esc_html_e( 'Where and how rules apply', 'publishguard' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Post types', 'publishguard' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Post types', 'publishguard' ); ?></legend>
								<?php foreach ( $this->post_type_choices( $settings['enabled_post_types'] ) as $type => $label ) : ?>
									<label>
										<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled_post_types][]" value="<?php echo esc_attr( $type ); ?>" <?php checked( in_array( $type, $settings['enabled_post_types'], true ) ); ?> />
										<?php echo esc_html( $label ); ?>
									</label><br />
								<?php endforeach; ?>
								<p class="description"><?php esc_html_e( 'Only these post types are checked. Posts are selected by default.', 'publishguard' ); ?></p>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Global mode', 'publishguard' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Global mode', 'publishguard' ); ?></legend>
								<?php foreach ( $this->global_modes() as $mode => $label ) : ?>
									<label>
										<input type="radio" name="<?php echo esc_attr( $name ); ?>[global_mode]" value="<?php echo esc_attr( $mode ); ?>" <?php checked( $settings['global_mode'], $mode ); ?> />
										<?php echo esc_html( $label ); ?>
									</label><br />
								<?php endforeach; ?>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'When a check cannot be evaluated', 'publishguard' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'When a check cannot be evaluated', 'publishguard' ); ?></legend>
								<label>
									<input type="radio" name="<?php echo esc_attr( $name ); ?>[unknown_policy]" value="warn" aria-describedby="publishguard-unknown-help" <?php checked( $settings['unknown_policy'], 'warn' ); ?> />
									<?php esc_html_e( 'Warn and allow publishing (recommended)', 'publishguard' ); ?>
								</label><br />
								<label>
									<input type="radio" name="<?php echo esc_attr( $name ); ?>[unknown_policy]" value="block" aria-describedby="publishguard-unknown-help" <?php checked( $settings['unknown_policy'], 'block' ); ?> />
									<?php esc_html_e( 'Block publishing when the rule is set to Block', 'publishguard' ); ?>
								</label>
								<p class="description" id="publishguard-unknown-help"><?php esc_html_e( 'For example, the file size of an image stored with a cloud media service cannot be read on this server.', 'publishguard' ); ?></p>
							</fieldset>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Rules', 'publishguard' ); ?></h2>
				<p><?php esc_html_e( 'Disabled rules never run. Warn reports a problem and lets the post publish. Block stops publishing until the problem is fixed.', 'publishguard' ); ?></p>
				<table class="form-table" role="presentation">
					<?php foreach ( $specs as $rule_id => $parameters ) : ?>
						<?php $this->render_rule( $rule_id, $parameters, $settings['rules'][ $rule_id ] ?? null ); ?>
					<?php endforeach; ?>
				</table>

				<h2><?php esc_html_e( 'Data', 'publishguard' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'When the plugin is deleted', 'publishguard' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[uninstall_delete_data]" value="1" aria-describedby="publishguard-uninstall-help" <?php checked( $settings['uninstall_delete_data'] ); ?> />
								<?php esc_html_e( 'Delete PublishGuard settings and notices', 'publishguard' ); ?>
							</label>
							<p class="description" id="publishguard-uninstall-help"><?php esc_html_e( 'Off by default: deleting the plugin keeps your settings. Deactivating never deletes anything.', 'publishguard' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Reset', 'publishguard' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::RESET_ACTION ); ?>" />
				<?php wp_nonce_field( self::RESET_ACTION ); ?>
				<p>
					<label>
						<input type="checkbox" name="publishguard_confirm_reset" value="1" />
						<?php esc_html_e( 'I understand that every rule will be disabled and all PublishGuard settings returned to their defaults.', 'publishguard' ); ?>
					</label>
				</p>
				<?php submit_button( __( 'Reset to defaults', 'publishguard' ), 'secondary', 'publishguard_reset_submit', false ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Registered rules and their parameter specifications, in rule ID order.
	 *
	 * @return array<string, array<string, ParameterSpec>>
	 */
	public function rule_specs(): array {
		$registry = Engine::registry();
		$specs    = array();
		foreach ( $registry->ids() as $id ) {
			$rule = $registry->get( $id );
			if ( null !== $rule ) {
				$specs[ $id ] = $rule->parameters();
			}
		}

		return $specs;
	}

	/**
	 * Post types an administrator can choose: those with an admin UI, except
	 * attachments and WordPress's internal wp_* types.
	 *
	 * @return array<string, string> Key => label.
	 */
	public function selectable_post_types(): array {
		$choices = array();
		foreach ( get_post_types( array( 'show_ui' => true ), 'objects' ) as $type => $object ) {
			if ( 'attachment' === $type || str_starts_with( (string) $type, 'wp_' ) ) {
				continue;
			}
			$choices[ (string) $type ] = (string) $object->labels->name;
		}

		return $choices;
	}

	/**
	 * Report a settings problem through the Settings API.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return void
	 */
	private function report( string $code, string $message ): void {
		add_settings_error( self::GROUP, 'publishguard_' . $code, $message, 'error' );
	}

	/**
	 * Human label for a form field path from SettingsForm.
	 *
	 * @param string $field Field path (`rules.rule_id.parameter`).
	 * @return string Label followed by a colon, or empty.
	 */
	private function field_label( string $field ): string {
		$parts = explode( '.', $field );
		if ( 'rules' === $parts[0] && isset( $parts[1] ) ) {
			$rule  = Engine::registry()->get( $parts[1] );
			$label = null !== $rule ? $rule->label() : $parts[1];
			if ( isset( $parts[2] ) ) {
				$label .= ' — ' . ( 'action' === $parts[2] ? __( 'Action', 'publishguard' ) : $this->parameter_label( $parts[1], $parts[2] )['label'] );
			}
			return $label . ':';
		}

		return match ( $field ) {
			'enabled_post_types' => __( 'Post types:', 'publishguard' ),
			'global_mode'        => __( 'Global mode:', 'publishguard' ),
			'unknown_policy'     => __( 'When a check cannot be evaluated:', 'publishguard' ),
			default              => '',
		};
	}

	/**
	 * One rule row: action and parameters.
	 *
	 * @param string                       $rule_id    Rule ID.
	 * @param array<string, ParameterSpec> $parameters Specs.
	 * @param array<string, mixed>|null    $stored     Stored entry {action, parameters}.
	 * @return void
	 */
	private function render_rule( string $rule_id, array $parameters, ?array $stored ): void {
		$rule   = Engine::registry()->get( $rule_id );
		$label  = null !== $rule ? $rule->label() : $rule_id;
		$action = $stored['action'] ?? 'disabled';
		$values = is_array( $stored['parameters'] ?? null ) ? $stored['parameters'] : array();
		$base   = SettingsRepository::OPTION . '[rules][' . $rule_id . ']';
		$id     = 'publishguard-' . str_replace( '_', '-', $rule_id );
		$help   = $this->rule_help( $rule_id );
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>-action"><?php echo esc_html( $label ); ?></label></th>
			<td>
				<select id="<?php echo esc_attr( $id ); ?>-action" name="<?php echo esc_attr( $base ); ?>[action]"<?php echo '' !== $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : ''; ?>>
					<?php foreach ( $this->actions() as $value => $text ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $action, $value ); ?>><?php echo esc_html( $text ); ?></option>
					<?php endforeach; ?>
				</select>
				<?php if ( '' !== $help ) : ?>
					<p class="description" id="<?php echo esc_attr( $id ); ?>-help"><?php echo esc_html( $help ); ?></p>
				<?php endif; ?>
				<?php foreach ( $parameters as $param => $spec ) : ?>
					<?php
					$field = $id . '-' . str_replace( '_', '-', $param );
					$name  = $base . '[parameters][' . $param . ']';
					$value = $values[ $param ] ?? $spec->default_value;
					$text  = $this->parameter_label( $rule_id, $param );
					?>
					<p>
					<?php if ( ParameterType::BOOLEAN === $spec->type ) : ?>
						<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="0" />
						<label for="<?php echo esc_attr( $field ); ?>">
							<input type="checkbox" id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( true === $value ); ?> />
							<?php echo esc_html( $text['label'] ); ?>
						</label>
					<?php elseif ( ParameterType::INTEGER === $spec->type ) : ?>
						<label for="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $text['label'] ); ?></label>
						<input type="number" class="small-text" id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" step="1"<?php echo null !== $spec->min ? ' min="' . esc_attr( (string) $spec->min ) . '"' : ''; ?><?php echo null !== $spec->max ? ' max="' . esc_attr( (string) $spec->max ) . '"' : ''; ?> required />
						<?php echo esc_html( $text['unit'] ); ?>
					<?php elseif ( ParameterType::CHOICE === $spec->type ) : ?>
						<label for="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $text['label'] ); ?></label>
						<select id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $name ); ?>">
							<?php foreach ( $spec->choices as $choice ) : ?>
								<option value="<?php echo esc_attr( $choice ); ?>" <?php selected( $value, $choice ); ?>><?php echo esc_html( $choice ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php else : ?>
						<label for="<?php echo esc_attr( $field ); ?>"><?php echo esc_html( $text['label'] ); ?></label>
						<input type="text" class="regular-text" id="<?php echo esc_attr( $field ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" maxlength="<?php echo esc_attr( (string) $spec->max_length ); ?>" />
					<?php endif; ?>
					</p>
				<?php endforeach; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Label and unit of a parameter; generic for third-party rules.
	 *
	 * @param string $rule_id Rule ID.
	 * @param string $param   Parameter name.
	 * @return array{label: string, unit: string}
	 */
	private function parameter_label( string $rule_id, string $param ): array {
		$formats = array(
			'jpeg' => 'JPEG',
			'png'  => 'PNG',
			'webp' => 'WebP',
			'avif' => 'AVIF',
			'gif'  => 'GIF',
		);
		$format  = str_starts_with( $param, 'allow_' ) ? substr( $param, 6 ) : '';
		if ( 'image_format' === $rule_id && isset( $formats[ $format ] ) ) {
			return array(
				/* translators: %s: image format name, such as JPEG. */
				'label' => sprintf( __( 'Allow %s', 'publishguard' ), $formats[ $format ] ),
				'unit'  => '',
			);
		}

		$known = array(
			'image_dimensions.min_width'                 => array( __( 'Minimum width', 'publishguard' ), __( 'pixels', 'publishguard' ) ),
			'image_dimensions.min_height'                => array( __( 'Minimum height', 'publishguard' ), __( 'pixels', 'publishguard' ) ),
			'image_file_size.max_kib'                    => array( __( 'Maximum file size', 'publishguard' ), __( 'KiB (1 KiB = 1,024 bytes)', 'publishguard' ) ),
			'content_min_words.min_words'                => array( __( 'Minimum words', 'publishguard' ), __( 'words', 'publishguard' ) ),
			'categories_required.min_count'              => array( __( 'Minimum categories', 'publishguard' ), __( 'categories', 'publishguard' ) ),
			'categories_required.count_default_category' => array( __( 'Count the default category', 'publishguard' ), '' ),
			'tags_required.min_count'                    => array( __( 'Minimum tags', 'publishguard' ), __( 'tags', 'publishguard' ) ),
		);

		$key = $rule_id . '.' . $param;
		if ( isset( $known[ $key ] ) ) {
			return array(
				'label' => $known[ $key ][0],
				'unit'  => $known[ $key ][1],
			);
		}

		return array(
			'label' => ucfirst( str_replace( '_', ' ', $param ) ),
			'unit'  => '',
		);
	}

	/**
	 * One-line explanation of a core rule.
	 *
	 * @param string $rule_id Rule ID.
	 * @return string
	 */
	private function rule_help( string $rule_id ): string {
		return match ( $rule_id ) {
			'featured_image'      => __( 'A featured image is set and still exists in the media library.', 'publishguard' ),
			'image_dimensions'    => __( 'The original featured image is at least this size.', 'publishguard' ),
			'image_file_size'     => __( 'The original featured image file is no larger than this.', 'publishguard' ),
			'image_format'        => __( 'The featured image is one of the allowed formats. Files on this server are checked by content.', 'publishguard' ),
			'image_alt'           => __( 'The featured image has alternative text. Spaces alone do not count.', 'publishguard' ),
			'title_required'      => __( 'The post has a title.', 'publishguard' ),
			'content_required'    => __( 'The post has text, media or a dynamic block. Empty blocks and spaces do not count.', 'publishguard' ),
			'content_min_words'   => __( 'The content has at least this many words. Counts are approximate for languages written without spaces.', 'publishguard' ),
			'categories_required' => __( 'At least this many categories are chosen. By default Uncategorized alone does not count.', 'publishguard' ),
			'tags_required'       => __( 'At least this many tags are added.', 'publishguard' ),
			'excerpt_required'    => __( 'A hand-written excerpt is entered.', 'publishguard' ),
			'author_required'     => __( 'The author is an existing user of this site.', 'publishguard' ),
			default               => '',
		};
	}

	/**
	 * Action choices.
	 *
	 * @return array<string, string>
	 */
	private function actions(): array {
		return array(
			'disabled' => __( 'Disabled', 'publishguard' ),
			'warn'     => __( 'Warn', 'publishguard' ),
			'block'    => __( 'Block', 'publishguard' ),
		);
	}

	/**
	 * Global mode choices.
	 *
	 * @return array<string, string>
	 */
	private function global_modes(): array {
		return array(
			'normal'        => __( 'Normal: rules act as configured', 'publishguard' ),
			'warnings_only' => __( 'Warnings only: blocking rules only warn', 'publishguard' ),
			'off'           => __( 'Off: no checks run', 'publishguard' ),
		);
	}

	/**
	 * Post type checkboxes: selectable types plus stored ones that are not
	 * selectable now, so saving never drops them silently.
	 *
	 * @param string[] $enabled Stored enabled types.
	 * @return array<string, string>
	 */
	private function post_type_choices( array $enabled ): array {
		$choices = $this->selectable_post_types();
		foreach ( $enabled as $type ) {
			if ( ! isset( $choices[ $type ] ) ) {
				$object           = get_post_type_object( $type );
				$choices[ $type ] = null === $object
					/* translators: %s: post type key. */
					? sprintf( __( '%s (not registered)', 'publishguard' ), $type )
					: (string) $object->labels->name;
			}
		}

		return $choices;
	}

	/**
	 * Summary table rows.
	 *
	 * @param array<string, mixed>                        $settings Normalized settings.
	 * @param array<string, array<string, ParameterSpec>> $specs    Registered rules.
	 * @return array<string, string>
	 */
	private function summary_rows( array $settings, array $specs ): array {
		$by_action = array(
			'warn'  => array(),
			'block' => array(),
		);
		foreach ( $settings['rules'] as $rule_id => $rule ) {
			if ( ! isset( $by_action[ $rule['action'] ] ) ) {
				continue;
			}
			$object = isset( $specs[ $rule_id ] ) ? Engine::registry()->get( $rule_id ) : null;

			$by_action[ $rule['action'] ][] = null !== $object
				? $object->label()
				/* translators: %s: rule ID. */
				: sprintf( __( '%s (not available)', 'publishguard' ), $rule_id );
		}

		$none  = __( 'None', 'publishguard' );
		$types = array_intersect_key( $this->post_type_choices( $settings['enabled_post_types'] ), array_flip( $settings['enabled_post_types'] ) );

		return array(
			__( 'Blocking rules', 'publishguard' )    => array() === $by_action['block'] ? $none : implode( ', ', $by_action['block'] ),
			__( 'Warning rules', 'publishguard' )     => array() === $by_action['warn'] ? $none : implode( ', ', $by_action['warn'] ),
			__( 'Post types', 'publishguard' )        => array() === $types ? __( 'None selected: nothing is checked', 'publishguard' ) : implode( ', ', $types ),
			__( 'Global mode', 'publishguard' )       => $this->global_modes()[ $settings['global_mode'] ] ?? (string) $settings['global_mode'],
			__( 'Unknown facts', 'publishguard' )     => 'block' === $settings['unknown_policy']
				? __( 'Block when a blocking check cannot be evaluated', 'publishguard' )
				: __( 'Warn when a check cannot be evaluated', 'publishguard' ),
			__( 'Data on uninstall', 'publishguard' ) => $settings['uninstall_delete_data']
				? __( 'Deleted', 'publishguard' )
				: __( 'Kept', 'publishguard' ),
		);
	}
}
