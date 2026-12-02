<?php
/** Measurements, experiment hints, and dictionary publication against real WordPress. */
declare(strict_types=1);

namespace GTPerformance\Tests\Integration;

use GTPerformance\Core\Settings;
use GTPerformance\Optimization\DictionaryDelivery;
use GTPerformance\Optimization\LoadingMetrics;
use PHPUnit\Framework\TestCase;

final class DeliveryExperimentsTest extends TestCase {
	private mixed $saved;
	private mixed $index;
	private array $bundles;
	private string $group = 'fixture-template|mobile';
	private string $name;
	private mixed $oldGroup;

	protected function setUp(): void {
		$this->saved = get_option( Settings::OPTION );
		$this->index = get_option( LoadingMetrics::INDEX );
		$this->name = 'gtperf_loading_' . md5( $this->group );
		$this->oldGroup = get_option( $this->name );
		$this->bundles = [ get_option( DictionaryDelivery::DATA ), get_option( DictionaryDelivery::META ) ];
		delete_option( DictionaryDelivery::DATA );
		delete_option( $this->name );
		$s = Settings::all();
		$s['delivery'] = [ 'mode' => 'trial', 'target' => $this->group . '|text', 'font' => '/font.woff2', 'dictionary' => true ];
		update_option( Settings::OPTION, $s );
	}

	protected function tearDown(): void {
		foreach ( [ Settings::OPTION => $this->saved, LoadingMetrics::INDEX => $this->index, $this->name => $this->oldGroup, DictionaryDelivery::DATA => $this->bundles[0], DictionaryDelivery::META => $this->bundles[1] ] as $name => $value ) {
			false === $value ? delete_option( $name ) : update_option( $name, $value, false );
		}
	}

	private function sample( array $changes = [], ?string $origin = null ): \WP_REST_Response {
		$epoch = LoadingMetrics::epoch();
		$r = new \WP_REST_Request( 'POST', '/gt-performance/v1/loading-sample' );
		$r->set_header( 'origin', $origin ?? home_url() );
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( wp_json_encode( $changes + [
			'epoch' => $epoch, 'template' => 'fixture-template', 'token' => LoadingMetrics::token( 'fixture-template', $epoch ),
			'viewport' => 'mobile', 'arm' => 'control', 'winner' => 'text', 'lcp' => 1200, 'cls' => 0, 'inp' => null,
		] ) );
		return LoadingMetrics::ingest( $r );
	}

	public function test_only_valid_same_origin_samples_enter_the_correct_cohort(): void {
		foreach ( [ ['token'=>'wrong'], ['viewport'=>'large'], ['arm'=>'hint','template'=>'wrong'], ['lcp'=>-1], ['winner'=>'private text'], ['viewport'=>'desktop'] ] as $changes ) {
			self::assertSame( 400, $this->sample( $changes )->get_status() );
		}
		self::assertSame( 400, $this->sample( [], 'https://another.test' )->get_status() );
		self::assertSame( 204, $this->sample()->get_status() );
		self::assertSame( 204, $this->sample()->get_status() );
		$rows = array_values( array_filter( LoadingMetrics::report(), fn($r) => $r['group'] === $this->group ) );
		self::assertCount( 1, $rows );
		self::assertSame( 1, $rows[0]['n'] );
		self::assertSame( 1200, $rows[0]['lcp'] );
		self::assertSame( 0, $rows[0]['cls'] );
		self::assertNull( $rows[0]['inp'] );
	}

	public function test_candidate_threshold_and_p75_exclude_expired_samples(): void {
		update_option( LoadingMetrics::INDEX, [ $this->group => time() ], false );
		$items = [];
		for ( $i = 1; $i <= 40; $i++ ) {
			$items[] = [ time(), $i<=32 ? 'img-2' : 'text', $i * 100, 2, null ];
		}
		$items[] = [ time()-30*DAY_IN_SECONDS, 'text', 120000, 1000, null ];
		update_option( $this->name, [ 'epoch'=>LoadingMetrics::epoch(), 'observe'=>$items ], false );
		$row = LoadingMetrics::report()[0];
		self::assertSame( 40, $row['n'] );
		self::assertSame( 3000, $row['lcp'] );
		self::assertSame( $this->group.'|img-2', $row['candidate'] );
	}

	public function test_hourly_maintenance_removes_expired_groups(): void {
		update_option( LoadingMetrics::INDEX, [ $this->group => time() - 30 * DAY_IN_SECONDS ], false );
		update_option( $this->name, [ 'last' => time() - 30 * DAY_IN_SECONDS ], false );
		LoadingMetrics::expire();
		self::assertFalse( get_option( $this->name ) );
		self::assertArrayNotHasKey( $this->group, get_option( LoadingMetrics::INDEX ) );
	}

	public function test_published_bundle_negotiation_and_disabled_fallback(): void {
		$name = 'gtperf-bundle-' . wp_generate_uuid4();
		$dir = WP_CONTENT_DIR . '/plugins/' . $name;
		mkdir( $dir );
		$source = 'content/plugins/' . $name . '/test.js';
		$old = str_repeat( "console.log('first');\n", 500 );
		$new = $old . "console.log('second');";
		try {
			file_put_contents( $dir . '/test.js', $old );
			$first = DictionaryDelivery::publish( 'test', $source );
			self::assertIsArray( $first );
			file_put_contents( $dir . '/test.js', $new );
			self::assertInstanceOf( \WP_Error::class, DictionaryDelivery::publish( 'test', $source, '{"from":"wrong"}' ) );
			$second = DictionaryDelivery::publish( 'test', $source );
			self::assertSame( $first['version'], $second['previous'] );
			$encoded = rtrim( strtr( base64_encode( $source ), '+/', '-_' ), '=' );
			$family = $encoded . '.' . substr(hash_hmac('sha256','bundle|'.get_current_blog_id().'|'.$encoded,wp_salt('auth')),0,24);
			$r = new \WP_REST_Request( 'GET' );
			$r->set_url_params( [ 'family'=>$family, 'version'=>$second['version'] ] );
			$r->set_header( 'accept-encoding', 'dcz, gzip' );
			$r->set_header( 'available-dictionary', ':wrong:' );
			$delivery = new DictionaryDelivery();
			$result = $delivery->respond( $r );
			self::assertSame( 'gzip', $result->get_headers()['Content-Encoding'] );
			self::assertSame( $new, gzdecode( $result->get_data() ) );
			self::assertStringContainsString( 'Available-Dictionary', $result->get_headers()['Vary'] );
			self::assertSame( 'no-store', $result->get_headers()['CDN-Cache-Control'] );
			$r->set_header( 'accept-encoding', 'gzip;q=0, identity;q=0, dcz;q=0' );
			self::assertSame( 406, $delivery->respond($r)->get_status() );
			$r->set_header( 'accept-encoding', 'identity' );
			$r->set_url_params( [ 'family'=>$family, 'version'=>$first['version'] ] );
			self::assertSame( $old, $delivery->respond($r)->get_data() );
			$s = Settings::all(); $s['delivery']['dictionary'] = false; update_option(Settings::OPTION,$s);
			self::assertSame( 302, $delivery->respond($r)->get_status() );
		} finally {
			unlink( $dir . '/test.js' );
			rmdir( $dir );
		}
	}
}
