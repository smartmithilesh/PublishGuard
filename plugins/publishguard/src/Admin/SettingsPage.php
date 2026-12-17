<?php
/**
 * Settings > PublishGuard admin screen (read-only status stub).
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Admin;

use PublishGuard\Settings\SettingsRepository;

use const PublishGuard\PLUGIN_FILE;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the settings screen and renders the current configuration.
 *
 * Editable controls arrive with the settings UI sprint; this screen has no
 * form and performs no writes, so it needs no nonce.
 */
final class SettingsPage {

	public const SLUG       = 'publishguard';
	public const CAPABILITY = 'manage_options';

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
		add_filter( 'plugin_action_links_' . plugin_basename( PLUGIN_FILE ), array( $this, 'add_action_link' ) );
	}

	/**
	 * Add Settings > PublishGuard.
	 *
	 * @return void
	 */
	public function add_page(): void {
		add_options_page(
			__( 'PublishGuard', 'publishguard' ),
			__( 'PublishGuard', 'publishguard' ),
			self::CAPABILITY,
			self::SLUG,
			array( $this, 'render' )
		);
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
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to manage these settings.', 'publishguard' ), 403 );
		}

		$settings = $this->settings->get();
		$rows     = array(
			__( 'Enforcement', 'publishguard' )       => $this->enforcement_summary( $settings['rules'] ),
			__( 'Post types', 'publishguard' )        => $this->post_type_summary( $settings['enabled_post_types'] ),
			__( 'Global mode', 'publishguard' )       => $this->global_mode_label( $settings['global_mode'] ),
			__( 'Unknown facts', 'publishguard' )     => 'block' === $settings['unknown_policy']
				? __( 'Block when a check cannot be evaluated', 'publishguard' )
				: __( 'Warn when a check cannot be evaluated', 'publishguard' ),
			__( 'Data on uninstall', 'publishguard' ) => $settings['uninstall_delete_data']
				? __( 'Deleted', 'publishguard' )
				: __( 'Kept', 'publishguard' ),
			__( 'Settings schema version', 'publishguard' ) => (string) $settings['schema_version'],
		);
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<div class="notice notice-info inline">
				<p><?php esc_html_e( 'Development build: publishing checks and settings controls are not available yet. Nothing is checked or blocked.', 'publishguard' ); ?></p>
			</div>

			<h2><?php esc_html_e( 'Status', 'publishguard' ); ?></h2>
			<table class="widefat striped">
				<tbody>
				<?php foreach ( $rows as $label => $value ) : ?>
					<tr>
						<th scope="row"><?php echo esc_html( $label ); ?></th>
						<td><?php echo esc_html( $value ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Describe how many rules warn or block.
	 *
	 * @param array<string, array{action: string}> $rules Normalized rules.
	 * @return string
	 */
	private function enforcement_summary( array $rules ): string {
		$counts = array_count_values( array_column( $rules, 'action' ) );
		$warn   = $counts['warn'] ?? 0;
		$block  = $counts['block'] ?? 0;

		if ( 0 === $warn + $block ) {
			return __( 'Nothing is enforced: no rules are enabled.', 'publishguard' );
		}

		return sprintf(
			/* translators: 1: number of rules that warn, 2: number of rules that block. */
			__( '%1$d warning rule(s), %2$d blocking rule(s).', 'publishguard' ),
			$warn,
			$block
		);
	}

	/**
	 * List the selected post types by label.
	 *
	 * @param string[] $post_types Selected post type keys.
	 * @return string
	 */
	private function post_type_summary( array $post_types ): string {
		if ( array() === $post_types ) {
			return __( 'None selected', 'publishguard' );
		}

		$labels = array();
		foreach ( $post_types as $post_type ) {
			$object   = get_post_type_object( $post_type );
			$labels[] = null === $object
				/* translators: %s: post type key. */
				? sprintf( __( '%s (not registered)', 'publishguard' ), $post_type )
				: $object->labels->name;
		}

		return implode( ', ', $labels );
	}

	/**
	 * Human label for the global mode.
	 *
	 * @param string $mode One of SettingsSchema::GLOBAL_MODES.
	 * @return string
	 */
	private function global_mode_label( string $mode ): string {
		return match ( $mode ) {
			'warnings_only' => __( 'Warnings only: blocking rules only warn', 'publishguard' ),
			'off'           => __( 'Off: no checks run', 'publishguard' ),
			default         => __( 'Normal: rules act as configured', 'publishguard' ),
		};
	}
}
