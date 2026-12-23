<?php
/**
 * Tests for PHP runtime settings in .htaccess and .user.ini.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests;

use KaihatsuRoom\Config\PhpIni;
use WP_Error;
use WP_UnitTestCase;

/**
 * Functional tests for PhpIni.
 */
class PhpIniTest extends WP_UnitTestCase {

	/**
	 * Path to root .htaccess.
	 *
	 * @var string
	 */
	private $htaccess_path = '';

	/**
	 * Path to root .user.ini.
	 *
	 * @var string
	 */
	private $user_ini_path = '';

	/**
	 * Original files backup.
	 *
	 * @var array<string,array<string,bool|string>>
	 */
	private $originals = array();

	/**
	 * Set up test fixtures.
	 */
	public function set_up() {
		parent::set_up();
		$this->htaccess_path = PhpIni::get_path( 'htaccess' );
		$this->user_ini_path = PhpIni::get_path( 'user_ini' );
		foreach ( array( $this->htaccess_path, $this->user_ini_path ) as $path ) {
			$exists                   = file_exists( $path );
			$this->originals[ $path ] = array(
				'exists'  => $exists,
				'content' => $exists ? (string) file_get_contents( $path ) : '',
			);
		}
	}

	/**
	 * Restore original files and remove filters.
	 */
	public function tear_down() {
		remove_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		remove_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_false' );
		foreach ( $this->originals as $path => $original ) {
			if ( $original['exists'] ) {
				file_put_contents( $path, $original['content'] );
			} elseif ( file_exists( $path ) ) {
				unlink( $path );
			}
		}
		parent::tear_down();
	}

	/**
	 * Valid values used across tests.
	 *
	 * @return array<string,string>
	 */
	private function valid_values() {
		return array(
			'memory_limit'           => '256M',
			'post_max_size'          => '64M',
			'upload_max_filesize'    => '64M',
			'max_execution_time'     => '300',
			'max_input_time'         => '300',
			'error_reporting'        => (string) E_ALL,
			'display_errors'         => 'Off',
			'display_startup_errors' => 'Off',
			'log_errors'             => 'On',
		);
	}

	/**
	 * Test SAPI detection selects .htaccess or .user.ini.
	 */
	public function test_target_branches_by_sapi_filter() {
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		$this->assertTrue( PhpIni::supports_htaccess() );
		$this->assertSame( 'htaccess', PhpIni::target() );
		$this->assertSame( $this->htaccess_path, PhpIni::get_path() );
		$this->assertSame( 'php_value memory_limit 256M', PhpIni::directive_line( 'memory_limit', '256M' ) );

		remove_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_false' );
		$this->assertFalse( PhpIni::supports_htaccess() );
		$this->assertSame( 'user_ini', PhpIni::target() );
		$this->assertSame( $this->user_ini_path, PhpIni::get_path() );
		$this->assertSame( 'memory_limit = 256M', PhpIni::directive_line( 'memory_limit', '256M' ) );
	}

