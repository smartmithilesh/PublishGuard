<?php
/**
 * Contract fixtures for the Pro SEO adapters (sprint 8 design, docs/SEO_ADAPTERS.md).
 *
 * The adapters themselves belong to PublishGuard Pro. This test keeps the
 * fixtures well-formed and self-consistent: a small reference normaliser,
 * defined here and nowhere in the shipped plugin, must reproduce every
 * expected fact. The Pro adapters must pass the same fixtures.
 *
 * @package PublishGuard
 */

declare(strict_types=1);

namespace PublishGuard\Tests\Unit\Integrations;

use PHPUnit\Framework\TestCase;

final class SeoAdapterContractTest extends TestCase {

	private const FILE = __DIR__ . '/../../fixtures/seo/contract.json';

	/** Versions read for the design; any other version is "untested". */
	private const TESTED = array(
		'yoast'    => '29.1',
		'rankmath' => '1.0.285',
		'aioseo'   => '5.0.6.2',
	);

	/**
	 * Decoded fixture file.
	 *
	 * @return array<string, mixed>
	 */
	private static function contract(): array {
		$data = json_decode( (string) file_get_contents( self::FILE ), true, 32, JSON_THROW_ON_ERROR );
		self::assertIsArray( $data );

		return $data;
	}

	public function test_file_shape(): void {
		$data = self::contract();

		self::assertSame( 1, $data['schema'] );
		self::assertSame( array( 'title', 'description', 'focus_keyword', 'noindex' ), $data['fields'] );
		self::assertSame( array( 'explicit', 'template', 'absent', 'unknown' ), array_keys( $data['states'] ) );
		self::assertSame( array( 'yoast', 'rankmath', 'aioseo' ), array_keys( $data['vendors'] ) );

		foreach ( $data['vendors'] as $id => $vendor ) {
			self::assertSame( self::TESTED[ $id ], $vendor['version_read'], $id );
			self::assertMatchesRegularExpression( '/^[0-9a-f]{64}$/', $vendor['zip_sha256'], $id );
			self::assertSame( $data['fields'], array_keys( $vendor['storage'] ), $id );
			self::assertNotSame( '', $vendor['block_editor_save'], $id );
			self::assertNotSame( '', $vendor['classic_editor_save'], $id );
		}

		$ids = array();
		foreach ( $data['cases'] as $case ) {
			self::assertArrayNotHasKey( $case['id'], $ids, 'duplicate case id' );
			$ids[ $case['id'] ] = true;
			self::assertContains( $case['path'], $data['paths'], $case['id'] );
			self::assertSame( $data['fields'], array_keys( $case['expected'] ), $case['id'] );
			foreach ( $case['expected'] as $field => $fact ) {
				self::assertArrayHasKey( $fact['state'], $data['states'], "{$case['id']} {$field}" );
				self::assertIsBool( $fact['fresh'], "{$case['id']} {$field}" );
				if ( in_array( $fact['state'], array( 'explicit', 'template' ), true ) ) {
					self::assertArrayHasKey( 'value', $fact, "{$case['id']} {$field}" );
				} else {
					self::assertArrayNotHasKey( 'value', $fact, "{$case['id']} {$field}: absent and unknown facts carry no value" );
				}
			}
		}
	}

	/**
	 * Every vendor has the cases sprint 11 needs; the environment cases exist.
	 */
	public function test_coverage(): void {
		$seen = array();
		foreach ( self::contract()['cases'] as $case ) {
			$vendor = $case['vendor'] ?? 'none';
			foreach ( $case['expected'] as $field => $fact ) {
				$seen[ $vendor ][ $case['path'] ][ $fact['state'] ][ $field ] = true;
				$seen[ $vendor ]['fresh'][ $fact['fresh'] ? 'yes' : 'no' ] = true;
			}
			if ( isset( $case['expected']['noindex']['value'] ) ) {
				$seen[ $vendor ]['noindex'][ $case['expected']['noindex']['value'] ? 'yes' : 'no' ] = true;
			}
		}

		foreach ( array_keys( self::TESTED ) as $vendor ) {
			foreach ( array( 'explicit', 'template', 'absent' ) as $state ) {
				self::assertArrayHasKey( $state, $seen[ $vendor ]['cron'], "{$vendor}: cron {$state}" );
			}
			self::assertArrayHasKey( 'block_editor', $seen[ $vendor ], "{$vendor}: block editor case" );
			self::assertEqualsCanonicalizing( array( 'yes', 'no' ), array_keys( $seen[ $vendor ]['noindex'] ), "{$vendor}: noindex on and off" );
			self::assertCount( 2, $seen[ $vendor ]['fresh'], "{$vendor}: fresh and stale facts" );
		}

		$codes = array();
		foreach ( self::contract()['cases'] as $case ) {
			$codes[] = $case['expected']['description']['code'] ?? null;
		}
		foreach ( array( 'seo.no_adapter', 'seo.multiple_vendors', 'seo.untested_version' ) as $code ) {
			self::assertContains( $code, $codes );
		}
	}

	/**
	 * Fixture cases.
	 *
	 * @return iterable<string, array{0: array<string, mixed>}>
	 */
	public static function cases(): iterable {
		foreach ( self::contract()['cases'] as $case ) {
			yield $case['id'] => array( $case );
		}
	}

	/**
	 * The reference normaliser reproduces every expected fact.
	 *
	 * @dataProvider cases
	 *
	 * @param array<string, mixed> $c Case.
	 */
	public function test_reference_normaliser( array $c ): void {
		self::assertSame( self::sorted( $c['expected'] ), self::sorted( self::normalise( $c, self::contract()['vendors'] ) ) );
	}

