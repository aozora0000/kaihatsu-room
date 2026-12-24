<?php
/**
 * Tests for configurable database anonymization rules.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Database;

use KaihatsuRoom\Database\DbAnonymizer;
use WP_Error;
use WP_UnitTestCase;

class DbAnonymizerTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( DbAnonymizer::OPTION_RULES );
		DbAnonymizer::clear_cache();
	}

	public function tear_down() {
		delete_option( DbAnonymizer::OPTION_RULES );
		DbAnonymizer::clear_cache();
		parent::tear_down();
	}

	public function test_default_rules_match_current_sanitization() {
		$rules = DbAnonymizer::get_rules();
		$this->assertCount( 5, $rules );
		$this->assertSame(
			'xxxx@xxxxxxx.xxx / 000-0000-0000 / 000.000.0.0',
			DbAnonymizer::sanitize_value( 'taro@example.com / 090-1234-5678 / 192.168.1.1' )
		);
		$this->assertSame( '〒000-0000', DbAnonymizer::sanitize_value( '〒123-4567' ) );
	}

	public function test_custom_fixed_rule_is_applied() {
		$result = DbAnonymizer::save_rules(
			array(
				array(
					'hook'            => 'secret',
					'pattern'         => '/SECRET-\d+/',
					'replace_pattern' => '/\d/',
					'replace_data'    => '*',
					'random'          => false,
				),
			)
		);
		$this->assertTrue( $result );
		$this->assertSame( 'X SECRET-***', DbAnonymizer::sanitize_value( 'X SECRET-123' ) );
		$rules = DbAnonymizer::get_rules();
		$this->assertCount( 1, $rules );
		$this->assertSame( 'secret', $rules[0]['hook'] );
	}

	public function test_random_replacement_ignores_replace_data_and_preserves_length() {
		$result = DbAnonymizer::save_rules(
			array(
				array(
					'hook'            => 'random',
					'pattern'         => '/\d{4}/',
					'replace_pattern' => '/\d/',
					'replace_data'    => 'AB',
					'random'          => true,
				),
			)
		);
		$this->assertTrue( $result );
		$out = DbAnonymizer::sanitize_value( 'code 1234' );
		$this->assertMatchesRegularExpression( '/^code [0-9]{4}$/', $out );
		$this->assertSame( 9, strlen( $out ) );
	}

	public function test_random_without_replace_pattern_preserves_character_classes() {
		$result = DbAnonymizer::save_rules(
			array(
				array(
					'hook'            => 'whole',
					'pattern'         => '/TOKEN-[A-Z]+/',
					'replace_pattern' => '',
					'replace_data'    => 'xy',
					'random'          => true,
				),
			)
		);
		$this->assertTrue( $result );
		$out = DbAnonymizer::sanitize_value( 'TOKEN-ABCD' );
		$this->assertMatchesRegularExpression( '/^[A-Z]{5}-[A-Z]{4}$/', $out );
		$this->assertSame( 10, strlen( $out ) );
	}

	public function test_invalid_rules_are_rejected_without_changing_rules() {
		$valid = DbAnonymizer::save_rules(
			array(
				array(
					'hook'            => 'custom',
					'pattern'         => '/foo/',
					'replace_pattern' => '',
					'replace_data'    => 'bar',
					'random'          => false,
				),
			)
		);
		$this->assertTrue( $valid );
		$before = DbAnonymizer::get_rules();

		$cases = array(
			array( array( 'hook' => 'bad', 'pattern' => '[' ) ),
			array( array( 'hook' => '', 'pattern' => '/x/' ) ),
			array( array( 'hook' => 'bad', 'pattern' => '/x/', 'replace_pattern' => '[' ) ),
			array(
				array( 'hook' => 'dup', 'pattern' => '/a/' ),
				array( 'hook' => 'dup', 'pattern' => '/b/' ),
			),
		);
		foreach ( $cases as $case ) {
			$result = DbAnonymizer::save_rules( $case );
			$this->assertInstanceOf( WP_Error::class, $result );
			$this->assertSame( 'invalid_anonymize_rule', $result->get_error_code() );
			$this->assertSame( $before, DbAnonymizer::get_rules() );
		}
	}

	public function test_get_rules_uses_static_cache_and_clear_cache() {
		$calls = 0;
		$counter = static function ( $rules ) use ( &$calls ) {
			++$calls;
			return $rules;
		};
		$option_reads = 0;
		$reader       = static function ( $pre ) use ( &$option_reads ) {
			++$option_reads;
			return $pre;
		};
		add_filter( 'kaihatsu_room_anonymize_rules', $counter );
		add_filter( 'pre_option_' . DbAnonymizer::OPTION_RULES, $reader );

		$first  = DbAnonymizer::get_rules();
		$second = DbAnonymizer::get_rules();
		$this->assertSame( $first, $second );
		$this->assertSame( 1, $calls );
		$this->assertSame( 1, $option_reads );

		DbAnonymizer::clear_cache();
		DbAnonymizer::get_rules();
		$this->assertSame( 2, $calls );
		$this->assertSame( 2, $option_reads );
		remove_filter( 'kaihatsu_room_anonymize_rules', $counter );
		remove_filter( 'pre_option_' . DbAnonymizer::OPTION_RULES, $reader );

		$this->assertTrue(
			DbAnonymizer::save_rules(
				array(
					array(
						'hook'            => 'cached',
						'pattern'         => '/foo/',
						'replace_pattern' => '',
						'replace_data'    => 'bar',
						'random'          => false,
					),
				)
			)
		);
		$rules = DbAnonymizer::get_rules();
		$this->assertCount( 1, $rules );
		$this->assertSame( 'cached', $rules[0]['hook'] );

		DbAnonymizer::reset_defaults();
		$this->assertSame( DbAnonymizer::default_rules(), DbAnonymizer::get_rules() );
	}

	public function test_per_rule_filters_are_applied_once_per_cached_rules() {
		$calls  = 0;
		$filter = static function ( $rule ) use ( &$calls ) {
			++$calls;
			return $rule;
		};
		DbAnonymizer::clear_cache();
		add_filter( 'kaihatsu_room_anonymize_rule_email', $filter );
		try {
			$this->assertSame( 'xxxx@xxxxxxx.xxx', DbAnonymizer::sanitize_value( 'taro@example.com' ) );
			$this->assertSame( 'xxxx@xxxxxxx.xxx', DbAnonymizer::sanitize_value( 'user@example.com' ) );
			$this->assertSame( 1, $calls );

			DbAnonymizer::clear_cache();
			DbAnonymizer::sanitize_value( 'taro@example.com' );
			$this->assertSame( 2, $calls );
		} finally {
			remove_filter( 'kaihatsu_room_anonymize_rule_email', $filter );
			DbAnonymizer::clear_cache();
		}
	}

	public function test_reset_defaults_restores_default_rules() {
		$this->assertTrue(
			DbAnonymizer::save_rules(
				array(
					array(
						'hook'            => 'custom',
						'pattern'         => '/foo/',
						'replace_pattern' => '',
						'replace_data'    => 'bar',
						'random'          => false,
					),
				)
			)
		);
		$this->assertCount( 1, DbAnonymizer::get_rules() );

		DbAnonymizer::reset_defaults();
		$this->assertSame( DbAnonymizer::default_rules(), DbAnonymizer::get_rules() );
	}
}