	/**
	 * Test writing .htaccess php_value block preserving existing directives.
	 */
	public function test_update_writes_htaccess_block_and_preserves_existing_content() {
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		$existing = "# BEGIN WordPress\n<IfModule mod_rewrite.c>\nRewriteEngine On\n</IfModule>\n# END WordPress\n";
		file_put_contents( $this->htaccess_path, $existing );

		$this->assertTrue( PhpIni::update( $this->valid_values() ) );

		$content = file_get_contents( $this->htaccess_path );
		$this->assertStringContainsString( $existing, $content );
		$this->assertStringContainsString( '# ' . PhpIni::MARKER_BEGIN, $content );
		$this->assertStringContainsString( 'php_value memory_limit 256M', $content );
		$this->assertStringContainsString( 'php_value post_max_size 64M', $content );
		$this->assertStringContainsString( 'php_value upload_max_filesize 64M', $content );
		$this->assertStringContainsString( 'php_value max_execution_time 300', $content );
		$this->assertStringContainsString( 'php_value max_input_time 300', $content );
		$this->assertStringContainsString( 'php_value error_reporting ' . (string) E_ALL, $content );
		$this->assertStringContainsString( 'php_value display_errors Off', $content );
		$this->assertStringContainsString( 'php_value display_startup_errors Off', $content );
		$this->assertStringContainsString( 'php_value log_errors On', $content );

		$state = PhpIni::get_state();
		$this->assertSame( 'htaccess', $state['target'] );
		$this->assertSame( '256M', $state['values']['memory_limit'] );
		$this->assertSame( '64M', $state['values']['post_max_size'] );
		$this->assertSame( '300', $state['values']['max_execution_time'] );
		$this->assertSame( '300', $state['values']['max_input_time'] );
		$this->assertSame( (string) E_ALL, $state['values']['error_reporting'] );
		$this->assertSame( 'Off', $state['values']['display_errors'] );
		$this->assertSame( 'Off', $state['values']['display_startup_errors'] );
		$this->assertSame( 'On', $state['values']['log_errors'] );

		$updated                        = $this->valid_values();
		$updated['memory_limit']        = '128m';
		$updated['post_max_size']       = '32m';
		$updated['upload_max_filesize'] = '16m';
		$updated['max_execution_time']  = '0';
		$updated['max_input_time']      = '-1';
		$this->assertTrue( PhpIni::update( $updated ) );

		$content = file_get_contents( $this->htaccess_path );
		$this->assertSame( 1, substr_count( $content, '# ' . PhpIni::MARKER_BEGIN ) );
		$this->assertStringContainsString( 'php_value memory_limit 128M', $content );
		$this->assertStringContainsString( 'php_value post_max_size 32M', $content );
		$this->assertStringContainsString( 'php_value upload_max_filesize 16M', $content );
		$this->assertStringContainsString( 'php_value max_execution_time 0', $content );
		$this->assertStringContainsString( 'php_value max_input_time -1', $content );
		$this->assertStringContainsString( $existing, $content );
	}

	/**
	 * Test non-mod_php writes .user.ini and cleans stale managed blocks.
	 */
	public function test_update_writes_user_ini_and_removes_stale_blocks_on_switch() {
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_false' );
		$stale = "# keep htaccess\n# " . PhpIni::MARKER_BEGIN . "\nphp_value post_max_size 512M\n# " . PhpIni::MARKER_END . "\n";
		file_put_contents( $this->htaccess_path, $stale );
		file_put_contents( $this->user_ini_path, "; existing user ini\n" );

		$this->assertTrue( PhpIni::update( $this->valid_values() ) );

		$user_ini = file_get_contents( $this->user_ini_path );
		$this->assertStringContainsString( '; existing user ini', $user_ini );
		$this->assertStringContainsString( '; ' . PhpIni::MARKER_BEGIN, $user_ini );
		$this->assertStringContainsString( 'memory_limit = 256M', $user_ini );
		$this->assertStringContainsString( 'post_max_size = 64M', $user_ini );
		$this->assertStringContainsString( 'upload_max_filesize = 64M', $user_ini );
		$this->assertStringContainsString( 'max_execution_time = 300', $user_ini );
		$this->assertStringContainsString( 'max_input_time = 300', $user_ini );

		$htaccess = file_get_contents( $this->htaccess_path );
		$this->assertStringContainsString( '# keep htaccess', $htaccess );
		$this->assertStringNotContainsString( PhpIni::MARKER_BEGIN, $htaccess );
		$this->assertStringNotContainsString( 'php_value post_max_size 512M', $htaccess );

		$state = PhpIni::get_state();
		$this->assertSame( 'user_ini', $state['target'] );
		$this->assertSame( 'user_ini', $state['target'] );
		$this->assertSame( '256M', $state['values']['memory_limit'] );

		remove_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_false' );
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		$this->assertTrue( PhpIni::update( $this->valid_values() ) );

		$user_ini = file_get_contents( $this->user_ini_path );
		$this->assertStringContainsString( '; existing user ini', $user_ini );
		$this->assertStringNotContainsString( PhpIni::MARKER_BEGIN, $user_ini );
		$htaccess = file_get_contents( $this->htaccess_path );
		$this->assertStringContainsString( 'php_value memory_limit 256M', $htaccess );
		$this->assertStringContainsString( '# keep htaccess', $htaccess );
	}

