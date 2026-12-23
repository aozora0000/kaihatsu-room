<?php
/**
 * Gitignore-style .zipignore matcher for directory ZIP backups.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Evaluates .zipignore rules from a root directory and nested subdirectories.
 */
class ZipIgnore {

	/**
	 * Root directory path, normalized without a trailing slash.
	 *
	 * @var string
	 */
	private $root = '';

	/**
	 * Cached rules keyed by relative directory path.
	 *
	 * @var array<string,array<int,array<string,mixed>>>
	 */
	private $cache = array();

	/**
	 * Cached ignore decisions keyed by relative path and type.
	 *
	 * @var array<string,bool>
	 */
	private $decision_cache = array();

	/**
	 * Cached zip -x patterns keyed by root directory.
	 *
	 * @var array<string,string[]>
	 */
	private static $exclude_cache = array();

	/**
	 * Clear the shared zip -x pattern cache.
	 */
	public static function clear_cache() {
		self::$exclude_cache = array();
	}

	/**
	 * Constructor.
	 *
	 * @param string $root_dir Root directory of the ZIP target.
	 */
	public function __construct( $root_dir ) {
		$this->root = rtrim( str_replace( '\\', '/', (string) $root_dir ), '/' );
	}

	/**
	 * Whether a relative path should be ignored.
	 *
	 * Rules are loaded from .zipignore files in ancestor directories from the
	 * root down to the target's parent directory. Later matching rules win.
	 *
	 * @param string $relative_path Path relative to the ZIP target root.
	 * @param bool   $is_dir        Whether the path is a directory.
	 * @return bool
	 */
	public function is_ignored( $relative_path, $is_dir = false ) {
		$relative = trim( str_replace( '\\', '/', (string) $relative_path ), '/' );
		if ( '' === $relative ) {
			return false;
		}
		$relative = (string) preg_replace( '#/+#', '/', $relative );
		$key      = ( $is_dir ? 'd:' : 'f:' ) . $relative;
		if ( isset( $this->decision_cache[ $key ] ) ) {
			return $this->decision_cache[ $key ];
		}

		$parts      = explode( '/', $relative );
		$parent     = array_slice( $parts, 0, -1 );
		$dirs       = array( '' );
		$current    = '';
		foreach ( $parent as $part ) {
			$current = '' === $current ? $part : $current . '/' . $part;
			$dirs[]  = $current;
		}

		$ignored = false;
		foreach ( $dirs as $dir ) {
			$base = $dir;
			foreach ( $this->get_rules( $base ) as $rule ) {
				$local = $relative;
				if ( '' !== $base ) {
					$prefix = $base . '/';
					if ( 0 !== strpos( $relative, $prefix ) ) {
						continue;
					}
					$local = substr( $relative, strlen( $prefix ) );
				}
				$regex = $rule['regex'];
				if ( $rule['dir_only'] && ! $is_dir ) {
					$regex = $rule['dir_regex'];
				}
				if ( preg_match( $regex, $local ) ) {
					$ignored = ! $rule['negate'];
				}
			}
		}
		$this->decision_cache[ $key ] = $ignored;
		return $ignored;
	}

	/**
	 * Load and parse .zipignore rules for a relative directory.
	 *
	 * @param string $base Relative directory path ('' for root).
	 * @return array<int,array<string,mixed>>
	 */
	private function get_rules( $base ) {
		if ( isset( $this->cache[ $base ] ) ) {
			return $this->cache[ $base ];
		}

		$path = $this->root . ( '' !== $base ? '/' . $base : '' ) . '/.zipignore';
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			$this->cache[ $base ] = array();
			return array();
		}

		$content = @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged
		if ( false === $content ) {
			$this->cache[ $base ] = array();
			return array();
		}

		$content = str_replace( array( "\r\n", "\r" ), "\n", $content );
		$rules   = array();
		foreach ( explode( "\n", $content ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || '#' === $line[0] ) {
				continue;
			}
			$negate = false;
			if ( '!' === $line[0] ) {
				$negate = true;
				$line   = substr( $line, 1 );
			}
			if ( '' === $line ) {
				continue;
			}
			$dir_only = false;
			if ( '/' === substr( $line, -1 ) ) {
				$dir_only = true;
				$line     = rtrim( $line, '/' );
			}
			if ( '' === $line ) {
				continue;
			}
			$anchored = false;
			if ( '/' === $line[0] ) {
				$anchored = true;
				$line     = ltrim( $line, '/' );
			} elseif ( false !== strpos( $line, '/' ) ) {
				$anchored = true;
			}
			if ( '' === $line ) {
				continue;
			}

			$body = $this->glob_to_regex( $line );
			if ( $anchored ) {
				$regex     = '#^' . $body . '(?:$|/.*$)#';
				$dir_regex = '#^' . $body . '/.*$#';
			} else {
				$regex     = '#^(?:.*/)?' . $body . '(?:$|/.*$)#';
				$dir_regex = '#^(?:.*/)?' . $body . '/.*$#';
			}

			$rules[] = array(
				'negate'    => $negate,
				'dir_only'  => $dir_only,
				'anchored'  => $anchored,
				'pattern'   => $line,
				'regex'     => $regex,
				'dir_regex' => $dir_regex,
			);
		}

