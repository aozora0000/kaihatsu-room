<?php
/**
 * Minimal streaming ZIP writer.
 *
 * Writes ZIP entries directly to a stream using data descriptors, so large
 * payloads can be downloaded without buffering the whole archive in memory or
 * writing temporary files to disk. The destination can also be a file path
 * for stored backups; this implementation is pure PHP and does not require
 * the ZipArchive extension or Phar.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Support;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal streaming ZIP writer.
 */
class ZipStream {

	/**
	 * Output stream.
	 *
	 * @var resource|null
	 */
	private $handle;

	/**
	 * Whether this writer opened (and should close) the stream.
	 *
	 * @var bool
	 */
	private $owns_handle = false;

	/**
	 * Whether to flush after every chunk (for streaming downloads).
	 *
	 * @var bool
	 */
	private $flush = true;

	/**
	 * Number of bytes written to the output stream.
	 *
	 * @var int
	 */
	private $offset = 0;

	/**
	 * Central directory entries.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private $entries = array();

	/**
	 * State for the entry currently being written.
	 *
	 * @var array<string,mixed>|null
	 */
	private $current = null;

	/**
	 * Whether the archive has been finalized.
	 *
	 * @var bool
	 */
	private $finished = false;

	/**
	 * Constructor.
	 *
	 * @param string|resource $destination Output stream or file path. Defaults to php://output.
	 * @throws RuntimeException When the output stream cannot be opened.
	 */
	public function __construct( $destination = 'php://output' ) {
		if ( is_resource( $destination ) ) {
			$this->handle = $destination;
			return;
		}

		$destination  = (string) $destination;
		$this->handle = fopen( $destination, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! is_resource( $this->handle ) ) {
			throw new RuntimeException( 'ZIP 出力ストリームを開けませんでした。' );
		}
		$this->owns_handle = true;
		$this->flush       = 'php://output' === $destination;
	}

	/**
	 * Add an empty directory entry.
	 *
	 * @param string $dirname Entry name inside the ZIP archive.
	 * @throws RuntimeException When writing fails.
	 */
	public function add_directory( $dirname ) {
		$dirname = rtrim( ltrim( str_replace( array( '\\', "\r", "\n", "\0" ), array( '/', '', '', '' ), (string) $dirname ), '/' ), '/' );
		if ( '' === $dirname ) {
			return;
		}
		$this->add_stream(
			$dirname . '/',
			static function ( $emit ) {
				$emit( '' );
			}
		);
	}

	/**
	 * Add a streamed file entry.
	 *
	 * The writer callback receives a callable that accepts string chunks.
	 *
	 * @param string   $filename Entry name inside the ZIP archive.
	 * @param callable $writer   Callback that emits the uncompressed data.
	 * @throws RuntimeException When writing fails.
	 */
	public function add_stream( $filename, callable $writer ) {
		if ( $this->finished ) {
			throw new RuntimeException( 'ZIP アーカイブはすでに完了しています。' );
		}
		if ( null !== $this->current ) {
			throw new RuntimeException( '前の ZIP エントリが完了していません。' );
		}

		$original_filename = (string) $filename;
		$filename          = ltrim( str_replace( array( '\\', "\r", "\n", "\0" ), array( '/', '', '', '' ), $original_filename ), '/' );
		if ( '' === $filename ) {
			throw new RuntimeException( 'ZIP エントリ名が空です。' );
		}
		$is_directory = '/' === substr( $original_filename, -1 );

		$use_deflate  = ! $is_directory && function_exists( 'deflate_init' ) && function_exists( 'deflate_add' ) && defined( 'ZLIB_ENCODING_RAW' );
		$method       = $use_deflate ? 8 : 0;
		$flags        = 0x0808; // Bit 3 (data descriptor) + bit 11 (UTF-8 filename).
		$dos          = self::dos_datetime( time() );
		$local_offset = $this->offset;

		$header = pack(
			'VvvvvvVVVvv',
			0x04034b50,
			20,
			$flags,
			$method,
			$dos['time'],
			$dos['date'],
			0,
			0,
			0,
			strlen( $filename ),
			0
		);
		$this->write_bytes( $header . $filename );

		$deflate_ctx = null;
		if ( $use_deflate ) {
			$deflate_ctx = deflate_init( ZLIB_ENCODING_RAW, array( 'level' => 6 ) );
			if ( false === $deflate_ctx ) {
				throw new RuntimeException( 'ZIP 圧縮ストリームを初期化できませんでした。' );
			}
		}

		$this->current = array(
			'crc_ctx'      => hash_init( 'crc32b' ),
			'deflate_ctx'  => $deflate_ctx,
			'method'       => $method,
			'uncompressed' => 0,
			'compressed'   => 0,
			'crc'          => 0,
			'finalized'    => false,
		);

		$writer(
			function ( $data ) {
				$this->write_current_data( (string) $data );
			}
		);

		$this->finish_current_data();

		$current       = $this->current;
		$this->current = null;

		$this->entries[] = array(
			'filename'     => $filename,
			'flags'        => $flags,
			'method'       => $method,
			'dos_time'     => $dos['time'],
			'dos_date'     => $dos['date'],
			'crc'          => $current['crc'],
			'compressed'   => $current['compressed'],
			'uncompressed' => $current['uncompressed'],
			'offset'       => $local_offset,
			'external'     => $is_directory ? 0x41ED0010 : 0x81A40000,
		);
	}