	/**
	 * Test invalid values are rejected without modifying files.
	 */
	public function test_update_rejects_invalid_values() {
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		$existing = "# existing\n";
		file_put_contents( $this->htaccess_path, $existing );

		$cases = array(
			array( 'memory_limit', 'abc', 'php_ini_invalid_size' ),
			array( 'upload_max_filesize', '128M', 'php_ini_upload_exceeds_post' ),
			array( 'post_max_size', '', 'php_ini_empty' ),
			array( 'max_execution_time', '-1', 'php_ini_invalid_seconds' ),
			array( 'max_input_time', '1.5', 'php_ini_invalid_seconds' ),
			array( 'memory_limit', "256M\nphp_value engine off", 'php_ini_invalid_size' ),
			array( 'error_reporting', 'E_UNKNOWN', 'php_ini_invalid_error_reporting' ),
			array( 'error_reporting', '1 + 2', 'php_ini_invalid_error_reporting' ),
			array( 'error_reporting', '-1', 'php_ini_invalid_error_reporting' ),
			array( 'error_reporting', '9999999999', 'php_ini_invalid_error_reporting' ),
			array( 'error_reporting', 'E_ALL &', 'php_ini_invalid_error_reporting' ),
			array( 'error_reporting', 'error_reporting(', 'php_ini_invalid_error_reporting' ),
			array( 'display_errors', 'maybe', 'php_ini_invalid_bool' ),
			array( 'log_errors', '2', 'php_ini_invalid_bool' ),
		);

		foreach ( $cases as $case ) {
			$values             = $this->valid_values();
			$values[ $case[0] ] = $case[1];
			$result             = PhpIni::update( $values );
			$this->assertInstanceOf( WP_Error::class, $result );
			$this->assertSame( $case[2], $result->get_error_code() );
			$this->assertSame( $existing, file_get_contents( $this->htaccess_path ) );
		}
	}

	/**
	 * Test restore removes managed blocks from both files and deletes empty files.
	 */
	public function test_restore_removes_managed_blocks_and_preserves_other_content() {
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		file_put_contents( $this->htaccess_path, "# keep htaccess\n" );
		$this->assertTrue( PhpIni::update( $this->valid_values() ) );
		$this->assertStringContainsString( PhpIni::MARKER_BEGIN, file_get_contents( $this->htaccess_path ) );

		$restored = PhpIni::restore( 'htaccess' );
		$this->assertSame( array( '.htaccess' ), $restored );
		$htaccess = file_get_contents( $this->htaccess_path );
		$this->assertStringContainsString( '# keep htaccess', $htaccess );
		$this->assertStringNotContainsString( PhpIni::MARKER_BEGIN, $htaccess );
		$this->assertStringNotContainsString( 'php_value', $htaccess );

		remove_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_false' );
		file_put_contents( $this->user_ini_path, "; keep user ini\n" );
		$this->assertTrue( PhpIni::update( $this->valid_values() ) );
		$this->assertStringContainsString( PhpIni::MARKER_BEGIN, file_get_contents( $this->user_ini_path ) );

		$restored = PhpIni::restore( 'user_ini' );
		$this->assertSame( array( '.user.ini' ), $restored );
		$user_ini = file_get_contents( $this->user_ini_path );
		$this->assertStringContainsString( '; keep user ini', $user_ini );
		$this->assertStringNotContainsString( PhpIni::MARKER_BEGIN, $user_ini );
		$this->assertStringNotContainsString( 'memory_limit', $user_ini );

		unlink( $this->user_ini_path );
		$this->assertTrue( PhpIni::update( $this->valid_values() ) );
		$this->assertFileExists( $this->user_ini_path );
		$restored = PhpIni::restore( 'all' );
		$this->assertContains( '.user.ini', $restored );
		$this->assertFileDoesNotExist( $this->user_ini_path );
		$this->assertSame( array(), PhpIni::restore( 'all' ) );
	}

