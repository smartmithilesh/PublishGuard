<?php
/**
 * Set up and tear down a browser test on the existing local site.
 *
 *   php tests/e2e/wp-helper.php begin          # prints JSON: cookies, state file
 *   php tests/e2e/wp-helper.php end <state>    # restores everything
 *
 * begin:
 * - creates a one-hour session for the first administrator and prints its auth cookies;
 * - snapshots that user's meta (editor preferences are saved while the editor is used);
 * - records the highest post ID and creates one temporary category;
 * - installs a temporary must-use plugin that switches the block editor on only for
 *   requests carrying a random secret cookie (Classic Editor replaces it otherwise).
 * end:
 * - deletes posts created after begin (and their revisions and meta) and the category;
 * - restores the user meta snapshot, destroys the session;
 * - removes the must-use plugin (and the mu-plugins folder if begin created it).
 *
 * CLI only, development use only. Never run against a production site.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$publishguard_wp = rtrim( (string) ( getenv( 'PUBLISHGUARD_WP_PATH' ) ?: '/opt/lampp/htdocs/wordpress' ), '/' );
define( 'DISABLE_WP_CRON', true );
$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
require $publishguard_wp . '/wp-load.php';

$publishguard_command = $argv[1] ?? '';
$publishguard_mu_dir  = WP_CONTENT_DIR . '/mu-plugins';
$publishguard_mu_file = $publishguard_mu_dir . '/publishguard-e2e-block-editor.php';

if ( 'begin' === $publishguard_command ) {
	global $wpdb;

	$admins = get_users(
		array(
			'role'    => 'administrator',
			'number'  => 1,
			'orderby' => 'ID',
			'fields'  => 'ID',
		)
	);
	if ( array() === $admins ) {
		fwrite( STDERR, "No administrator.\n" );
		exit( 2 );
	}
	$user = (int) $admins[0];

	if ( file_exists( $publishguard_mu_file ) ) {
		fwrite( STDERR, "A previous run did not finish: {$publishguard_mu_file} exists. Run end first.\n" );
		exit( 2 );
	}

	// Snapshot the user meta before the session is created, so end removes it.
	$meta = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id = %d ORDER BY umeta_id", $user ), ARRAY_A ) as $row ) {
		$meta[] = $row;
	}

	$expires = time() + HOUR_IN_SECONDS;
	$token   = WP_Session_Tokens::get_instance( $user )->create( $expires );
	$secret  = bin2hex( random_bytes( 16 ) );

	$created_dir = false;
	if ( ! is_dir( $publishguard_mu_dir ) ) {
		mkdir( $publishguard_mu_dir, 0755 );
		$created_dir = true;
	}
	// The test's own policy, independent of what the site owner has configured:
	// only title_required and categories_required at Block, everything else off.
	$settings          = \PublishGuard\Settings\SettingsSchema::defaults();
	$settings['rules'] = array(
		'title_required'      => array(
			'action'     => 'block',
			'parameters' => array(),
		),
		'categories_required' => array(
			'action'     => 'block',
			'parameters' => array(
				'min_count'              => 1,
				'count_default_category' => false,
			),
		),
	);

	// Everything below applies only to requests carrying this run's random cookie:
	// the owner's own browser sees the site unchanged.
	file_put_contents(
		$publishguard_mu_file,
		"<?php\n// Temporary: PublishGuard browser test. Deleted by tests/e2e/wp-helper.php end.\n"
		. "defined( 'ABSPATH' ) || exit;\n"
		. 'if ( isset( $_COOKIE[\'pg_e2e_run\'] ) && hash_equals( ' . var_export( $secret, true ) . ", (string) \$_COOKIE['pg_e2e_run'] ) ) {\n"
		. "\t// Test settings in memory; the stored option is never read or changed.\n"
		. "\tadd_filter( 'pre_option_publishguard_settings', static fn() => " . var_export( $settings, true ) . ", 1000 );\n"
		. "\t// Meta boxes the user collapsed or hid (user preferences) are shown for the test only.\n"
		. "\tadd_filter( 'get_user_option_closedpostboxes_post', '__return_empty_array', 1000 );\n"
		. "\tadd_filter( 'get_user_option_metaboxhidden_post', '__return_empty_array', 1000 );\n"
		. "}\n"
		. 'if ( isset( $_COOKIE[\'pg_e2e_block_editor\'] ) && hash_equals( ' . var_export( $secret, true ) . ", (string) \$_COOKIE['pg_e2e_block_editor'] ) ) {\n"
		. "\tadd_filter( 'use_block_editor_for_post_type', '__return_true', 1000 );\n"
		. "\tadd_filter( 'use_block_editor_for_post', '__return_true', 1000 );\n"
		. "}\n"
	);


	$term = wp_insert_term( 'PG E2E category ' . substr( $secret, 0, 6 ), 'category' );
	if ( is_wp_error( $term ) ) {
		fwrite( STDERR, 'Could not create the test category: ' . $term->get_error_message() . "\n" );
		exit( 2 );
	}

	$state = array(
		'term_id'     => (int) $term['term_id'],
		'user'        => $user,
		'token'       => $token,
		'max_post_id' => (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" ),
		'meta'        => $meta,
		'created_dir' => $created_dir,
	);
	$file  = tempnam( sys_get_temp_dir(), 'pg-e2e-' );
	file_put_contents( $file, wp_json_encode( $state ) );
	chmod( $file, 0600 );

	$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
	echo wp_json_encode(
		array(
			'state'   => $file,
			'home'    => home_url(),
			'admin'   => admin_url(),
			'cookies' => array(
				array(
					'name'   => AUTH_COOKIE,
					'value'  => wp_generate_auth_cookie( $user, $expires, 'auth', $token ),
					'domain' => $host,
					'path'   => '/',
				),
				array(
					'name'   => LOGGED_IN_COOKIE,
					'value'  => wp_generate_auth_cookie( $user, $expires, 'logged_in', $token ),
					'domain' => $host,
					'path'   => '/',
				),
				array(
					'name'   => 'pg_e2e_run',
					'value'  => $secret,
					'domain' => $host,
					'path'   => '/',
				),
			),
			'category'            => array(
				'id'   => (int) $term['term_id'],
				'name' => 'PG E2E category ' . substr( $secret, 0, 6 ),
			),
			'block_editor_cookie' => array(
				'name'   => 'pg_e2e_block_editor',
				'value'  => $secret,
				'domain' => $host,
				'path'   => '/',
			),
		)
	) . "\n";
	exit( 0 );
}

if ( 'end' === $publishguard_command ) {
	global $wpdb;

	$file  = (string) ( $argv[2] ?? '' );
	$state = is_readable( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : null;

	if ( file_exists( $publishguard_mu_file ) ) {
		unlink( $publishguard_mu_file );
	}
	if ( ! is_array( $state ) ) {
		fwrite( STDERR, "No state file; removed the must-use plugin only.\n" );
		exit( 2 );
	}
	if ( ! empty( $state['created_dir'] ) && is_dir( $publishguard_mu_dir ) && array() === array_diff( scandir( $publishguard_mu_dir ), array( '.', '..' ) ) ) {
		rmdir( $publishguard_mu_dir );
	}

	$deleted = 0;
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_type NOT IN ('revision') ORDER BY ID DESC", (int) $state['max_post_id'] ) ) as $id ) {
		if ( wp_delete_post( (int) $id, true ) ) {
			++$deleted;
		}
	}
	// Revisions or leftovers of deleted posts.
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE ID > %d", (int) $state['max_post_id'] ) ) as $id ) {
		wp_delete_post( (int) $id, true );
	}

	if ( ! empty( $state['term_id'] ) ) {
		wp_delete_term( (int) $state['term_id'], 'category' );
	}

	$user = (int) $state['user'];
	WP_Session_Tokens::get_instance( $user )->destroy( (string) $state['token'] );

	// Restore user meta exactly (keys added during the run are removed).
	$before = array();
	foreach ( $state['meta'] as $row ) {
		$before[ $row['meta_key'] ][] = $row['meta_value'];
	}
	$now = array();
	foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id = %d ORDER BY umeta_id", $user ), ARRAY_A ) as $row ) {
		$now[ $row['meta_key'] ][] = $row['meta_value'];
	}
	$restored = array();
	foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $now ) ) ) as $key ) {
		// session_tokens too: creating a session also purges expired ones.
		if ( ( $before[ $key ] ?? null ) === ( $now[ $key ] ?? null ) ) {
			continue;
		}
		$wpdb->delete(
			$wpdb->usermeta,
			array(
				'user_id'  => $user,
				'meta_key' => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			)
		);
		foreach ( $before[ $key ] ?? array() as $value ) {
			$wpdb->insert(
				$wpdb->usermeta,
				array(
					'user_id'    => $user,
					'meta_key'   => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value' => $value, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				)
			);
		}
		$restored[] = $key;
	}
	clean_user_cache( $user );
	unlink( $file );

	echo wp_json_encode(
		array(
			'deleted_posts'     => $deleted,
			'restored_usermeta' => $restored,
			'mu_plugin_removed' => ! file_exists( $publishguard_mu_file ),
		)
	) . "\n";
	exit( 0 );
}

fwrite( STDERR, "Usage: wp-helper.php begin | end <state-file>\n" );
exit( 2 );
