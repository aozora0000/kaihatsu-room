<?php
/**
 * Tests for error_reporting expression builder and option storage.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests;

use KaihatsuRoom\Config\ErrorReporting;
use WP_Error;
use WP_UnitTestCase;

/**
 * Functional tests for ErrorReporting.
 */
class ErrorReportingTest extends WP_UnitTestCase {

	/**
	 * Original runtime error_reporting level.
	 *
	 * @var int
	 */
	private $original_error_reporting = 0;

	/**
	 * Set up test fixtures.
	 */
	public function set_up() {
		parent::set_up();
		$this->original_error_reporting = (int) error_reporting();
		delete_option( ErrorReporting::OPTION );
	}

	/**
	 * Restore runtime value and option.
	 */
	public function tear_down() {
		delete_option( ErrorReporting::OPTION );
		error_reporting( $this->original_error_reporting );
		parent::tear_down();
	}

	/**
	 * Test error constants, presets, and safe expression evaluation.
	 */
	public function test_error_reporting_constants_presets_and_expressions() {
		$constants = ErrorReporting::error_constants();
		$this->assertCount( 15, $constants );
		$this->assertSame( 1, $constants['E_ERROR']['value'] );
		$this->assertSame( 8192, $constants['E_DEPRECATED']['value'] );
		$this->assertSame( 16384, $constants['E_USER_DEPRECATED']['value'] );
		foreach ( $constants as $constant ) {
			$this->assertNotEmpty( $constant['desc'] );
		}

		$presets = ErrorReporting::error_reporting_presets();
		$this->assertCount( 6, $presets );
		$this->assertSame( 'E_ALL', $presets['all']['expression'] );
		$this->assertSame( 'E_ALL & ~E_NOTICE & ~E_DEPRECATED', $presets['production']['expression'] );
		$this->assertSame( 'E_WARNING | E_DEPRECATED', $presets['compatibility']['expression'] );
		$this->assertSame( 'E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR', $presets['fatal']['expression'] );
		$this->assertSame( 'E_ALL ^ E_NOTICE', $presets['toggle_notice']['expression'] );
		$this->assertSame( 'error_reporting() & ~E_WARNING', $presets['exclude_warning']['expression'] );

		$all = ErrorReporting::all_errors_mask();
		$this->assertSame( (string) $all, ErrorReporting::evaluate_error_reporting_expression( 'E_ALL' ) );
		$this->assertSame(
			(string) ( $all & ~E_NOTICE & ~E_DEPRECATED ),
			ErrorReporting::evaluate_error_reporting_expression( 'E_ALL & ~E_NOTICE & ~E_DEPRECATED' )
		);
		$this->assertSame(
			(string) ( E_WARNING | E_DEPRECATED ),
			ErrorReporting::evaluate_error_reporting_expression( 'E_WARNING | E_DEPRECATED' )
		);
		$this->assertSame(
			(string) ( E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR ),
			ErrorReporting::evaluate_error_reporting_expression( 'E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR' )
		);
		$this->assertSame(
			(string) ( $all ^ E_NOTICE ),
			ErrorReporting::evaluate_error_reporting_expression( 'E_ALL ^ E_NOTICE' )
		);
		$base = E_ALL & ~E_NOTICE & ~E_DEPRECATED;
		$this->assertSame(
			(string) ( $base & ~E_WARNING ),
			ErrorReporting::evaluate_error_reporting_expression( 'error_reporting() & ~E_WARNING', $base )
		);
		$this->assertSame(
			(string) ( $all & ~( E_NOTICE | E_WARNING ) ),
			ErrorReporting::evaluate_error_reporting_expression( 'E_ALL & ~(E_NOTICE | E_WARNING)' )
		);
		$this->assertSame(
			(string) ( $all & ~E_NOTICE ),
			ErrorReporting::evaluate_error_reporting_expression( 'E_ALL & ~E_NOTICE | E_WARNING' )
		);

		$this->assertSame( 'E_ALL', ErrorReporting::error_reporting_expression( $all ) );
		$this->assertSame( '0', ErrorReporting::error_reporting_expression( 0 ) );
		$this->assertStringContainsString( 'E_ALL & ~E_NOTICE', ErrorReporting::error_reporting_expression( $all & ~E_NOTICE ) );
		$this->assertSame(
			'E_WARNING | E_DEPRECATED',
			ErrorReporting::error_reporting_expression( E_WARNING | E_DEPRECATED )
		);
	}

	/**
	 * Test invalid expressions are rejected.
	 */
	public function test_invalid_expressions_return_wp_error() {
		foreach ( array( '', 'E_UNKNOWN', '1 + 2', '-1', '9999999999', 'E_ALL &', 'error_reporting(' ) as $expression ) {
			$result = ErrorReporting::evaluate_error_reporting_expression( $expression );
			$this->assertWPError( $result, $expression );
			$this->assertContains( $result->get_error_code(), array( 'error_reporting_empty', 'error_reporting_invalid' ) );
		}
	}

	/**
	 * Test saving and applying the error_reporting option.
	 */
	public function test_option_storage_and_runtime_application() {
		$this->assertNull( ErrorReporting::get_mask() );

		$evaluated = ErrorReporting::evaluate_error_reporting_expression( 'E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR' );
		$this->assertSame( (string) ( E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR ), $evaluated );
		ErrorReporting::set_mask( (int) $evaluated );

		$expected = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR;
		$this->assertSame( $expected, ErrorReporting::get_mask() );
		$this->assertSame( $expected, ErrorReporting::get_current_mask() );

		error_reporting( E_ALL );
		ErrorReporting::apply_runtime();
		$this->assertSame( $expected, error_reporting() );
		$this->assertSame( (string) $expected, (string) ini_get( 'error_reporting' ) );
	}
}