	/**
	 * Test unlimited memory_limit and max_input_time values are accepted.
	 */
	public function test_update_accepts_unlimited_values() {
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		$values                   = $this->valid_values();
		$values['memory_limit']   = '-1';
		$values['max_input_time'] = '-1';

		$this->assertTrue( PhpIni::update( $values ) );
		$content = file_get_contents( $this->htaccess_path );
		$this->assertStringContainsString( 'php_value memory_limit -1', $content );
		$this->assertStringContainsString( 'php_value max_input_time -1', $content );
	}

	/**
	 * Test error display directives normalize and write to the selected target.
	 */
	public function test_error_display_directives_are_written_and_normalized() {
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		$values                          = $this->valid_values();
		$values['error_reporting']       = (string) ( E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED );
		$values['display_errors']        = '0';
		$values['display_startup_errors'] = 'false';
		$values['log_errors']            = '1';

		$this->assertTrue( PhpIni::update( $values ) );
		$content = file_get_contents( $this->htaccess_path );
		$this->assertStringContainsString( 'php_value error_reporting ' . $values['error_reporting'], $content );
		$this->assertStringContainsString( 'php_value display_errors Off', $content );
		$this->assertStringContainsString( 'php_value display_startup_errors Off', $content );
		$this->assertStringContainsString( 'php_value log_errors On', $content );

		$state = PhpIni::get_state();
		$this->assertSame( $values['error_reporting'], $state['values']['error_reporting'] );
		$this->assertSame( 'Off', $state['values']['display_errors'] );
		$this->assertSame( 'Off', $state['values']['display_startup_errors'] );
		$this->assertSame( 'On', $state['values']['log_errors'] );
	}

	/**
	 * Test error constants, presets, and safe expression evaluation.
	 */
	public function test_error_reporting_constants_presets_and_expressions() {
		$constants = PhpIni::error_constants();
		$this->assertCount( 15, $constants );
		$this->assertSame( 1, $constants['E_ERROR']['value'] );
		$this->assertSame( 8192, $constants['E_DEPRECATED']['value'] );
		$this->assertSame( 16384, $constants['E_USER_DEPRECATED']['value'] );
		foreach ( $constants as $constant ) {
			$this->assertNotEmpty( $constant['desc'] );
		}

		$presets = PhpIni::error_reporting_presets();
		$this->assertCount( 6, $presets );
		$this->assertSame( 'E_ALL', $presets['all']['expression'] );
		$this->assertSame( 'E_ALL & ~E_NOTICE & ~E_DEPRECATED', $presets['production']['expression'] );
		$this->assertSame( 'E_WARNING | E_DEPRECATED', $presets['compatibility']['expression'] );
		$this->assertSame( 'E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR', $presets['fatal']['expression'] );
		$this->assertSame( 'E_ALL ^ E_NOTICE', $presets['toggle_notice']['expression'] );
		$this->assertSame( 'error_reporting() & ~E_WARNING', $presets['exclude_warning']['expression'] );

		$all = PhpIni::all_errors_mask();
		$this->assertSame( (string) $all, PhpIni::evaluate_error_reporting_expression( 'E_ALL' ) );
		$this->assertSame(
			(string) ( $all & ~E_NOTICE & ~E_DEPRECATED ),
			PhpIni::evaluate_error_reporting_expression( 'E_ALL & ~E_NOTICE & ~E_DEPRECATED' )
		);
		$this->assertSame(
			(string) ( E_WARNING | E_DEPRECATED ),
			PhpIni::evaluate_error_reporting_expression( 'E_WARNING | E_DEPRECATED' )
		);
		$this->assertSame(
			(string) ( E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR ),
			PhpIni::evaluate_error_reporting_expression( 'E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR' )
		);
		$this->assertSame(
			(string) ( $all ^ E_NOTICE ),
			PhpIni::evaluate_error_reporting_expression( 'E_ALL ^ E_NOTICE' )
		);
		$base = E_ALL & ~E_NOTICE & ~E_DEPRECATED;
		$this->assertSame(
			(string) ( $base & ~E_WARNING ),
			PhpIni::evaluate_error_reporting_expression( 'error_reporting() & ~E_WARNING', $base )
		);
		$this->assertSame(
			(string) ( $all & ~( E_NOTICE | E_WARNING ) ),
			PhpIni::evaluate_error_reporting_expression( 'E_ALL & ~(E_NOTICE | E_WARNING)' )
		);
		$this->assertSame(
			(string) ( $all & ~E_NOTICE ),
			PhpIni::evaluate_error_reporting_expression( 'E_ALL & ~E_NOTICE | E_WARNING' )
		);

		$this->assertSame( 'E_ALL', PhpIni::error_reporting_expression( $all ) );
		$this->assertSame( '0', PhpIni::error_reporting_expression( 0 ) );
		$this->assertStringContainsString( 'E_ALL & ~E_NOTICE', PhpIni::error_reporting_expression( $all & ~E_NOTICE ) );
		$this->assertSame(
			'E_WARNING | E_DEPRECATED',
			PhpIni::error_reporting_expression( E_WARNING | E_DEPRECATED )
		);
	}

