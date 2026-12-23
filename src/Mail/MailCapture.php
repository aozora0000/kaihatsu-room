<?php
/**
 * Intercepts wp_mail() before sending and stores the mail as an .eml file.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Mail;

use KaihatsuRoom\Support\Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Captures wp_mail() messages as .eml files and parses them for the admin UI.
 */
class MailCapture {

	const OPTION_CAPTURE_ENABLED = 'kaihatsu_room_mail_capture_enabled';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_filter( 'pre_wp_mail', array( __CLASS__, 'capture' ), 10, 2 );
	}

	/**
	 * Whether mail capture is enabled. Defaults to disabled.
	 *
	 * @return bool
	 */
	public static function is_enabled() {
		return (bool) get_option( self::OPTION_CAPTURE_ENABLED, false );
	}

	/**
	 * Enable or disable mail capture.
	 *
	 * @param bool $enabled Enabled flag.
	 * @return bool
	 */
	public static function set_enabled( $enabled ) {
		return update_option( self::OPTION_CAPTURE_ENABLED, $enabled ? 1 : 0, false );
	}

	/**
	 * Directory for captured mail files.
	 *
	 * @return string
	 */
	public static function get_mail_dir() {
		$dir = Storage::get_email_dir();
		self::ensure_mail_dir( $dir );
		return $dir;
	}

	/**
	 * Create the mail directory with a protective index file.
	 *
	 * @param string $dir Optional directory path.
	 * @return string Directory path.
	 */
	public static function ensure_mail_dir( $dir = '' ) {
		$dir   = '' === $dir ? Storage::get_email_dir() : $dir;
		$index = $dir . '/index.php';
		if ( ! file_exists( $index ) ) {
			@file_put_contents( $index, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return $dir;
	}

	/**
	 * Sanitize a mail file identifier.
	 *
	 * @param string $id Raw identifier.
	 * @return string Safe filename or empty string.
	 */
	public static function sanitize_id( $id ) {
		$id = basename( str_replace( '\\', '/', (string) $id ) );
		$id = (string) preg_replace( '/[^A-Za-z0-9._-]/', '', $id );
		if ( '' === $id || '.eml' !== strtolower( substr( $id, -4 ) ) || false !== strpos( $id, '..' ) ) {
			return '';
		}
		return $id;
	}

	/**
	 * Resolve a mail identifier to a path inside the email directory.
	 *
	 * @param string $id Mail identifier.
	 * @return string Path or empty string.
	 */
	public static function get_mail_path( $id ) {
		$id = self::sanitize_id( $id );
		if ( '' === $id ) {
			return '';
		}
		$dir  = self::get_mail_dir();
		$path = $dir . '/' . $id;
		if ( ! is_file( $path ) || is_link( $path ) ) {
			return '';
		}
		$real_dir  = realpath( $dir );
		$real_path = realpath( $path );
		if ( false === $real_dir || false === $real_path || 0 !== strpos( $real_path, $real_dir . DIRECTORY_SEPARATOR ) ) {
			return '';
		}
		return $real_path;
	}

	/**
	 * Capture mail as an .eml file instead of sending it.
	 *
	 * @param null|bool|\WP_Error $value Short-circuit return value.
	 * @param array               $atts   wp_mail() arguments.
	 * @return null|bool|\WP_Error
	 */
	public static function capture( $value, $atts ) {
		if ( ! self::is_enabled() ) {
			return $value;
		}
		if ( ! apply_filters( 'kaihatsu_room_capture_mail', true, $atts ) ) {
			return $value;
		}

		$to = isset( $atts['to'] ) ? $atts['to'] : '';
		if ( is_array( $to ) ) {
			$to = array_values( array_map( 'strval', $to ) );
		} else {
			$to = array_values( array_filter( array_map( 'trim', explode( ',', (string) $to ) ), 'strlen' ) );
		}

		$headers = isset( $atts['headers'] ) ? $atts['headers'] : array();
		if ( is_array( $headers ) ) {
			$headers = array_values( array_map( 'strval', $headers ) );
		} else {
			$headers = preg_split( '/\r\n|\r|\n/', (string) $headers );
		}
		$headers = array_values( array_filter( array_map( 'trim', (array) $headers ), 'strlen' ) );

		$attachments = isset( $atts['attachments'] ) ? $atts['attachments'] : array();
		$attachments = is_array( $attachments ) ? array_values( array_map( 'strval', $attachments ) ) : array( (string) $attachments );

		$mail = (object) array(
			'created_at'    => current_time( 'mysql' ),
			'to_recipients' => wp_json_encode( $to, JSON_UNESCAPED_UNICODE ),
			'subject'       => isset( $atts['subject'] ) ? (string) $atts['subject'] : '',
			'message'       => isset( $atts['message'] ) ? (string) $atts['message'] : '',
			'headers'       => wp_json_encode( $headers, JSON_UNESCAPED_UNICODE ),
			'attachments'   => wp_json_encode( $attachments, JSON_UNESCAPED_UNICODE ),
		);

		$eml = self::build_eml( $mail );
		if ( false === self::save_eml( $eml ) ) {
			error_log( '開発室 (kaihatsu-room): failed to store captured mail.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}

		// Always prevent actual delivery.
		return null === $value ? true : $value;
	}

	/**
	 * Write EML content to a new file in the email directory.
	 *
	 * @param string $eml EML content.
	 * @return string|false Filename or false on failure.
	 */
	private static function save_eml( $eml ) {
		$dir = self::get_mail_dir();
		if ( ! is_dir( $dir ) || ! is_writable( $dir ) ) {
			return false;
		}

		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$suffix = strtolower( wp_generate_password( 8, false ) );
			$name   = 'mail-' . wp_date( 'Ymd-His' ) . '-' . $suffix . '.eml';
			$path   = $dir . '/' . $name;
			$handle = @fopen( $path, 'xb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.PHP.NoSilencedErrors.Discouraged
			if ( ! is_resource( $handle ) ) {
				continue;
			}
			$written = fwrite( $handle, $eml ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			if ( false === $written || strlen( $eml ) !== $written ) {
				@unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
				return false;
			}
			return $name;
		}

		return false;
	}

	/**
	 * List .eml files in the email directory sorted newest first.
	 *
	 * @return string[]
	 */
	private static function list_eml_files() {
		$dir     = self::get_mail_dir();
		$entries = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $entries ) ) {
			return array();
		}
		$files = array();
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			if ( '.eml' !== strtolower( substr( $entry, -4 ) ) ) {
				continue;
			}
			$path = $dir . '/' . $entry;
			if ( ! is_file( $path ) || is_link( $path ) ) {
				continue;
			}
			$files[] = array(
				'name'  => $entry,
				'mtime' => (int) @filemtime( $path ), // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			);
		}
		usort(
			$files,
			static function ( $a, $b ) {
				if ( $a['mtime'] === $b['mtime'] ) {
					return strcmp( $b['name'], $a['name'] );
				}
				return $b['mtime'] <=> $a['mtime'];
			}
		);
		return array_column( $files, 'name' );
	}

	/**
	 * Fetch recent mails.
	 *
	 * @param int $limit Maximum files.
	 * @return object[]
	 */
	public static function get_mails( $limit = 100 ) {
		$limit = max( 0, (int) $limit );
		$files = self::list_eml_files();
		if ( $limit > 0 ) {
			$files = array_slice( $files, 0, $limit );
		}
		$dir   = self::get_mail_dir();
		$mails = array();
		foreach ( $files as $name ) {
			$mail = self::parse_eml( $dir . '/' . $name );
			if ( $mail ) {
				$mails[] = $mail;
			}
		}
		return $mails;
	}

	/**
	 * Fetch a lightweight mail list and total count with a single directory scan.
	 *
	 * Summaries parse only headers so list screens avoid loading bodies and attachments.
	 *
	 * @param int $limit Maximum mails.
	 * @return array{mails:object[],count:int}
	 */
	public static function get_mail_list( $limit = 100 ) {
		$limit = max( 0, (int) $limit );
		$files = self::list_eml_files();
		$count = count( $files );
		if ( $limit > 0 ) {
			$files = array_slice( $files, 0, $limit );
		}
		$dir   = self::get_mail_dir();
		$mails = array();
		foreach ( $files as $name ) {
			$mail = self::parse_eml_summary( $dir . '/' . $name );
			if ( $mail ) {
				$mails[] = $mail;
			}
		}
		return array(
			'mails' => $mails,
			'count' => $count,
		);
	}

	/**
	 * Parse only headers of an .eml file for list display.
	 *
	 * @param string $path File path.
	 * @return object|null
	 */
	private static function parse_eml_summary( $path ) {
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		$handle = @fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_resource( $handle ) ) {
			return null;
		}
		$header_lines = array();
		$bytes        = 0;
		try {
			while ( ! feof( $handle ) ) {
				$line = fgets( $handle );
				if ( false === $line ) {
					break;
				}
				$bytes += strlen( $line );
				if ( "\r\n" === $line || "\n" === $line || "\r" === $line ) {
					break;
				}
				$header_lines[] = rtrim( $line, "\r\n" );
				if ( $bytes > 262144 ) {
					break;
				}
			}
		} finally {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		$raw_headers = self::parse_header_lines( implode( "\n", $header_lines ) );
		$headers     = self::map_headers( $raw_headers );
		$to_value    = isset( $headers['to'][0] ) ? $headers['to'][0] : '';
		$subject     = isset( $headers['subject'][0] ) ? self::decode_header_value( $headers['subject'][0] ) : '';
		$mtime       = (int) @filemtime( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$created     = isset( $headers['date'][0] ) ? self::format_parsed_date( $headers['date'][0], $mtime ) : wp_date( 'Y-m-d H:i:s', $mtime );

		return (object) array(
			'id'            => basename( $path ),
			'created_at'    => $created,
			'to_recipients' => wp_json_encode( self::split_addresses( $to_value ), JSON_UNESCAPED_UNICODE ),
			'subject'       => $subject,
		);
	}

	/**
	 * Count stored mails.
	 *
	 * @return int
	 */
	public static function count_mails() {
		return count( self::list_eml_files() );
	}

	/**
	 * Fetch a single mail.
	 *
	 * @param string $id Mail filename.
	 * @return object|null
	 */
	public static function get_mail( $id ) {
		$path = self::get_mail_path( $id );
		if ( '' === $path ) {
			return null;
		}
		return self::parse_eml( $path );
	}

	/**
	 * Delete one mail.
	 *
	 * @param string $id Mail filename.
	 * @return bool
	 */
	public static function delete_mail( $id ) {
		$path = self::get_mail_path( $id );
		if ( '' === $path ) {
			return false;
		}
		return @unlink( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
	}

	/**
	 * Delete all mails.
	 *
	 * @return bool
	 */
	public static function clear_mails() {
		$files = self::list_eml_files();
		$ok    = true;
		foreach ( $files as $name ) {
			$path = self::get_mail_path( $name );
			if ( '' !== $path && ! @unlink( $path ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged,WordPress.WP.AlternativeFunctions.unlink_unlink
				$ok = false;
			}
		}
		return $ok;
	}

	/**
	 * Parse an .eml file into the object shape expected by the admin UI.
	 *
	 * @param string $path File path.
	 * @return object|null
	 */
	private static function parse_eml( $path ) {
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}
		$raw = @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $raw ) {
			return null;
		}
		$raw       = str_replace( array( "\r\n", "\r" ), "\n", $raw );
		$split_pos = strpos( $raw, "\n\n" );
		if ( false === $split_pos ) {
			$header_text = $raw;
			$body        = '';
		} else {
			$header_text = substr( $raw, 0, $split_pos );
			$body        = substr( $raw, $split_pos + 2 );
		}

		$raw_headers  = self::parse_header_lines( $header_text );
		$headers      = self::map_headers( $raw_headers );
		$content_type = 'text/plain; charset=UTF-8';
		$message      = '';
		$attachments  = array();

		$top_type = isset( $headers['content-type'][0] ) ? $headers['content-type'][0] : $content_type;
		$parsed   = self::parse_header_value( $top_type );
		if ( 0 === strpos( $parsed['value'], 'multipart/' ) && ! empty( $parsed['params']['boundary'] ) ) {
			$parts = explode( '--' . $parsed['params']['boundary'], $body );
			foreach ( $parts as $part ) {
				$part = ltrim( $part, "\n" );
				if ( '' === $part || 0 === strpos( $part, '--' ) ) {
					continue;
				}
				$part_split = strpos( $part, "\n\n" );
				$part_head  = false === $part_split ? $part : substr( $part, 0, $part_split );
				$part_body  = false === $part_split ? '' : substr( $part, $part_split + 2 );
				$part_raw   = self::parse_header_lines( $part_head );
				$part_map   = self::map_headers( $part_raw );
				$disp       = isset( $part_map['content-disposition'][0] ) ? self::parse_header_value( $part_map['content-disposition'][0] ) : array(
					'value'  => '',
					'params' => array(),
				);
				$is_attach  = 'attachment' === $disp['value'] || isset( $disp['params']['filename'] ) || isset( $disp['params']['filename*'] );
				if ( $is_attach ) {
					$name = self::attachment_name( $disp['params'] );
					if ( '' !== $name ) {
						$attachments[] = $name;
					}
					continue;
				}
				if ( '' === $message ) {
					$content_type = isset( $part_map['content-type'][0] ) ? $part_map['content-type'][0] : $content_type;
					$encoding     = isset( $part_map['content-transfer-encoding'][0] ) ? $part_map['content-transfer-encoding'][0] : '';
					$message      = self::decode_body( $part_body, $encoding );
				}
			}
		} else {
			$content_type = '' !== $top_type ? $top_type : $content_type;
			$encoding     = isset( $headers['content-transfer-encoding'][0] ) ? $headers['content-transfer-encoding'][0] : '';
			$message      = self::decode_body( $body, $encoding );
		}

		$to_value = isset( $headers['to'][0] ) ? $headers['to'][0] : '';
		$subject  = isset( $headers['subject'][0] ) ? self::decode_header_value( $headers['subject'][0] ) : '';
		$created  = isset( $headers['date'][0] ) ? self::format_parsed_date( $headers['date'][0], (int) @filemtime( $path ) ) : wp_date( 'Y-m-d H:i:s', (int) @filemtime( $path ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		return (object) array(
			'id'            => basename( $path ),
			'created_at'    => $created,
			'to_recipients' => wp_json_encode( self::split_addresses( $to_value ), JSON_UNESCAPED_UNICODE ),
			'subject'       => $subject,
			'message'       => $message,
			'headers'       => wp_json_encode( $raw_headers, JSON_UNESCAPED_UNICODE ),
			'attachments'   => wp_json_encode( $attachments, JSON_UNESCAPED_UNICODE ),
			'content_type'  => $content_type,
		);
	}

	/**
	 * Unfold raw header lines.
	 *
	 * @param string $header_text Header block without body.
	 * @return string[]
	 */
	private static function parse_header_lines( $header_text ) {
		$lines   = explode( "\n", $header_text );
		$headers = array();
		foreach ( $lines as $line ) {
			if ( '' === $line ) {
				continue;
			}
			if ( ( ' ' === $line[0] || "\t" === $line[0] ) && ! empty( $headers ) ) {
				$headers[ count( $headers ) - 1 ] .= ' ' . trim( $line );
				continue;
			}
			if ( false !== strpos( $line, ':' ) ) {
				$headers[] = trim( $line );
			}
		}
		return $headers;
	}

	/**
	 * Map raw header lines to lowercase names.
	 *
	 * @param string[] $raw_headers Header lines.
	 * @return array<string,string[]>
	 */
	private static function map_headers( $raw_headers ) {
		$map = array();
		foreach ( $raw_headers as $line ) {
			$pos = strpos( $line, ':' );
			if ( false === $pos ) {
				continue;
			}
			$name  = strtolower( trim( substr( $line, 0, $pos ) ) );
			$value = trim( substr( $line, $pos + 1 ) );
			if ( '' !== $name ) {
				$map[ $name ][] = $value;
			}
		}
		return $map;
	}

	/**
	 * Parse a header value and its parameters.
	 *
	 * @param string $value Header value.
	 * @return array{value:string,params:array<string,string>}
	 */
	private static function parse_header_value( $value ) {
		$parts  = explode( ';', (string) $value );
		$main   = strtolower( trim( (string) array_shift( $parts ) ) );
		$params = array();
		foreach ( $parts as $part ) {
			$eq = strpos( $part, '=' );
			if ( false === $eq ) {
				continue;
			}
			$key            = strtolower( trim( substr( $part, 0, $eq ) ) );
			$val            = trim( substr( $part, $eq + 1 ) );
			$val            = trim( $val, "\"'" );
			$params[ $key ] = $val;
		}
		return array(
			'value'  => $main,
			'params' => $params,
		);
	}

	/**
	 * Extract an attachment filename from Content-Disposition parameters.
	 *
	 * @param array<string,string> $params Parameters.
	 * @return string
	 */
	private static function attachment_name( $params ) {
		if ( ! empty( $params['filename*'] ) ) {
			$raw = $params['filename*'];
			if ( 0 === stripos( $raw, "UTF-8''" ) ) {
				return rawurldecode( substr( $raw, 7 ) );
			}
			$segments = explode( "''", $raw, 2 );
			return isset( $segments[1] ) ? rawurldecode( $segments[1] ) : $raw;
		}
		return isset( $params['filename'] ) ? $params['filename'] : '';
	}

	/**
	 * Decode a MIME body.
	 *
	 * @param string $body     Raw body.
	 * @param string $encoding Content-Transfer-Encoding value.
	 * @return string
	 */
	private static function decode_body( $body, $encoding ) {
		$encoding = strtolower( trim( (string) $encoding ) );
		if ( 'base64' === $encoding ) {
			$decoded = base64_decode( (string) preg_replace( '/\s+/', '', (string) $body ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			return false === $decoded ? '' : $decoded;
		}
		if ( 'quoted-printable' === $encoding ) {
			return quoted_printable_decode( (string) $body );
		}
		return (string) $body;
	}

	/**
	 * Split an address list header into entries.
	 *
	 * @param string $value To header value.
	 * @return string[]
	 */
	private static function split_addresses( $value ) {
		$value = trim( (string) preg_replace( '/\s+/', ' ', (string) $value ) );
		if ( '' === $value ) {
			return array();
		}
		$parts = str_getcsv( $value, ',', '"', '\\' );
		return array_values( array_filter( array_map( 'trim', array_map( 'strval', (array) $parts ) ), 'strlen' ) );
	}

	/**
	 * Decode RFC 2047 encoded header text.
	 *
	 * @param string $value Header value.
	 * @return string
	 */
	private static function decode_header_value( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		if ( function_exists( 'iconv_mime_decode' ) ) {
			$decoded = @iconv_mime_decode( $value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false !== $decoded ) {
				return $decoded;
			}
		}
		if ( function_exists( 'mb_decode_mimeheader' ) ) {
			return mb_decode_mimeheader( $value );
		}
		return $value;
	}

	/**
	 * Convert a parsed Date header to local datetime.
	 *
	 * @param string $value RFC 2822 date.
	 * @param int    $mtime Fallback timestamp.
	 * @return string
	 */
	private static function format_parsed_date( $value, $mtime ) {
		$value = trim( (string) $value );
		if ( '' !== $value ) {
			try {
				$date = new \DateTimeImmutable( $value );
				return $date->setTimezone( wp_timezone() )->format( 'Y-m-d H:i:s' );
			} catch ( \Exception $e ) {
				unset( $e );
				// Fall back to file mtime.
			}
		}
		return wp_date( 'Y-m-d H:i:s', $mtime > 0 ? $mtime : time() );
	}

	/**
	 * Build an RFC 5322 / MIME formatted .eml string for a captured mail.
	 *
	 * @param object $mail Captured mail row/data.
	 * @return string
	 */
	public static function build_eml( $mail ) {
		$to          = self::decode_list( isset( $mail->to_recipients ) ? $mail->to_recipients : '' );
		$raw_headers = self::decode_list( isset( $mail->headers ) ? $mail->headers : '' );
		$attachments = self::decode_list( isset( $mail->attachments ) ? $mail->attachments : '' );
		$body        = isset( $mail->message ) ? (string) $mail->message : '';
		$subject     = isset( $mail->subject ) ? (string) $mail->subject : '';

		$content_type = 'text/plain; charset=UTF-8';
		$custom       = array();
		$has_from     = false;

		foreach ( $raw_headers as $header ) {
			$header = trim( preg_replace( '/[\r\n]+/', ' ', (string) $header ) );
			if ( '' === $header || false === strpos( $header, ':' ) ) {
				continue;
			}
			list( $name, $value ) = explode( ':', $header, 2 );
			$name                 = trim( $name );
			$value                = trim( $value );
			if ( '' === $name || '' === $value ) {
				continue;
			}

			$lower = strtolower( $name );
			if ( 'content-type' === $lower ) {
				$content_type = $value;
				continue;
			}
			if ( in_array( $lower, array( 'mime-version', 'content-transfer-encoding', 'date', 'to', 'subject' ), true ) ) {
				continue;
			}
			if ( 'from' === $lower ) {
				$has_from = true;
			}
			$custom[] = $name . ': ' . $value;
		}

		$content_type = trim( preg_replace( '/[\r\n]+/', ' ', $content_type ) );
		if ( '' === $content_type ) {
			$content_type = 'text/plain; charset=UTF-8';
		}

		$files = array();
		foreach ( $attachments as $attachment ) {
			if ( '' !== $attachment && is_file( $attachment ) && is_readable( $attachment ) ) {
				$files[] = $attachment;
			}
		}

		$lines   = array();
		$lines[] = 'Date: ' . self::format_eml_date( isset( $mail->created_at ) ? (string) $mail->created_at : '' );
		if ( ! $has_from ) {
			$lines[] = 'From: ' . self::default_eml_from();
		}
		$lines[] = 'To: ' . preg_replace( '/[\r\n]+/', ' ', implode( ', ', $to ) );
		$lines[] = 'Subject: ' . self::encode_eml_subject( $subject );
		foreach ( $custom as $line ) {
			$lines[] = $line;
		}
		$lines[] = 'MIME-Version: 1.0';

		$encoded_body = rtrim( chunk_split( base64_encode( $body ) ) );

		if ( empty( $files ) ) {
			$lines[] = 'Content-Type: ' . $content_type;
			$lines[] = 'Content-Transfer-Encoding: base64';
			$lines[] = '';
			$lines[] = $encoded_body;
			return implode( "\r\n", $lines ) . "\r\n";
		}

		$boundary = '=_KaihatsuRoom_' . md5( uniqid( '', true ) );
		$lines[]  = 'Content-Type: multipart/mixed; boundary="' . $boundary . '"';
		$lines[]  = '';
		$lines[]  = '--' . $boundary;
		$lines[]  = 'Content-Type: ' . $content_type;
		$lines[]  = 'Content-Transfer-Encoding: base64';
		$lines[]  = '';
		$lines[]  = $encoded_body;

		foreach ( $files as $file ) {
			$data = @file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $data ) {
				continue;
			}
			$name  = str_replace( array( "\r", "\n", '"' ), '', basename( $file ) );
			$ascii = (string) preg_replace( '/[^\x20-\x7E]/', '_', $name );

			$lines[] = '--' . $boundary;
			$lines[] = 'Content-Type: application/octet-stream; name="' . $ascii . '"';
			$lines[] = 'Content-Transfer-Encoding: base64';
			$lines[] = 'Content-Disposition: attachment; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode( $name );
			$lines[] = '';
			$lines[] = rtrim( chunk_split( base64_encode( $data ) ) );
		}

		$lines[] = '--' . $boundary . '--';
		return implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * Decode a stored JSON list.
	 *
	 * @param string $json Raw column.
	 * @return string[]
	 */
	private static function decode_list( $json ) {
		$decoded = json_decode( (string) $json, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		return array_values( array_map( 'strval', $decoded ) );
	}

	/**
	 * Format the stored local datetime as an RFC 2822 date.
	 *
	 * @param string $created_at Stored datetime.
	 * @return string
	 */
	private static function format_eml_date( $created_at ) {
		$date = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $created_at, wp_timezone() );
		if ( ! $date ) {
			$date = new \DateTimeImmutable( 'now', wp_timezone() );
		}
		return $date->format( 'D, d M Y H:i:s O' );
	}

	/**
	 * Default From address when the captured headers did not include one.
	 *
	 * @return string
	 */
	private static function default_eml_from() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			$host = 'localhost';
		}
		return 'wordpress@' . $host;
	}

	/**
	 * Encode non-ASCII subjects as a MIME encoded-word.
	 *
	 * @param string $subject Raw subject.
	 * @return string
	 */
	private static function encode_eml_subject( $subject ) {
		$subject = trim( preg_replace( '/[\r\n]+/', ' ', (string) $subject ) );
		if ( '' === $subject ) {
			return '';
		}
		if ( preg_match( '/[^\x20-\x7E]/', $subject ) ) {
			return mb_encode_mimeheader( $subject, 'UTF-8', 'B', "\r\n" );
		}
		return $subject;
	}
}
