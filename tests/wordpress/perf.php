<?php
/**
 * Latency of PublishGuard on the local site (T22 baseline).
 *
 *   scripts/xampp-php composer perf
 *
 * Measures, on a realistic post (about 2,000 words, title, excerpt, category,
 * tags, author and an existing image as featured image when the site has one):
 * - Api::check() with every rule disabled and with all 12 rules enabled;
 * - a real REST publish with enforcement on and with it switched off through
 *   the publishguard_enforce filter (the difference is PublishGuard's cost).
 *
 * Everything runs inside one transaction that is always rolled back; HTTP and
 * mail are blocked and counted; statements that would end the transaction are
 * refused. Settings come from memory. Timings are wall-clock on this machine
 * and only comparable with each other.
 *
 * @package PublishGuard
 */

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB.DirectDatabaseQuery, WordPress.PHP.DevelopmentFunctions -- development measurement script.

declare(strict_types=1);

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

$publishguard_wp = rtrim( (string) ( getenv( 'PUBLISHGUARD_WP_PATH' ) ?: '/opt/lampp/htdocs/wordpress' ), '/' );
define( 'DISABLE_WP_CRON', true );
$_SERVER['HTTP_HOST']   = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';

// wp_die() while loading (for example without a database connection) exits with
// status 0; report that as a failure instead of an empty successful run.
$GLOBALS['publishguard_perf_loaded'] = false;
register_shutdown_function(
	static function (): void {
		if ( true !== $GLOBALS['publishguard_perf_loaded'] ) {
			fwrite( STDERR, "WordPress did not finish loading (for example, no database connection); nothing was measured.\n" );
			exit( 2 );
		}
	}
);

require $publishguard_wp . '/wp-load.php';
$GLOBALS['publishguard_perf_loaded'] = true;

if ( ! class_exists( \PublishGuard\Publishing\Api::class ) ) {
	fwrite( STDERR, "PublishGuard is not active.\n" );
	exit( 2 );
}

global $wpdb;
$engines = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = %s AND TABLE_NAME LIKE %s', DB_NAME, $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
if ( array( 'InnoDB' ) !== $engines ) {
	fwrite( STDERR, 'Needs every table InnoDB for rollback; found ' . implode( ', ', $engines ) . "\n" );
	exit( 2 );
}

$iterations = max( 5, (int) ( getenv( 'PERF_N' ) ?: 30 ) );
$http       = 0;
$refused    = array();

add_filter(
	'pre_http_request',
	static function () use ( &$http ) {
		++$http;
		return new WP_Error( 'blocked', 'HTTP blocked during measurement' );
	},
	PHP_INT_MAX
);
add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );

/**
 * In-memory settings: every registered rule at the given action.
 *
 * @param string $action disabled|warn|block.
 * @return array<string, mixed>
 */
function publishguard_perf_settings( string $action ): array {
	$rules = array();
	foreach ( \PublishGuard\Engine::registry()->ids() as $id ) {
		$rules[ $id ] = array(
			'action'     => $action,
			'parameters' => array(),
		);
	}

	return array(
		'schema_version'        => 1,
		'enabled_post_types'    => array( 'post' ),
		'global_mode'           => 'normal',
		'unknown_policy'        => 'warn',
		'uninstall_delete_data' => false,
		'rules'                 => $rules,
	);
}

/**
 * Median and 95th percentile of a list of numbers.
 *
 * @param float[] $values Values.
 * @return array{0: float, 1: float}
 */
function publishguard_perf_stats( array $values ): array {
	sort( $values );
	$n = count( $values );

	return array( $values[ intdiv( $n, 2 ) ], $values[ min( $n - 1, (int) ceil( 0.95 * $n ) - 1 ) ] );
}

$settings = null;
add_filter(
	'pre_option_publishguard_settings',
	static function ( $value ) use ( &$settings ) {
		return null === $settings ? $value : $settings;
	},
	PHP_INT_MAX
);

$admins = get_users(
	array(
		'role'    => 'administrator',
		'number'  => 1,
		'orderby' => 'ID',
		'fields'  => 'ID',
	)
);
wp_set_current_user( (int) $admins[0] );