	/**
	 * Test updating error_reporting with an expression stores its integer bitmask.
	 */
	public function test_update_accepts_error_reporting_expression_and_stores_mask() {
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		$values                    = $this->valid_values();
		$values['error_reporting'] = 'E_WARNING | E_DEPRECATED';

		$this->assertTrue( PhpIni::update( $values ) );
		$expected = (string) ( E_WARNING | E_DEPRECATED );
		$content  = file_get_contents( $this->htaccess_path );
		$this->assertStringContainsString( 'php_value error_reporting ' . $expected, $content );
		$this->assertSame( $expected, PhpIni::get_state()['values']['error_reporting'] );

		$values['error_reporting'] = 'E_ALL ^ E_NOTICE';
		$this->assertTrue( PhpIni::update( $values ) );
		$expected = (string) ( PhpIni::all_errors_mask() ^ E_NOTICE );
		$this->assertStringContainsString( 'php_value error_reporting ' . $expected, file_get_contents( $this->htaccess_path ) );
	}

	/**
	 * Test get_state exposes target metadata, effective values, and stored fallbacks.
	 */
	public function test_get_state_exposes_metadata_and_effective_values() {
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		file_put_contents( $this->htaccess_path, "# existing only\n" );

		$state = PhpIni::get_state();
		$this->assertSame( 'htaccess', $state['target'] );
		$this->assertSame( PHP_SAPI, $state['sapi'] );
		$this->assertSame( $this->htaccess_path, $state['path'] );
		$this->assertSame( $this->user_ini_path, $state['other_path'] );
		$this->assertArrayHasKey( 'writable', $state );
		$this->assertArrayHasKey( 'values', $state );
		$this->assertArrayHasKey( 'effective', $state );
		foreach ( array_keys( PhpIni::DIRECTIVES ) as $name ) {
			$this->assertArrayHasKey( $name, $state['values'] );
			$this->assertArrayHasKey( $name, $state['effective'] );
			$this->assertSame( (string) ini_get( $name ), $state['effective'][ $name ] );
		}
		$this->assertSame( (string) ini_get( 'memory_limit' ), $state['values']['memory_limit'] );
	}

	/**
	 * Test directive_line formats all directives for both targets.
	 */
	public function test_directive_line_formats_all_directives() {
		$values = array(
			'memory_limit'        => '256M',
			'post_max_size'       => '64M',
			'upload_max_filesize' => '64M',
			'max_execution_time'  => '300',
			'max_input_time'      => '300',
		);
		foreach ( $values as $name => $value ) {
			$this->assertSame( 'php_value ' . $name . ' ' . $value, PhpIni::directive_line( $name, $value, 'htaccess' ) );
			$this->assertSame( $name . ' = ' . $value, PhpIni::directive_line( $name, $value, 'user_ini' ) );
		}
	}