		$this->cache[ $base ] = $rules;
		return $rules;
	}

	/**
	 * Build `zip -x` exclusion patterns for all .zipignore files under the root.
	 *
	 * Negated (`!`) rules cannot be expressed with `zip -x` and are skipped.
	 *
	 * @return string[] Patterns relative to the ZIP target root.
	 */
	public function get_exclude_patterns() {
		if ( isset( self::$exclude_cache[ $this->root ] ) ) {
			return self::$exclude_cache[ $this->root ];
		}
		$patterns = array();
		$this->collect_exclude_patterns( '', $patterns );
		$patterns                        = array_values( array_unique( $patterns ) );
		self::$exclude_cache[ $this->root ] = $patterns;
		return $patterns;
	}

	/**
	 * Recursively collect zip -x patterns from .zipignore files.
	 *
	 * @param string   $base     Relative directory path ('' for root).
	 * @param string[] $patterns Collected patterns.
	 */
	private function collect_exclude_patterns( $base, &$patterns ) {
		$prefix = '' !== $base ? $base . '/' : '';
		foreach ( $this->get_rules( $base ) as $rule ) {
			if ( ! empty( $rule['negate'] ) || empty( $rule['pattern'] ) ) {
				continue;
			}
			$pattern = (string) $rule['pattern'];
			$has_glob = false !== strpos( $pattern, '*' ) || false !== strpos( $pattern, '?' );
			if ( ! empty( $rule['dir_only'] ) ) {
				$patterns[] = $prefix . $pattern . '/*';
				continue;
			}
			$patterns[] = $prefix . $pattern;
			if ( ! $has_glob ) {
				$patterns[] = $prefix . $pattern . '/*';
				if ( empty( $rule['anchored'] ) ) {
					$patterns[] = $prefix . '*/' . $pattern;
					$patterns[] = $prefix . '*/' . $pattern . '/*';
				}
			}
		}

		$dir = $this->root . ( '' !== $base ? '/' . $base : '' );
		$entries = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( ! is_array( $entries ) ) {
			return;
		}
		$data_dir = '';
		if ( defined( 'WP_CONTENT_DIR' ) && class_exists( Storage::class ) ) {
			$data_dir = rtrim( str_replace( '\\', '/', Storage::get_dir() ), '/' );
		}
		foreach ( $entries as $entry ) {
			if ( '.' === $entry || '..' === $entry ) {
				continue;
			}
			$path = $dir . '/' . $entry;
			if ( is_link( $path ) || ! is_dir( $path ) ) {
				continue;
			}
			$normalized = rtrim( str_replace( '\\', '/', $path ), '/' );
			if ( '' !== $data_dir && $normalized === $data_dir ) {
				continue;
			}
			$child_base = '' !== $base ? $base . '/' . $entry : $entry;
			$this->collect_exclude_patterns( $child_base, $patterns );
		}
	}

	/**
	 * Convert a glob pattern to a regular expression body.
	 *
	 * Supports `*` (not crossing `/`), `?`, and `**` (crossing directories).
	 *
	 * @param string $glob Glob pattern.
	 * @return string Regular expression body (without delimiters).
	 */
	private function glob_to_regex( $glob ) {
		$glob   = (string) $glob;
		$length = strlen( $glob );
		$regex  = '';
		for ( $i = 0; $i < $length; $i++ ) {
			$char = $glob[ $i ];
			if ( '*' === $char ) {
				if ( $i + 1 < $length && '*' === $glob[ $i + 1 ] ) {
					$i++;
					if ( $i + 1 < $length && '/' === $glob[ $i + 1 ] ) {
						$i++;
						$regex .= '(?:.*/)?';
					} else {
						$regex .= '.*';
					}
				} else {
					$regex .= '[^/]*';
				}
				continue;
			}
			if ( '?' === $char ) {
				$regex .= '[^/]';
				continue;
			}
			$regex .= preg_quote( $char, '#' );
		}
		return $regex;
	}
}