$words   = array( 'editorial', 'quality', 'publishing', 'review', 'content', 'policy', 'image', 'category', 'reader', 'draft' );
$content = '';
for ( $p = 0; $p < 40; $p++ ) {
	$sentence = array();
	for ( $w = 0; $w < 50; $w++ ) {
		$sentence[] = $words[ ( $p * 7 + $w * 3 ) % count( $words ) ];
	}
	$content .= "<!-- wp:paragraph -->\n<p>" . ucfirst( implode( ' ', $sentence ) ) . ".</p>\n<!-- /wp:paragraph -->\n\n";
}
$image = (int) $wpdb->get_var( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%' ORDER BY ID DESC LIMIT 1" );

$publishguard_guard = static function ( string $query ) use ( &$refused ): string {
	if ( preg_match( '/^\s*(ALTER|CREATE|DROP|TRUNCATE|RENAME|COMMIT|ROLLBACK|START\s+TRANSACTION|BEGIN|SET\s+(?:@@)?autocommit|LOCK\s|UNLOCK\s|SAVEPOINT|RELEASE)\b/i', $query ) ) {
		$refused[] = substr( $query, 0, 60 );
		return 'SELECT 1';
	}
	return $query;
};

// Open the transaction first, then refuse anything that would end it. Stop
// before any write unless the server confirms the transaction is open.
$wpdb->query( 'START TRANSACTION' );
if ( '1' !== (string) $wpdb->get_var( 'SELECT @@in_transaction' ) ) {
	$wpdb->query( 'ROLLBACK' );
	fwrite( STDERR, "Could not open a transaction; nothing measured, nothing written.\n" );
	exit( 2 );
}
add_filter( 'query', $publishguard_guard, PHP_INT_MAX );
$results = array();
try {
	$term     = wp_insert_term( 'PG perf ' . wp_generate_password( 6, false ), 'category' );
	$category = is_array( $term ) ? (int) $term['term_id'] : 0;
	$base     = array(
		'post_title'    => 'Measured post',
		'post_content'  => $content,
		'post_excerpt'  => 'A short hand-written excerpt.',
		'post_status'   => 'publish',
		'post_type'     => 'post',
		'post_author'   => get_current_user_id(),
		'post_category' => array( $category ),
		'tags_input'    => array( 'perf', 'publishguard' ),
	);
	if ( $image > 0 ) {
		$base['_thumbnail_id'] = $image;
	}

	// 1. Api::check(), no writes; the title changes so no cached decision is reused.
	foreach ( array( 'disabled', 'block' ) as $action ) {
		$settings = publishguard_perf_settings( $action );
		$times    = array();
		$queries  = array();
		for ( $i = 0; $i <= $iterations; $i++ ) {
			$postarr               = $base;
			$postarr['post_title'] = "Measured post {$action} {$i}";
			$q                     = $wpdb->num_queries;
			$t                     = hrtime( true );
			\PublishGuard\Publishing\Api::check( $postarr );
			if ( 0 === $i ) {
				continue; // Warm-up: class loading and first facts.
			}
			$times[]   = ( hrtime( true ) - $t ) / 1e6;
			$queries[] = $wpdb->num_queries - $q;
		}
		$results[ "Api::check, rules {$action}" ] = array( $times, $queries );
	}

	// 2. Real REST publish with enforcement on and off. Rules at Warn, so both
	// publish and every rule is still evaluated (Block would refuse the post
	// on a site without images and measure a cheaper, refused request).
	$settings = publishguard_perf_settings( 'warn' );
	foreach ( array( 'on', 'off' ) as $mode ) {
		$enforce = 'on' === $mode ? '__return_true' : '__return_false';
		add_filter( 'publishguard_enforce', $enforce, PHP_INT_MAX );
		$times   = array();
		$queries = array();
		$status  = array();
		for ( $i = 0; $i <= $iterations; $i++ ) {
			$request = new WP_REST_Request( 'POST', '/wp/v2/posts' );
			$request->set_param( 'title', "Measured REST post {$mode} {$i}" );
			$request->set_param( 'content', $content );
			$request->set_param( 'excerpt', 'A short hand-written excerpt.' );
			$request->set_param( 'status', 'publish' );
			$request->set_param( 'categories', array( $category ) );
			if ( $image > 0 ) {
				$request->set_param( 'featured_media', $image );
			}
			$q        = $wpdb->num_queries;
			$t        = hrtime( true );
			$response = rest_do_request( $request );
			$elapsed  = ( hrtime( true ) - $t ) / 1e6;
			$status[] = $response->get_status();
			if ( 0 === $i ) {
				continue;
			}
			$times[]   = $elapsed;
			$queries[] = $wpdb->num_queries - $q;
		}
		remove_filter( 'publishguard_enforce', $enforce, PHP_INT_MAX );
		$results[ "REST publish, enforcement {$mode}" ] = array( $times, $queries, array_count_values( $status ) );
	}
} finally {
	remove_filter( 'query', $publishguard_guard, PHP_INT_MAX );
	$wpdb->query( 'ROLLBACK' );
	wp_cache_flush();
}

// Nothing may survive the rollback.
$left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_title LIKE 'Measured REST post %'" )
	+ (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->terms} WHERE name LIKE 'PG perf %'" );
if ( 0 !== $left ) {
	fwrite( STDERR, "ROLLBACK FAILED: {$left} rows remain (posts titled 'Measured REST post …', terms 'PG perf …').\n" );
	exit( 3 );
}

printf( "# PHP %s, WordPress %s, MariaDB %s; %d iterations after 1 warm-up; featured image: %s\n", PHP_VERSION, get_bloginfo( 'version' ), $wpdb->db_version(), $iterations, $image > 0 ? "attachment {$image}" : 'none on this site (image rules NOT_EVALUATED/fail)' );
printf( "%-36s %10s %10s %9s %s\n", 'Measurement', 'median ms', 'p95 ms', 'queries', 'notes' );
foreach ( $results as $name => $row ) {
	[ $median, $p95 ] = publishguard_perf_stats( $row[0] );
	[ $qmed ]         = publishguard_perf_stats( $row[1] );
	$notes            = isset( $row[2] ) ? 'HTTP status ' . wp_json_encode( $row[2] ) : '';
	printf( "%-36s %10.2f %10.2f %9d %s\n", $name, $median, $p95, $qmed, $notes );
}
[ $on ]  = publishguard_perf_stats( $results['REST publish, enforcement on'][0] );
[ $off ] = publishguard_perf_stats( $results['REST publish, enforcement off'][0] );
[ $qon ]  = publishguard_perf_stats( $results['REST publish, enforcement on'][1] );
[ $qoff ] = publishguard_perf_stats( $results['REST publish, enforcement off'][1] );
printf( "# PublishGuard cost per REST publish (median): %+.2f ms, %+d queries; peak memory %.1f MiB\n", $on - $off, $qon - $qoff, memory_get_peak_usage( true ) / 1048576 );
printf( "# HTTP requests attempted: %d; refused statements: %d; rolled back: yes (checked)\n", $http, count( $refused ) );
exit( 0 === $http && array() === $refused ? 0 : 1 );