	/**
	 * Test validation edge cases and trimming/normalization.
	 */
	public function test_validation_edges_and_whitespace_normalization() {
		add_filter( 'kaihatsu_room_php_ini_use_htaccess', '__return_true' );
		$existing = "# existing\n";
		file_put_contents( $this->htaccess_path, $existing );

		$invalid = array(
			array( 'post_max_size', '-1', 'php_ini_invalid_size' ),
			array( 'upload_max_filesize', '-1', 'php_ini_invalid_size' ),
			array( 'post_max_size', '64MB', 'php_ini_invalid_size' ),
			array( 'post_max_size', '0M', 'php_ini_invalid_size' ),
			array( 'max_execution_time', '-1', 'php_ini_invalid_seconds' ),
			array( 'max_input_time', '-2', 'php_ini_invalid_seconds' ),
			array( 'max_execution_time', '1.5', 'php_ini_invalid_seconds' ),
		);
		foreach ( $invalid as $case ) {
			$values             = $this->valid_values();
			$values[ $case[0] ] = $case[1];
			$result             = PhpIni::update( $values );
			$this->assertInstanceOf( WP_Error::class, $result, $case[0] . '=' . $case[1] );
			$this->assertSame( $case[2], $result->get_error_code(), $case[0] . '=' . $case[1] );
			$this->assertSame( $existing, file_get_contents( $this->htaccess_path ) );
		}

		$values = array(
			'memory_limit'           => ' 128m ',
			'post_max_size'          => ' 64m ',
			'upload_max_filesize'    => ' 32m ',
			'max_execution_time'     => ' 60 ',
			'max_input_time'         => ' -1 ',
			'error_reporting'        => ' ' . (string) E_ALL . ' ',
			'display_errors'         => ' 0 ',
			'display_startup_errors' => ' false ',
			'log_errors'             => ' 1 ',
		);
		$this->assertTrue( PhpIni::update( $values ) );
		$content = file_get_contents( $this->htaccess_path );
		$this->assertStringContainsString( 'php_value memory_limit 128M', $content );
		$this->assertStringContainsString( 'php_value post_max_size 64M', $content );
		$this->assertStringContainsString( 'php_value upload_max_filesize 32M', $content );
		$this->assertStringContainsString( 'php_value max_execution_time 60', $content );
		$this->assertStringContainsString( 'php_value max_input_time -1', $content );
		$this->assertStringContainsString( 'php_value error_reporting ' . (string) E_ALL, $content );
		$this->assertStringContainsString( 'php_value display_errors Off', $content );
		$this->assertStringContainsString( 'php_value display_startup_errors Off', $content );
		$this->assertStringContainsString( 'php_value log_errors On', $content );
	}

	/**
	 * Test restore rejects an unknown target.
	 */
	public function test_restore_rejects_invalid_target() {
		$result = PhpIni::restore( 'nginx' );
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'php_ini_invalid_target', $result->get_error_code() );
	}

	/**
	 * Test restore all removes simultaneous blocks while preserving unrelated content.
	 */
	public function test_restore_all_removes_both_blocks_and_preserves_comments() {
		file_put_contents(
			$this->htaccess_path,
			"# keep htaccess\n# " . PhpIni::MARKER_BEGIN . "\nphp_value memory_limit 256M\n# " . PhpIni::MARKER_END . "\n"
		);
		file_put_contents(
			$this->user_ini_path,
			"; keep user ini\n; " . PhpIni::MARKER_BEGIN . "\nmemory_limit = 256M\n; " . PhpIni::MARKER_END . "\n"
		);

		$restored = PhpIni::restore( 'all' );

		$this->assertSame( array( '.htaccess', '.user.ini' ), $restored );
		$htaccess = file_get_contents( $this->htaccess_path );
		$user_ini = file_get_contents( $this->user_ini_path );
		$this->assertStringContainsString( '# keep htaccess', $htaccess );
		$this->assertStringNotContainsString( PhpIni::MARKER_BEGIN, $htaccess );
		$this->assertStringNotContainsString( 'php_value', $htaccess );
		$this->assertStringContainsString( '; keep user ini', $user_ini );
		$this->assertStringNotContainsString( PhpIni::MARKER_BEGIN, $user_ini );
		$this->assertStringNotContainsString( 'memory_limit', $user_ini );
	}
}