	/**
	 * Reference: stored data and request meta to facts.
	 *
	 * @param array<string, mixed> $c       Case.
	 * @param array<string, mixed> $vendors Vendor descriptions.
	 * @return array<string, array<string, mixed>>
	 */
	private static function normalise( array $c, array $vendors ): array {
		$fields = array( 'title', 'description', 'focus_keyword', 'noindex' );
		// Only a scheduled publication reads values that are certainly final.
		$fresh = 'cron' === $c['path'];

		$code = null;
		if ( array() === $c['active'] ) {
			$code = 'seo.no_adapter';
		} elseif ( count( $c['active'] ) > 1 ) {
			$code = 'seo.multiple_vendors';
		} elseif ( isset( $c['vendor_version'] ) && self::TESTED[ $c['vendor'] ] !== $c['vendor_version'] ) {
			$code = 'seo.untested_version';
		}
		if ( null !== $code ) {
			return array_fill_keys(
				$fields,
				array(
					'state' => 'unknown',
					'fresh' => $fresh,
					'code'  => $code,
				)
			);
		}

		$vendor  = $c['vendor'];
		$pattern = '/' . $vendors[ $vendor ]['template_pattern'] . '/';
		$raw     = self::raw( $vendor, $c );
		$facts   = array();
		foreach ( $fields as $field ) {
			$value  = $raw[ $field ]['value'];
			$is_new = $raw[ $field ]['in_request'];
			$fact   = 'noindex' === $field ? self::noindex( $value ) : self::text( $value, $pattern );
			if ( 'focus_keyword' === $field && 'explicit' === $fact['state'] && 'rankmath' === $vendor ) {
				// Rank Math stores a comma-separated list; the first is the focus keyword.
				$fact['value'] = trim( explode( ',', $fact['value'] )[0] );
			}
			$fact['fresh']   = $fresh || $is_new;
			$facts[ $field ] = $fact;
		}

		return $facts;
	}

	/**
	 * Raw vendor values per field, with whether they came in this request.
	 *
	 * @param string               $vendor Vendor ID.
	 * @param array<string, mixed> $c      Case.
	 * @return array<string, array{value: mixed, in_request: bool}>
	 */
	private static function raw( string $vendor, array $c ): array {
		if ( 'aioseo' === $vendor ) {
			$row = $c['stored_row'] ?? null;
			$row = is_array( $row ) ? $row : array();
			$out = array();
			foreach ( array( 'title', 'description', 'focus_keyword' ) as $field ) {
				$out[ $field ] = array(
					'value'      => $row[ $field ] ?? '',
					'in_request' => false,
				);
			}
			$out['noindex'] = array(
				'value'      => ( ! isset( $row['robots_default'] ) || 1 === $row['robots_default'] ) ? null : 1 === ( $row['robots_noindex'] ?? 0 ),
				'in_request' => false,
			);

			return $out;
		}

		$keys = array(
			'yoast'    => array(
				'title'         => '_yoast_wpseo_title',
				'description'   => '_yoast_wpseo_metadesc',
				'focus_keyword' => '_yoast_wpseo_focuskw',
				'noindex'       => '_yoast_wpseo_meta-robots-noindex',
			),
			'rankmath' => array(
				'title'         => 'rank_math_title',
				'description'   => 'rank_math_description',
				'focus_keyword' => 'rank_math_focus_keyword',
				'noindex'       => 'rank_math_robots',
			),
		)[ $vendor ];

		// Only Yoast's fields are REST post meta; other keys in "meta" are ignored by core.
		$request = 'yoast' === $vendor && 'rest' === $c['path'] && is_array( $c['request_meta'] ?? null ) ? $c['request_meta'] : array();
		$out     = array();
		foreach ( $keys as $field => $key ) {
			$in_request = array_key_exists( $key, $request );
			$value      = $in_request ? $request[ $key ] : ( $c['stored'][ $key ] ?? null );
			if ( 'noindex' === $field ) {
				$value = 'yoast' === $vendor
					? array(
						'1' => true,
						'2' => false,
					)[ (string) $value ] ?? null
					: ( is_array( $value ) && array() !== $value ? in_array( 'noindex', $value, true ) : null );
			}
			$out[ $field ] = array(
				'value'      => $value,
				'in_request' => $in_request,
			);
		}

		return $out;
	}

	/**
	 * Text field: explicit, template or absent. Whitespace, NBSP and zero-width characters are blank.
	 *
	 * @param mixed  $value   Raw value.
	 * @param string $pattern Replacement-variable pattern.
	 * @return array<string, mixed>
	 */
	private static function text( mixed $value, string $pattern ): array {
		$value = is_string( $value ) ? $value : '';
		if ( '' === (string) preg_replace( '/[\s\x{00A0}\x{200B}-\x{200D}\x{FEFF}]+/u', '', $value ) ) {
			return array( 'state' => 'absent' );
		}

		return array(
			'state' => 1 === preg_match( $pattern, $value ) ? 'template' : 'explicit',
			'value' => $value,
		);
	}

	/**
	 * Noindex: true/false when set on the post, absent when the post type default applies.
	 *
	 * @param mixed $value True, false or null.
	 * @return array<string, mixed>
	 */
	private static function noindex( mixed $value ): array {
		return null === $value ? array( 'state' => 'absent' ) : array(
			'state' => 'explicit',
			'value' => (bool) $value,
		);
	}

	/**
	 * Facts with keys sorted, for comparison.
	 *
	 * @param array<string, array<string, mixed>> $facts Facts.
	 * @return array<string, array<string, mixed>>
	 */
	private static function sorted( array $facts ): array {
		foreach ( $facts as &$fact ) {
			ksort( $fact );
		}

		return $facts;
	}
}