	/**
	 * Write the central directory and end-of-central-directory record.
	 *
	 * @throws RuntimeException When writing fails.
	 */
	public function finish() {
		if ( $this->finished ) {
			return;
		}
		if ( null !== $this->current ) {
			throw new RuntimeException( 'ZIP エントリが完了していません。' );
		}
		if ( ! is_resource( $this->handle ) ) {
			throw new RuntimeException( 'ZIP 出力ストリームが閉じられています。' );
		}

		$cd_offset = $this->offset;
		$cd        = '';
		foreach ( $this->entries as $entry ) {
			$cd .= pack(
				'VvvvvvvVVVvvvvvVV',
				0x02014b50,
				0x031E,
				20,
				$entry['flags'],
				$entry['method'],
				$entry['dos_time'],
				$entry['dos_date'],
				$entry['crc'],
				$entry['compressed'],
				$entry['uncompressed'],
				strlen( $entry['filename'] ),
				0,
				0,
				0,
				0,
				$entry['external'],
				$entry['offset']
			) . $entry['filename'];
		}

		$this->write_bytes( $cd );
		$count = count( $this->entries );
		$this->write_bytes(
			pack(
				'VvvvvVVv',
				0x06054b50,
				0,
				0,
				$count,
				$count,
				strlen( $cd ),
				$cd_offset,
				0
			)
		);
		$this->finished = true;
		fflush( $this->handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fflush
	}

	/**
	 * Finalize the archive and close the underlying stream when owned.
	 *
	 * @throws RuntimeException When writing fails.
	 */
	public function close() {
		$this->finish();
		if ( $this->owns_handle && is_resource( $this->handle ) ) {
			fclose( $this->handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		$this->handle = null;
	}

	/**
	 * Write a chunk of uncompressed data for the current entry.
	 *
	 * @param string $data Chunk.
	 * @throws RuntimeException When writing fails.
	 */
	private function write_current_data( $data ) {
		if ( null === $this->current || ! empty( $this->current['finalized'] ) ) {
			throw new RuntimeException( 'ZIP エントリの状態が不正です。' );
		}
		if ( '' === $data ) {
			return;
		}

		hash_update( $this->current['crc_ctx'], $data );
		$this->current['uncompressed'] += strlen( $data );

		if ( 8 === $this->current['method'] ) {
			$output = deflate_add( $this->current['deflate_ctx'], $data, ZLIB_NO_FLUSH );
			if ( false === $output ) {
				throw new RuntimeException( 'ZIP の圧縮に失敗しました。' );
			}
		} else {
			$output = $data;
		}

		if ( '' !== $output ) {
			$this->write_bytes( $output );
			$this->current['compressed'] += strlen( $output );
		}
	}

	/**
	 * Flush the deflate stream and write the data descriptor.
	 *
	 * @throws RuntimeException When writing fails.
	 */
	private function finish_current_data() {
		if ( null === $this->current || ! empty( $this->current['finalized'] ) ) {
			throw new RuntimeException( 'ZIP エントリの状態が不正です。' );
		}

		if ( 8 === $this->current['method'] ) {
			$output = deflate_add( $this->current['deflate_ctx'], '', ZLIB_FINISH );
			if ( false === $output ) {
				throw new RuntimeException( 'ZIP の圧縮終了に失敗しました。' );
			}
			if ( '' !== $output ) {
				$this->write_bytes( $output );
				$this->current['compressed'] += strlen( $output );
			}
		}

		$raw_crc                    = hash_final( $this->current['crc_ctx'], true );
		$crc                        = unpack( 'N', $raw_crc );
		$this->current['crc']       = isset( $crc[1] ) ? (int) $crc[1] : 0;
		$this->current['finalized'] = true;

		$this->write_bytes(
			pack(
				'VVVV',
				0x08074b50,
				$this->current['crc'],
				$this->current['compressed'],
				$this->current['uncompressed']
			)
		);
	}

	/**
	 * Write bytes to the output stream.
	 *
	 * @param string $bytes Bytes.
	 * @throws RuntimeException When writing fails.
	 */
	private function write_bytes( $bytes ) {
		if ( '' === $bytes ) {
			return;
		}
		if ( ! is_resource( $this->handle ) ) {
			throw new RuntimeException( 'ZIP 出力ストリームが閉じられています。' );
		}
		$length  = strlen( $bytes );
		$written = 0;
		while ( $written < $length ) {
			$result = fwrite( $this->handle, substr( $bytes, $written ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			if ( false === $result || 0 === $result ) {
				throw new RuntimeException( 'ZIP の出力に失敗しました。' );
			}
			$written += $result;
		}
		$this->offset += $length;
		if ( $this->flush && is_resource( $this->handle ) ) {
			fflush( $this->handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fflush
		}
	}

	/**
	 * Convert a Unix timestamp into DOS time and date fields.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return array{time:int,date:int}
	 */
	private static function dos_datetime( $timestamp ) {
		$parts = getdate( (int) $timestamp );
		$year  = max( 1980, min( 2107, (int) $parts['year'] ) );
		$time  = ( ( (int) $parts['hours'] & 0x1F ) << 11 )
			| ( ( (int) $parts['minutes'] & 0x3F ) << 5 )
			| ( ( (int) $parts['seconds'] >> 1 ) & 0x1F );
		$date  = ( ( $year - 1980 ) << 9 )
			| ( ( (int) $parts['mon'] & 0x0F ) << 5 )
			| ( (int) $parts['mday'] & 0x1F );
		return array(
			'time' => $time,
			'date' => $date,
		);
	}
}
