<?php
/**
 * Tests for release ZIP and checksum verification.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Update;

use KaihatsuRoom\Update\PackageVerifier;
use KaihatsuRoom\Support\ZipStream;
use WP_UnitTestCase;

class PackageVerifierTest extends WP_UnitTestCase {

	/**
	 * Temporary files created by tests.
	 *
	 * @var string[]
	 */
	private $files = array();

	public function tear_down() {
		foreach ( $this->files as $file ) {
			if ( is_file( $file ) ) {
				unlink( $file );
			}
		}
		$this->files = array();
		parent::tear_down();
	}

	/**
	 * Create a ZIP fixture.
	 *
	 * @param array $entries Entry path => content.
	 * @return array{path:string,sha256:string}
	 */
	private function make_zip( $entries ) {
		$path          = tempnam( get_temp_dir(), 'ddk-package-' ) . '.zip';
		$this->files[] = $path;
		$zip           = new ZipStream( $path );
		foreach ( $entries as $name => $content ) {
			$zip->add_stream(
				$name,
				static function ( $emit ) use ( $content ) {
					$emit( $content );
				}
			);
		}
		$zip->close();
		return array(
			'path'   => $path,
			'sha256' => hash_file( 'sha256', $path ),
		);
	}

	/**
	 * Main plugin file content with a version.
	 *
	 * @param string $version Version.
	 * @return string
	 */
	private function main_file( $version = '2.0.0' ) {
		return "<?php\n/**\n * Plugin Name: 開発室 (kaihatsu-room)\n * Version: " . $version . "\n */\n";
	}

	public function test_trusted_package_url_validation() {
		$this->assertTrue( PackageVerifier::is_trusted_package_url( 'https://github.com/aozora0000/kaihatsu-room/releases/download/v2.0.0/kaihatsu-room.zip' ) );
		$this->assertFalse( PackageVerifier::is_trusted_package_url( 'http://github.com/aozora0000/kaihatsu-room/releases/download/v2.0.0/kaihatsu-room.zip' ) );
		$this->assertFalse( PackageVerifier::is_trusted_package_url( 'https://github.com/other/repo/releases/download/v2.0.0/kaihatsu-room.zip' ) );
		$this->assertFalse( PackageVerifier::is_trusted_package_url( 'https://github.com/aozora0000/kaihatsu-room/releases/download/v2.0.0/other.zip' ) );
		$this->assertFalse( PackageVerifier::is_trusted_package_url( 'https://user:pass@github.com/aozora0000/kaihatsu-room/releases/download/v2.0.0/kaihatsu-room.zip' ) );
		$this->assertFalse( PackageVerifier::is_trusted_package_url( 'https://github.com:8443/aozora0000/kaihatsu-room/releases/download/v2.0.0/kaihatsu-room.zip' ) );
	}

	public function test_verify_zip_accepts_root_and_wrapper_layouts() {
		$root = $this->make_zip(
			array(
				'kaihatsu-room.php' => $this->main_file( '2.0.0' ),
				'assets/admin.css'  => 'body{}',
				'src/Admin.php'     => '<?php',
			)
		);
		$this->assertTrue( PackageVerifier::verify_zip( $root['path'], $root['sha256'], '2.0.0' ) );

		$wrapped = $this->make_zip(
			array(
				'kaihatsu-room/kaihatsu-room.php' => $this->main_file( '2.0.0' ),
				'kaihatsu-room/assets/admin.css'  => 'body{}',
			)
		);
		$this->assertTrue( PackageVerifier::verify_zip( $wrapped['path'], $wrapped['sha256'], '2.0.0' ) );
	}

	public function test_verify_zip_rejects_checksum_mismatch_and_invalid_main_file() {
		$root = $this->make_zip(
			array(
				'kaihatsu-room.php' => $this->main_file( '2.0.0' ),
			)
		);
		$error = PackageVerifier::verify_zip( $root['path'], str_repeat( 'b', 64 ), '2.0.0' );
		$this->assertWPError( $error );
		$this->assertSame( 'package_checksum_mismatch', $error->get_error_code() );

		$error = PackageVerifier::verify_zip( $root['path'], $root['sha256'], '9.9.9' );
		$this->assertWPError( $error );
		$this->assertSame( 'package_version_mismatch', $error->get_error_code() );

		$missing = $this->make_zip( array( 'assets/admin.css' => 'body{}' ) );
		$error   = PackageVerifier::verify_zip( $missing['path'], $missing['sha256'], '2.0.0' );
		$this->assertWPError( $error );
		$this->assertSame( 'package_main_file_missing', $error->get_error_code() );
	}

	public function test_verify_zip_rejects_unsafe_paths_and_mixed_layout() {
		$unsafe = $this->make_zip(
			array(
				'../evil.php'       => '<?php',
				'kaihatsu-room.php' => $this->main_file( '2.0.0' ),
			)
		);
		$error = PackageVerifier::verify_zip( $unsafe['path'], $unsafe['sha256'], '2.0.0' );
		$this->assertWPError( $error );
		$this->assertSame( 'package_zip_unsafe', $error->get_error_code() );

		$mixed = $this->make_zip(
			array(
				'kaihatsu-room/kaihatsu-room.php' => $this->main_file( '2.0.0' ),
				'extra.txt'                       => 'unexpected',
			)
		);
		$error = PackageVerifier::verify_zip( $mixed['path'], $mixed['sha256'], '2.0.0' );
		$this->assertWPError( $error );
		$this->assertSame( 'package_zip_layout', $error->get_error_code() );

		$duplicate = $this->make_zip(
			array(
				'kaihatsu-room.php'               => $this->main_file( '2.0.0' ),
				'kaihatsu-room/kaihatsu-room.php' => $this->main_file( '2.0.0' ),
			)
		);
		$error = PackageVerifier::verify_zip( $duplicate['path'], $duplicate['sha256'], '2.0.0' );
		$this->assertWPError( $error );
		$this->assertSame( 'package_main_file_duplicate', $error->get_error_code() );
	}

	public function test_download_verified_rejects_untrusted_url_without_network() {
		$result = PackageVerifier::download_verified( 'https://evil.example/kaihatsu-room.zip', str_repeat( 'a', 64 ), '2.0.0' );
		$this->assertWPError( $result );
		$this->assertSame( 'package_url_untrusted', $result->get_error_code() );
	}
}
