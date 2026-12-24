<?php
/**
 * Tests for the pure-PHP ZIP writer and reader.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Unit\Support;

use KaihatsuRoom\Support\ZipReader;
use KaihatsuRoom\Support\ZipStream;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ZipStreamTest extends TestCase {

	private function write_zip( callable $build ) {
		$tmp = tempnam( sys_get_temp_dir(), 'ddk-zip-' );
		$zip = new ZipStream( $tmp );
		$build( $zip );
		$zip->close();
		return $tmp;
	}

	public function test_stream_writes_valid_zip_entry() {
		$chunks   = array( 'hello ', 'world', "\n", str_repeat( 'abc123', 1000 ) );
		$expected = implode( '', $chunks );

		$tmp = $this->write_zip(
			static function ( ZipStream $zip ) use ( $chunks ) {
				$zip->add_stream(
					'folder/test.txt',
					static function ( $emit ) use ( $chunks ) {
						foreach ( $chunks as $chunk ) {
							$emit( $chunk );
						}
					}
				);
			}
		);

		$this->assertStringStartsWith( "PK\x03\x04", (string) file_get_contents( $tmp ) );

		$reader  = new ZipReader( $tmp );
		$entries = $reader->get_entries();
		$this->assertCount( 1, $entries );
		$this->assertSame( 'folder/test.txt', $entries[0]['name'] );
		$this->assertFalse( $entries[0]['is_dir'] );
		$this->assertSame( $expected, $reader->get_entry_contents( $entries[0] ) );
		$reader->close();
		unlink( $tmp );
	}

	public function test_stream_supports_empty_entry() {
		$tmp = $this->write_zip(
			static function ( ZipStream $zip ) {
				$zip->add_stream(
					'empty.sql',
					static function ( $emit ) {
						$emit( '' );
					}
				);
			}
		);

		$reader  = new ZipReader( $tmp );
		$entries = $reader->get_entries();
		$this->assertCount( 1, $entries );
		$this->assertSame( '', $reader->get_entry_contents( $entries[0] ) );
		$reader->close();
		unlink( $tmp );
	}

	public function test_stream_writes_directory_and_utf8_filename() {
		$tmp = $this->write_zip(
			static function ( ZipStream $zip ) {
				$zip->add_directory( 'wp-content/uploads' );
				$zip->add_stream(
					'wp-content/uploads/日本語.txt',
					static function ( $emit ) {
						$emit( 'こんにちは' );
					}
				);
			}
		);

		$reader  = new ZipReader( $tmp );
		$entries = $reader->get_entries();
		$this->assertCount( 2, $entries );
		$this->assertSame( 'wp-content/uploads/', $entries[0]['name'] );
		$this->assertTrue( $entries[0]['is_dir'] );
		$this->assertSame( 'wp-content/uploads/日本語.txt', $entries[1]['name'] );
		$this->assertSame( 'こんにちは', $reader->get_entry_contents( $entries[1] ) );
		$reader->close();
		unlink( $tmp );
	}

	public function test_reader_rejects_non_zip_and_corrupted_data() {
		$tmp = tempnam( sys_get_temp_dir(), 'ddk-bad-' );
		file_put_contents( $tmp, 'not a zip file' );

		try {
			new ZipReader( $tmp );
			$this->fail( 'Expected RuntimeException for invalid ZIP.' );
		} catch ( RuntimeException $e ) {
			$this->assertNotSame( '', $e->getMessage() );
		}
		unlink( $tmp );

		$tmp   = $this->write_zip(
			static function ( ZipStream $zip ) {
				$zip->add_stream(
					'corrupt.txt',
					static function ( $emit ) {
						$emit( 'original contents' );
					}
				);
			}
		);
		$bytes = (string) file_get_contents( $tmp );
		// Flip a byte inside the compressed data area.
		$bytes[50] = chr( ord( $bytes[50] ) ^ 0xff );
		file_put_contents( $tmp, $bytes );

		$reader  = new ZipReader( $tmp );
		$entries = $reader->get_entries();

		try {
			$reader->get_entry_contents( $entries[0] );
			$this->fail( 'Expected RuntimeException for corrupted entry.' );
		} catch ( RuntimeException $e ) {
			$this->assertNotSame( '', $e->getMessage() );
		}
		$reader->close();
		unlink( $tmp );
	}
}
