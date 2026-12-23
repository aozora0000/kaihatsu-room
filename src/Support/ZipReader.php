<?php
/**
 * Minimal pure-PHP ZIP archive reader.
 *
 * Reads the central directory and entries without the ZipArchive extension or
 * Phar. Supports stored (method 0) and deflated (method 8) entries, including
 * entries written with data descriptors by ZipStream.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Support;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Minimal pure-PHP ZIP archive reader.
 */
class ZipReader {

	/**
	 * Archive file handle.
	 *
	 * @var resource|null
	 */
	private $handle;

	/**
	 * Archive size in bytes.
	 *
	 * @var int
	 */
	private $size = 0;

	/**
	 * Central directory entries.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private $entries = array();

	/**
	 * Open and parse an archive.
	 *
	 * @param string $path Archive path.
	 * @throws RuntimeException When the archive cannot be opened or parsed.
	 */
	public function __construct( $path ) {
		$path = (string) $path;
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			throw new RuntimeException( 'ZIP ファイルを開けませんでした。' );
		}

		$this->handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! is_resource( $this->handle ) ) {
			throw new RuntimeException( 'ZIP ファイルを開けませんでした。' );
		}

		$size = filesize( $path );
		if ( false === $size ) {
			$this->close();
			throw new RuntimeException( 'ZIP ファイルを開けませんでした。' );
		}
		$this->size = (int) $size;

		try {
			$this->parse_central_directory();
		} catch ( RuntimeException $e ) {
			$this->close();
			throw $e;
		}
	}

	/**
	 * Close the archive handle.
	 */
	public function __destruct() {
		$this->close();
	}

	/**
	 * Close the archive handle.
	 */
	public function close() {
		if ( is_resource( $this->handle ) ) {
			fclose( $this->handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		$this->handle = null;
	}

	/**
	 * Get central directory entries.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function get_entries() {
		return $this->entries;
	}

	/**
	 * Read the uncompressed contents of a single entry into memory.
	 *
	 * Intended for tests and small entries. Use copy_entry() to stream files.
	 *
	 * @param array<string,mixed> $entry Entry metadata from get_entries().
	 * @return string
	 * @throws RuntimeException When extraction fails.
	 */
	public function get_entry_contents( $entry ) {
		$output = fopen( 'php://temp', 'w+b' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( ! is_resource( $output ) ) {
			throw new RuntimeException( 'ZIP エントリを読み込めませんでした。' );
		}
		try {
			$this->copy_entry( $entry, $output );
			rewind( $output );
			$contents = stream_get_contents( $output );
			if ( false === $contents ) {
				throw new RuntimeException( 'ZIP エントリを読み込めませんでした。' );
			}
			return $contents;
		} finally {
			fclose( $output ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
	}

	/**
	 * Stream the uncompressed contents of a single entry to an output stream.
	 *
	 * @param array<string,mixed> $entry  Entry metadata from get_entries().
	 * @param resource            $output Output stream.
	 * @throws RuntimeException When reading or decompression fails.
	 */
	public function copy_entry( $entry, $output ) {
		if ( ! is_array( $entry ) || empty( $entry['name'] ) ) {
			throw new RuntimeException( 'ZIP エントリの情報が不正です。' );
		}
		if ( null !== $output && ! is_resource( $output ) ) {
			throw new RuntimeException( '出力ストリームが不正です。' );
		}
		if ( ! empty( $entry['is_dir'] ) ) {
			return;
		}
		if ( ! empty( $entry['is_symlink'] ) ) {
			throw new RuntimeException( 'シンボリックリンクの ZIP エントリは展開できません。' );
		}
		if ( ! empty( $entry['flags'] ) && ( (int) $entry['flags'] & 0x0001 ) ) {
			throw new RuntimeException( '暗号化された ZIP エントリは展開できません。' );
		}

		$method = (int) $entry['method'];
		if ( 0 !== $method && 8 !== $method ) {
			throw new RuntimeException( '未対応の ZIP 圧縮方式です。' );
		}

		$local = $this->read_at( (int) $entry['offset'], 30 );
		$head  = unpack( 'Vsig/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnlen/velen', $local );
		if ( ! is_array( $head ) || 0x04034b50 !== $head['sig'] ) {
			throw new RuntimeException( 'ZIP のローカルヘッダーが不正です。' );
		}

		$data_offset = (int) $entry['offset'] + 30 + (int) $head['nlen'] + (int) $head['elen'];
		$compressed  = (int) $entry['compressed_size'];
		if ( $data_offset < 0 || $compressed < 0 || $data_offset + $compressed > $this->size ) {
			throw new RuntimeException( 'ZIP のデータが破損しています。' );
		}
		if ( 0 !== fseek( $this->handle, $data_offset ) ) {
			throw new RuntimeException( 'ZIP のデータを読み込めませんでした。' );
		}

		$inflate = null;
		if ( 8 === $method ) {
			if ( function_exists( 'inflate_init' ) && defined( 'ZLIB_ENCODING_RAW' ) ) {
				$inflate = inflate_init( ZLIB_ENCODING_RAW );
				if ( false === $inflate ) {
					throw new RuntimeException( 'ZIP の展開ストリームを初期化できませんでした。' );
				}
			} elseif ( ! function_exists( 'gzinflate' ) ) {
				throw new RuntimeException( 'ZIP の展開には zlib 拡張が必要です。' );
			}
		}

		$crc_ctx   = hash_init( 'crc32b' );
		$remaining = $compressed;
		$written   = 0;
		$buffered  = '';

		while ( $remaining > 0 ) {
			$chunk = fread( $this->handle, min( 65536, $remaining ) );
			if ( false === $chunk || '' === $chunk ) {
				throw new RuntimeException( 'ZIP のデータを読み込めませんでした。' );
			}
			$remaining -= strlen( $chunk );

			if ( 0 === $method ) {
				$data = $chunk;
			} elseif ( null !== $inflate ) {
				$mode = 0 === $remaining ? ZLIB_FINISH : ZLIB_SYNC_FLUSH;
				$data = inflate_add( $inflate, $chunk, $mode );
				if ( false === $data ) {
					throw new RuntimeException( 'ZIP の展開に失敗しました。' );
				}
			} else {
				$buffered .= $chunk;
				$data      = null;
			}

			if ( null !== $data && '' !== $data ) {
				$this->write_output( $crc_ctx, $output, $data, $written );
			}
		}

		if ( 8 === $method && null === $inflate ) {
			$data = gzinflate( $buffered );
			if ( false === $data ) {
				throw new RuntimeException( 'ZIP の展開に失敗しました。' );
			}
			$this->write_output( $crc_ctx, $output, $data, $written );
		}

		$expected_crc = sprintf( '%08x', (int) $entry['crc'] );
		$actual_crc   = hash_final( $crc_ctx );
		if ( $actual_crc !== $expected_crc ) {
			throw new RuntimeException( 'ZIP エントリの CRC が一致しません。' );
		}
		if ( $written !== (int) $entry['uncompressed_size'] ) {
			throw new RuntimeException( 'ZIP エントリのサイズが一致しません。' );
		}
	}

	/**
	 * Update CRC/size and write uncompressed bytes to the output stream.
	 *
	 * @param HashContext $crc_ctx CRC context (passed by reference via object semantics).
	 * @param resource    $output  Output stream.
	 * @param string      $data    Uncompressed bytes.
	 * @param int         $written Written byte counter (updated by reference).
	 * @throws RuntimeException When writing fails.
	 */
	private function write_output( $crc_ctx, $output, $data, &$written ) {
		if ( '' === $data ) {
			return;
		}
		hash_update( $crc_ctx, $data );
		$length = strlen( $data );
		if ( null === $output ) {
			$written += $length;
			return;
		}
		$offset = 0;
		while ( $offset < $length ) {
			$result = fwrite( $output, substr( $data, $offset ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			if ( false === $result || 0 === $result ) {
				throw new RuntimeException( 'ZIP の展開結果を書き込めませんでした。' );
			}
			$offset += $result;
		}
		$written += $length;
	}

	/**
	 * Parse the end-of-central-directory record and the central directory.
	 *
	 * @throws RuntimeException When the archive is invalid or unsupported.
	 */
	private function parse_central_directory() {
		$tail_length = min( $this->size, 65557 );
		$tail        = $this->read_at( $this->size - $tail_length, $tail_length );
		$position    = strrpos( $tail, "PK\x05\x06" );
		if ( false === $position || ( $position + 22 ) > $tail_length ) {
			throw new RuntimeException( 'ZIP の終端レコードが見つかりません。' );
		}

		$eocd = unpack( 'Vsig/vdisk/vcd_disk/vdisk_entries/ventries/Vcd_size/Vcd_offset/vcomment_len', substr( $tail, $position, 22 ) );
		if ( ! is_array( $eocd ) || 0x06054b50 !== $eocd['sig'] ) {
			throw new RuntimeException( 'ZIP の終端レコードが不正です。' );
		}
		if ( 0 !== (int) $eocd['disk'] || 0 !== (int) $eocd['cd_disk'] || (int) $eocd['disk_entries'] !== (int) $eocd['entries'] ) {
			throw new RuntimeException( '分割 ZIP アーカイブには対応していません。' );
		}
		if ( 0xFFFF === (int) $eocd['entries'] || 0xFFFFFFFF === (int) $eocd['cd_size'] || 0xFFFFFFFF === (int) $eocd['cd_offset'] ) {
			throw new RuntimeException( 'ZIP64 アーカイブには対応していません。' );
		}

		$cd_size   = (int) $eocd['cd_size'];
		$cd_offset = (int) $eocd['cd_offset'];
		if ( $cd_offset < 0 || $cd_size < 0 || $cd_offset + $cd_size > $this->size ) {
			throw new RuntimeException( 'ZIP の中央ディレクトリが破損しています。' );
		}
		$cd    = $this->read_at( $cd_offset, $cd_size );
		$count = (int) $eocd['entries'];
		$pos   = 0;

		for ( $i = 0; $i < $count; $i++ ) {
			if ( $pos + 46 > strlen( $cd ) ) {
				throw new RuntimeException( 'ZIP の中央ディレクトリが破損しています。' );
			}
			$fixed = unpack( 'Vsig/vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcomp/Vuncomp/vnlen/velen/vclen/vdisk/viattr/Vexternal/Voffset', substr( $cd, $pos, 46 ) );
			if ( ! is_array( $fixed ) || 0x02014b50 !== $fixed['sig'] ) {
				throw new RuntimeException( 'ZIP の中央ディレクトリが破損しています。' );
			}
			$name_length  = (int) $fixed['nlen'];
			$extra_length = (int) $fixed['elen'];
			$comment_len  = (int) $fixed['clen'];
			$entry_length = 46 + $name_length + $extra_length + $comment_len;
			if ( $pos + $entry_length > strlen( $cd ) ) {
				throw new RuntimeException( 'ZIP の中央ディレクトリが破損しています。' );
			}
			$name = substr( $cd, $pos + 46, $name_length );
			$pos += $entry_length;

			if ( '' === $name || (int) $fixed['method'] > 8 ) {
				throw new RuntimeException( '未対応の ZIP エントリです。' );
			}

			$external        = (int) $fixed['external'];
			$unix_mode       = ( $external >> 16 ) & 0170000;
			$is_dir          = '/' === substr( $name, -1 ) || 0040000 === $unix_mode;
			$this->entries[] = array(
				'name'              => $name,
				'flags'             => (int) $fixed['flags'],
				'method'            => (int) $fixed['method'],
				'crc'               => (int) $fixed['crc'],
				'compressed_size'   => (int) $fixed['comp'],
				'uncompressed_size' => (int) $fixed['uncomp'],
				'offset'            => (int) $fixed['offset'],
				'is_dir'            => $is_dir,
				'is_symlink'        => 0120000 === $unix_mode,
			);
		}
	}

	/**
	 * Read an exact number of bytes at an offset.
	 *
	 * @param int $offset Offset from the start of the archive.
	 * @param int $length Number of bytes.
	 * @return string
	 * @throws RuntimeException When the range is invalid or unreadable.
	 */
	private function read_at( $offset, $length ) {
		if ( $offset < 0 || $length < 0 || ( $offset + $length ) > $this->size ) {
			throw new RuntimeException( 'ZIP の範囲が不正です。' );
		}
		if ( 0 === $length ) {
			return '';
		}
		if ( ! is_resource( $this->handle ) || 0 !== fseek( $this->handle, $offset ) ) {
			throw new RuntimeException( 'ZIP ファイルを読み込めませんでした。' );
		}
		$data     = '';
		$data_len = 0;
		while ( $data_len < $length ) {
			$chunk = fread( $this->handle, $length - $data_len );
			if ( false === $chunk || '' === $chunk ) {
				throw new RuntimeException( 'ZIP ファイルを読み込めませんでした。' );
			}
			$data    .= $chunk;
			$data_len = strlen( $data );
		}
		return $data;
	}
}
