<?php
/**
 * Tests for GitHub release compatibility selection.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Unit\Update;

use KaihatsuRoom\Update\ReleaseResolver;
use PHPUnit\Framework\TestCase;

class ReleaseResolverTest extends TestCase {

	/**
	 * Build a release fixture.
	 *
	 * @param string $version     Version.
	 * @param array  $overrides   Overrides.
	 * @return array
	 */
	private function release( $version, $overrides = array() ) {
		return array_merge(
			array(
				'version'      => $version,
				'requires_php' => '7.4',
				'requires_wp'  => '6.0',
				'tested_wp'    => '7.2',
				'prerelease'   => false,
				'published_at' => '2026-01-01T00:00:00Z',
				'package'      => 'https://github.com/aozora0000/kaihatsu-room/releases/download/v' . $version . '/kaihatsu-room.zip',
				'sha256'       => str_repeat( 'a', 64 ),
				'changelog_url' => 'https://github.com/aozora0000/kaihatsu-room/releases/tag/v' . $version,
			),
			$overrides
		);
	}

	public function test_version_and_requirement_validation() {
		$this->assertTrue( ReleaseResolver::is_valid_version( '1.2.3' ) );
		$this->assertTrue( ReleaseResolver::is_valid_version( '1.2.3-beta.1' ) );
		$this->assertFalse( ReleaseResolver::is_valid_version( '1.2' ) );
		$this->assertFalse( ReleaseResolver::is_valid_version( 'v1.2.3' ) );
		$this->assertFalse( ReleaseResolver::is_valid_version( '1.2.3.4' ) );

		$this->assertTrue( ReleaseResolver::is_valid_requirement( '7.4' ) );
		$this->assertTrue( ReleaseResolver::is_valid_requirement( '7.4.33' ) );
		$this->assertTrue( ReleaseResolver::is_valid_requirement( '6.0-RC1' ) );
		$this->assertFalse( ReleaseResolver::is_valid_requirement( '' ) );
		$this->assertFalse( ReleaseResolver::is_valid_requirement( 'abc' ) );
		$this->assertFalse( ReleaseResolver::is_valid_requirement( '1.2.3.4' ) );
	}

	public function test_resolve_latest_selects_highest_compatible_stable_release() {
		$releases = array(
			$this->release( '2.1.0' ),
			$this->release( '2.0.0' ),
			$this->release( '2.2.0', array( 'prerelease' => true ) ),
			$this->release( '2.3.0', array( 'withdrawn' => true ) ),
			$this->release( '2.4.0', array( 'requires_php' => '99.0' ) ),
			$this->release( '2.5.0', array( 'requires_wp' => '99.0' ) ),
			$this->release( '2.6.0', array( 'max_php' => '7.4' ) ),
			$this->release( '2.7.0', array( 'max_wp' => '6.0' ) ),
		);

		$selected = ReleaseResolver::resolve_latest( $releases, '1.0.1', '8.3.0', '7.2' );
		$this->assertIsArray( $selected );
		$this->assertSame( '2.1.0', $selected['version'] );
	}

	public function test_resolve_latest_never_returns_installed_or_older_versions() {
		$releases = array(
			$this->release( '2.0.0' ),
			$this->release( '1.5.0' ),
			$this->release( '1.0.1' ),
		);
		$this->assertSame( '2.0.0', ReleaseResolver::resolve_latest( $releases, '1.0.1', '8.3', '7.2' )['version'] );
		$this->assertNull( ReleaseResolver::resolve_latest( $releases, '2.0.0', '8.3', '7.2' ) );
		$this->assertNull( ReleaseResolver::resolve_latest( $releases, '3.0.0', '8.3', '7.2' ) );
	}

	public function test_upper_bound_compatibility_is_inclusive() {
		$release = $this->release(
			'2.0.0',
			array(
				'requires_php' => '7.4',
				'max_php'      => '8.3',
				'requires_wp'  => '6.0',
				'max_wp'       => '6.6',
			)
		);
		$this->assertTrue( ReleaseResolver::is_compatible( $release, '8.3.9', '6.6' ) );
		$this->assertFalse( ReleaseResolver::is_compatible( $release, '8.4.0', '6.6' ) );
		$this->assertFalse( ReleaseResolver::is_compatible( $release, '8.3.9', '6.7' ) );
	}

	public function test_malformed_releases_are_skipped() {
		$releases = array(
			'bad',
			array( 'version' => '2.0.0' ),
			$this->release( '2.0.0', array( 'requires_php' => '' ) ),
			$this->release( '1.9.0' ),
		);
		$this->assertSame( '1.9.0', ReleaseResolver::resolve_latest( $releases, '1.0.0', '8.3', '7.2' )['version'] );
	}
}
