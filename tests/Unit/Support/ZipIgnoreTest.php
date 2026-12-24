<?php
/**
 * Tests for .zipignore matching.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Unit\Support;

use KaihatsuRoom\Support\ZipIgnore;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ZipIgnore.
 */
class ZipIgnoreTest extends TestCase {

	/**
	 * Temporary root directory.
	 *
	 * @var string
	 */
	private $root = '';

	/**
	 * Set up a temporary root directory.
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->root = rtrim( sys_get_temp_dir(), '/\\' ) . '/ddk-zipignore-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->root, 0777, true );
	}

	/**
	 * Remove the temporary root directory.
	 */
	protected function tearDown(): void {
		$this->remove_dir( $this->root );
		parent::tearDown();
	}

	/**
	 * Recursively remove a directory.
	 *
	 * @param string $dir Directory path.
	 */
	private function remove_dir( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return;
		}
		$items = scandir( $dir );
		if ( is_array( $items ) ) {
			foreach ( $items as $item ) {
				if ( '.' === $item || '..' === $item ) {
					continue;
				}
				$path = $dir . '/' . $item;
				if ( is_dir( $path ) && ! is_link( $path ) ) {
					$this->remove_dir( $path );
				} else {
					unlink( $path );
				}
			}
		}
		rmdir( $dir );
	}

	/**
	 * Write a .zipignore file under the root.
	 *
	 * @param string $relative Relative directory ('' for root).
	 * @param string $content  File content.
	 */
	private function write_ignore( $relative, $content ) {
		$dir = '' === $relative ? $this->root : $this->root . '/' . $relative;
		if ( ! is_dir( $dir ) ) {
			mkdir( $dir, 0777, true );
		}
		file_put_contents( $dir . '/.zipignore', $content );
	}

	/**
	 * Test root patterns, comments, negation, last-rule-wins, and directory-only rules.
	 */
	public function test_root_patterns_comments_negation_and_dir_only() {
		$this->write_ignore(
			'',
			"# comment\n*.log\ncache/\n!important.log\nkeep.log\n"
		);
		$ignore = new ZipIgnore( $this->root );

		$this->assertTrue( $ignore->is_ignored( 'debug.log' ) );
		$this->assertTrue( $ignore->is_ignored( 'sub/debug.log' ) );
		$this->assertFalse( $ignore->is_ignored( 'important.log' ) );
		$this->assertFalse( $ignore->is_ignored( 'sub/important.log' ) );
		$this->assertTrue( $ignore->is_ignored( 'keep.log' ) );
		$this->assertTrue( $ignore->is_ignored( 'cache', true ) );
		$this->assertFalse( $ignore->is_ignored( 'cache', false ) );
		$this->assertTrue( $ignore->is_ignored( 'cache/file.txt' ) );
		$this->assertTrue( $ignore->is_ignored( 'sub/cache/file.txt' ) );
		$this->assertFalse( $ignore->is_ignored( 'nested/keep.txt' ) );
	}

	/**
	 * Test anchored patterns, glob wildcards, and double-star matching.
	 */
	public function test_anchored_globs_and_double_star() {
		$this->write_ignore(
			'',
			"/root-only.txt\nconfig/*.php\ndocs/**/*.md\n**/secret.txt\nfile?.txt\nnested/inner.txt\n/top-only/\n"
		);
		$ignore = new ZipIgnore( $this->root );

		$this->assertTrue( $ignore->is_ignored( 'root-only.txt' ) );
		$this->assertFalse( $ignore->is_ignored( 'sub/root-only.txt' ) );
		$this->assertTrue( $ignore->is_ignored( 'config/app.php' ) );
		$this->assertFalse( $ignore->is_ignored( 'sub/config/app.php' ) );
		$this->assertTrue( $ignore->is_ignored( 'docs/readme.md' ) );
		$this->assertTrue( $ignore->is_ignored( 'docs/guide/readme.md' ) );
		$this->assertFalse( $ignore->is_ignored( 'sub/docs/readme.md' ) );
		$this->assertTrue( $ignore->is_ignored( 'secret.txt' ) );
		$this->assertTrue( $ignore->is_ignored( 'a/b/secret.txt' ) );
		$this->assertTrue( $ignore->is_ignored( 'file1.txt' ) );
		$this->assertFalse( $ignore->is_ignored( 'file10.txt' ) );
		$this->assertTrue( $ignore->is_ignored( 'nested/inner.txt' ) );
		$this->assertFalse( $ignore->is_ignored( 'sub/nested/inner.txt' ) );
		$this->assertTrue( $ignore->is_ignored( 'top-only', true ) );
		$this->assertTrue( $ignore->is_ignored( 'top-only/file.txt' ) );
		$this->assertFalse( $ignore->is_ignored( 'sub/top-only/file.txt' ) );
	}

	/**
	 * Test nested .zipignore files and override order.
	 */
	public function test_nested_ignore_files_and_override_order() {
		$this->write_ignore( '', "*.tmp\n" );
		$this->write_ignore( 'sub', "!keep.tmp\n*.secret\n" );
		$this->write_ignore( 'sub/deep', "keep.secret\n" );
		$ignore = new ZipIgnore( $this->root );

		$this->assertTrue( $ignore->is_ignored( 'a.tmp' ) );
		$this->assertTrue( $ignore->is_ignored( 'sub/a.tmp' ) );
		$this->assertFalse( $ignore->is_ignored( 'sub/keep.tmp' ) );
		$this->assertTrue( $ignore->is_ignored( 'sub/a.secret' ) );
		$this->assertFalse( $ignore->is_ignored( 'a.secret' ) );
		$this->assertTrue( $ignore->is_ignored( 'sub/deep/a.secret' ) );
		$this->assertTrue( $ignore->is_ignored( 'sub/deep/keep.secret' ) );
	}

	/**
	 * Test missing .zipignore and empty relative paths are not ignored.
	 */
	public function test_missing_ignore_file_and_empty_paths() {
		$ignore = new ZipIgnore( $this->root );
		$this->assertFalse( $ignore->is_ignored( 'anything.txt' ) );
		$this->assertFalse( $ignore->is_ignored( '' ) );
	}

	/**
	 * Test conversion of .zipignore rules to zip -x patterns.
	 */
	public function test_get_exclude_patterns_from_root_and_nested_files() {
		$this->write_ignore(
			'',
			"# comment\n*.log\ncache/\n!important.log\nsecret.txt\n/root-only.txt\nbuild/*.js\n"
		);
		$this->write_ignore( 'nested', "*.tmp\n" );

		$ignore = new ZipIgnore( $this->root );
		$this->assertSame(
			array(
				'*.log',
				'cache/*',
				'secret.txt',
				'secret.txt/*',
				'*/secret.txt',
				'*/secret.txt/*',
				'root-only.txt',
				'root-only.txt/*',
				'build/*.js',
				'nested/*.tmp',
			),
			$ignore->get_exclude_patterns()
		);
	}

	/**
	 * Test exclude patterns are statically cached until clear_cache().
	 */
	public function test_get_exclude_patterns_are_cached_until_clear_cache() {
		$this->write_ignore( '', "*.log\n" );
		$ignore = new ZipIgnore( $this->root );
		$this->assertSame( array( '*.log' ), $ignore->get_exclude_patterns() );

		$this->write_ignore( '', "*.tmp\n" );
		$this->assertSame( array( '*.log' ), $ignore->get_exclude_patterns() );

		ZipIgnore::clear_cache();
		$fresh = new ZipIgnore( $this->root );
		$this->assertSame( array( '*.tmp' ), $fresh->get_exclude_patterns() );
	}
}
