<?php
/**
 * Tests for directory backup helpers.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests\Functional\Backup;

use KaihatsuRoom\Backup\Backup;
use KaihatsuRoom\Support\ZipReader;
use KaihatsuRoom\Support\ZipStream;
use WP_UnitTestCase;

class BackupTest extends WP_UnitTestCase {

	/**
	 * Directories created during a test.
	 *
	 * @var string[]
	 */
	private $created_dirs = array();

	/**
	 * Archive filenames created during a test.
	 *
	 * @var string[]
	 */
	private $created_archives = array();

	public function set_up() {
		parent::set_up();
		delete_option( Backup::OPTION_DIRS );
	}

	public function tear_down() {
		foreach ( $this->created_archives as $archive ) {
			Backup::delete_archive( $archive );
		}
		foreach ( $this->created_dirs as $dir ) {
			$this->remove_dir( $dir );
		}
		delete_option( Backup::OPTION_DIRS );
		parent::tear_down();
	}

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

	private function make_upload_dir( $files = array() ) {
		$upload               = wp_upload_dir();
		$name                 = 'ddk-phpunit-' . strtolower( wp_generate_password( 8, false ) );
		$abs                  = trailingslashit( $upload['basedir'] ) . $name;
		$this->created_dirs[] = $abs;
		wp_mkdir_p( $abs );
		foreach ( $files as $relative => $contents ) {
			$path = $abs . '/' . $relative;
			wp_mkdir_p( dirname( $path ) );
			file_put_contents( $path, $contents );
		}
		return array( $name, $abs );
	}

	public function test_default_saved_dirs_use_active_theme() {
		list( $name, $abs )   = $this->make_upload_dir();
		$themes_dir           = trailingslashit( WP_CONTENT_DIR ) . 'themes';
		$theme_abs            = $themes_dir . '/' . $name;
		$this->created_dirs[] = $theme_abs;
		wp_mkdir_p( $theme_abs );
		file_put_contents( $theme_abs . '/style.css', "/* Theme Name: DDK */\n" );

		$callback = static function () use ( $theme_abs ) {
			return $theme_abs;
		};
		add_filter( 'stylesheet_directory', $callback );
		try {
			$expected = Backup::normalize_dir( $theme_abs );
			$this->assertIsString( $expected );
			$this->assertSame( array( $expected ), Backup::get_saved_dirs() );
		} finally {
			remove_filter( 'stylesheet_directory', $callback );
			$this->remove_dir( $theme_abs );
			$this->remove_dir( $abs );
		}
	}

	public function test_saved_dirs_override_default_when_option_exists() {
		update_option( Backup::OPTION_DIRS, array( 'wp-content/uploads' ), false );
		$this->assertSame( array( 'wp-content/uploads' ), Backup::get_saved_dirs() );

		update_option( Backup::OPTION_DIRS, array(), false );
		$this->assertSame( array(), Backup::get_saved_dirs() );
	}

	public function test_saved_dirs_drop_values_outside_wp_content() {
		update_option( Backup::OPTION_DIRS, array( 'wp-content/uploads', 'wp-admin', '.' ), false );
		$this->assertSame( array( 'wp-content/uploads' ), Backup::get_saved_dirs() );
	}

	public function test_normalize_dir_requires_wp_content_and_excludes_data_dir() {
		$this->assertWPError( Backup::normalize_dir( '/etc' ) );
		$this->assertWPError( Backup::normalize_dir( ABSPATH ) );
		$this->assertWPError( Backup::normalize_dir( 'wp-admin' ) );
		$this->assertWPError( Backup::normalize_dir( 'wp-includes' ) );
		$this->assertWPError( Backup::normalize_dir( trailingslashit( WP_CONTENT_DIR ) . 'kaihatsu-room' ) );
		$this->assertWPError( Backup::normalize_dir( 'this-directory-does-not-exist' ) );
		$this->assertSame( 'wp-content', Backup::normalize_dir( WP_CONTENT_DIR ) );
		$this->assertSame( 'wp-content/uploads', Backup::normalize_dir( 'wp-content/uploads' ) );
		$this->assertSame( 'wp-content/uploads', Backup::normalize_dir( trailingslashit( WP_CONTENT_DIR ) . 'uploads' ) );
	}

	public function test_normalize_dir_list_collects_errors() {
		$result = Backup::normalize_dir_list( array( 'wp-content/uploads', 'wp-admin', 'missing-dir' ) );
		$this->assertSame( array( 'wp-content/uploads' ), $result['dirs'] );
		$this->assertCount( 2, $result['errors'] );
	}

	public function test_list_directory_choices_only_under_wp_content() {
		$choices = Backup::list_directory_choices();
		$this->assertNotEmpty( $choices );
		$this->assertContains( 'wp-content', $choices );
		$this->assertContains( 'wp-content/themes', $choices );
		foreach ( $choices as $choice ) {
			$this->assertTrue( 'wp-content' === $choice || 0 === strpos( $choice, 'wp-content/' ), $choice );
			$this->assertStringStartsNotWith( 'wp-content/kaihatsu-room', $choice );
		}
		$this->assertNotContains( 'wp-admin', $choices );
		$this->assertNotContains( 'wp-includes', $choices );
		$this->assertNotContains( '.', $choices );

		$limited = Backup::list_directory_choices( 1, 2 );
		$this->assertLessThanOrEqual( 2, count( $limited ) );
	}

	public function test_create_archive_uses_default_name_with_directory_and_round_trips() {
		list( $name, $abs ) = $this->make_upload_dir(
			array(
				'one.txt'        => 'hello backup',
				'sub/nested.txt' => 'nested backup',
			)
		);

		$relative = Backup::normalize_dir( $abs );
		$this->assertIsString( $relative );
		$result = Backup::create_archive( array( $relative ) );
		$this->assertNotWPError( $result );
		$this->created_archives[] = $result['file'];

		$this->assertMatchesRegularExpression( '/^backup-\d{8}-\d{6}-' . preg_quote( $name, '/' ) . '(-\d+)?\.zip$/', $result['file'] );
		$this->assertSame( 2, $result['files'] );
		$this->assertFileExists( $result['path'] );
		$this->assertSame( $relative, Backup::get_original_destination( $result['file'] ) );
		$this->assertSame( $relative, Backup::suggest_destination( $result['file'] ) );

		$reader = new ZipReader( $result['path'] );
		try {
			$entry_names = array_values(
				array_filter(
					array_column( $reader->get_entries(), 'name' ),
					static function ( $name ) {
						return '/' !== substr( $name, -1 );
					}
				)
			);
			sort( $entry_names );
			$this->assertSame( array( 'one.txt', 'sub/nested.txt' ), $entry_names );
		} finally {
			$reader->close();
		}

		$backups = Backup::list_backups();
		$files   = wp_list_pluck( $backups, 'file' );
		$this->assertContains( $result['file'], $files );

		$dest_rel             = 'wp-content/uploads/' . $name . '-restore';
		$dest_abs             = trailingslashit( WP_CONTENT_DIR ) . 'uploads/' . $name . '-restore';
		$this->created_dirs[] = $dest_abs;

		$extracted = Backup::extract_archive( $result['file'], $dest_rel );
		$this->assertNotWPError( $extracted );
		$this->assertSame( 'hello backup', file_get_contents( $dest_abs . '/one.txt' ) );
		$this->assertSame( 'nested backup', file_get_contents( $dest_abs . '/sub/nested.txt' ) );

		$this->assertTrue( Backup::delete_archive( $result['file'] ) );
		$this->assertFileDoesNotExist( $result['path'] );
	}

	public function test_default_extraction_restores_into_original_directory() {
		list( $name, $abs ) = $this->make_upload_dir(
			array(
				'one.txt'        => 'original one',
				'sub/nested.txt' => 'original nested',
			)
		);

		$relative = Backup::normalize_dir( $abs );
		$result   = Backup::create_archive( array( $relative ) );
		$this->assertNotWPError( $result );
		$this->created_archives[] = $result['file'];

		file_put_contents( $abs . '/one.txt', 'changed' );
		unlink( $abs . '/sub/nested.txt' );

		$this->assertSame( $relative, Backup::suggest_destination( $result['file'] ) );
		$extracted = Backup::extract_archive( $result['file'], '', true );
		$this->assertNotWPError( $extracted );
		$this->assertSame( $relative, $extracted['relative'] );
		$this->assertSame( 'original one', file_get_contents( $abs . '/one.txt' ) );
		$this->assertSame( 'original nested', file_get_contents( $abs . '/sub/nested.txt' ) );
		$this->assertFileDoesNotExist( $abs . '/' . $relative . '/one.txt' );
	}

	public function test_default_extraction_requires_overwrite_for_existing_original_directory() {
		list( $name, $abs ) = $this->make_upload_dir( array( 'one.txt' => 'one' ) );
		$relative           = Backup::normalize_dir( $abs );
		$result             = Backup::create_archive( array( $relative ), 'ddk-overwrite-' . $name );
		$this->assertNotWPError( $result );
		$this->created_archives[] = $result['file'];

		$extracted = Backup::extract_archive( $result['file'] );
		$this->assertWPError( $extracted );
		$this->assertSame( 'backup_dest_not_empty', $extracted->get_error_code() );
	}

	public function test_multiple_targets_restore_to_wordpress_root_by_default() {
		list( $name_a, $abs_a ) = $this->make_upload_dir( array( 'a.txt' => 'a' ) );
		list( $name_b, $abs_b ) = $this->make_upload_dir( array( 'b.txt' => 'b' ) );
		$rel_a                  = Backup::normalize_dir( $abs_a );
		$rel_b                  = Backup::normalize_dir( $abs_b );

		$result = Backup::create_archive( array( $rel_a, $rel_b ), 'ddk-multi-' . strtolower( wp_generate_password( 6, false ) ) );
		$this->assertNotWPError( $result );
		$this->created_archives[] = $result['file'];

		$this->assertSame( '.', Backup::get_original_destination( $result['file'] ) );
		$this->assertSame( '.', Backup::suggest_destination( $result['file'] ) );

		$dest_rel             = 'wp-content/uploads/' . $name_a . '-multi-restore';
		$dest_abs             = trailingslashit( WP_CONTENT_DIR ) . 'uploads/' . $name_a . '-multi-restore';
		$this->created_dirs[] = $dest_abs;
		$extracted            = Backup::extract_archive( $result['file'], $dest_rel );
		$this->assertNotWPError( $extracted );
		$this->assertSame( 'a', file_get_contents( $dest_abs . '/' . $name_a . '/a.txt' ) );
		$this->assertSame( 'b', file_get_contents( $dest_abs . '/' . $name_b . '/b.txt' ) );
	}

	public function test_create_archive_rejects_duplicate_target_basenames() {
		list( $name, $abs_a ) = $this->make_upload_dir( array( 'a.txt' => 'a' ) );
		$themes_dir           = trailingslashit( WP_CONTENT_DIR ) . 'themes';
		$abs_b                = $themes_dir . '/' . $name;
		$this->created_dirs[] = $abs_b;
		wp_mkdir_p( $abs_b );
		file_put_contents( $abs_b . '/style.css', 'theme' );

		$rel_a  = Backup::normalize_dir( $abs_a );
		$rel_b  = Backup::normalize_dir( $abs_b );
		$result = Backup::create_archive( array( $rel_a, $rel_b ), 'ddk-duplicate-' . $name );
		$this->assertWPError( $result );
		$this->assertSame( 'backup_duplicate_basename', $result->get_error_code() );
	}

	public function test_replace_archive_from_upload_validates_and_updates_archive() {
		list( $name, $abs ) = $this->make_upload_dir( array( 'old.txt' => 'old data' ) );
		$relative           = Backup::normalize_dir( $abs );
		$result             = Backup::create_archive( array( $relative ), 'ddk-upload-' . $name );
		$this->assertNotWPError( $result );
		$this->created_archives[] = $result['file'];

		$tmp = tempnam( get_temp_dir(), 'ddk-upload-' ) . '.zip';
		$zip = new ZipStream( $tmp );
		$zip->add_stream(
			'new.txt',
			static function ( $emit ) {
				$emit( 'new data' );
			}
		);
		$zip->add_stream(
			'sub/added.txt',
			static function ( $emit ) {
				$emit( 'added data' );
			}
		);
		$zip->close();

		$replaced = Backup::replace_archive_from_upload( $result['file'], $tmp, 'replacement.zip' );
		$this->assertNotWPError( $replaced );
		$this->assertSame( 2, $replaced['files'] );
		$this->assertSame( array( $relative ), $replaced['dirs'] );
		$this->assertSame( $result['file'], $replaced['file'] );

		$reader = new ZipReader( $result['path'] );
		try {
			$names = array_values(
				array_filter(
					array_column( $reader->get_entries(), 'name' ),
					static function ( $entry_name ) {
						return '/' !== substr( $entry_name, -1 );
					}
				)
			);
			sort( $names );
			$this->assertSame( array( 'new.txt', 'sub/added.txt' ), $names );
		} finally {
			$reader->close();
		}

		$meta = json_decode( (string) file_get_contents( Backup::get_backup_dir() . '/ddk-upload-' . $name . '.json' ), true );
		$this->assertSame( 2, $meta['files'] );
		$this->assertSame( array( $relative ), $meta['dirs'] );

		$bad_ext = tempnam( get_temp_dir(), 'ddk-bad-' ) . '.txt';
		file_put_contents( $bad_ext, 'not zip' );
		$error = Backup::replace_archive_from_upload( $result['file'], $bad_ext, 'bad.txt' );
		$this->assertWPError( $error );
		$this->assertSame( 'backup_upload_type', $error->get_error_code() );

		$unsafe  = tempnam( get_temp_dir(), 'ddk-unsafe-' ) . '.zip';
		$bad_zip = new ZipStream( $unsafe );
		$bad_zip->add_stream(
			'../outside.txt',
			static function ( $emit ) {
				$emit( 'evil' );
			}
		);
		$bad_zip->close();
		$error = Backup::replace_archive_from_upload( $result['file'], $unsafe, 'unsafe.zip' );
		$this->assertWPError( $error );
		$this->assertSame( 'backup_upload_unsafe', $error->get_error_code() );

		$missing = Backup::replace_archive_from_upload( $result['file'], tempnam( get_temp_dir(), 'missing-' ) . '.zip', 'missing.zip' );
		$this->assertWPError( $missing );
		$this->assertSame( 'backup_upload_missing', $missing->get_error_code() );

		unlink( $tmp );
		unlink( $bad_ext );
		unlink( $unsafe );
	}

	public function test_old_root_relative_archive_extracts_into_original_directory() {
		list( $name, $abs ) = $this->make_upload_dir( array( 'one.txt' => 'original' ) );
		$relative           = Backup::normalize_dir( $abs );
		$result             = Backup::create_archive( array( $relative ), 'ddk-legacy-' . $name );
		$this->assertNotWPError( $result );
		$this->created_archives[] = $result['file'];

		$legacy = new ZipStream( $result['path'] );
		$legacy->add_stream(
			$relative . '/legacy.txt',
			static function ( $emit ) {
				$emit( 'legacy data' );
			}
		);
		$legacy->close();

		$extracted = Backup::extract_archive( $result['file'], '', true );
		$this->assertNotWPError( $extracted );
		$this->assertSame( 'legacy data', file_get_contents( $abs . '/legacy.txt' ) );
		$this->assertFileDoesNotExist( $abs . '/' . $relative . '/legacy.txt' );
	}

	public function test_local_zip_command_adds_excludes_from_zipignore() {
		list( $name, $abs ) = $this->make_upload_dir(
			array(
				'.zipignore' => "*.log\ncache/\n",
				'keep.txt'   => 'keep',
				'ignore.log' => 'ignore',
			)
		);
		$relative            = Backup::normalize_dir( $abs );
		$filename            = 'backup-20261222-201938-' . $name . '.zip';

		$this->assertSame(
			'cd \'' . $relative . '\' && zip -r "$PWD/' . $filename . '" . -x \'*.log\' \'cache/*\'',
			Backup::local_zip_command( $filename, array( $relative ) )
		);
	}

	public function test_local_zip_command_multi_target_and_data_dir_exclusion() {
		$filename = 'backup-20261222-201938-snapshot.zip';
		$expected = 'out="$PWD"/\'backup-20261222-201938-snapshot.zip\'; '
			. '(cd \'wp-content/themes\' && zip -r "$out" \'ipsum\') && '
			. '(cd \'.\' && zip -r "$out" \'wp-content\' -x \'wp-content/kaihatsu-room/*\'';
		$actual   = Backup::local_zip_command( $filename, array( 'wp-content/themes/ipsum', 'wp-content' ) );
		$this->assertStringStartsWith( $expected, $actual );
		$this->assertStringEndsWith( ')', $actual );
		$this->assertStringStartsWith(
			'cd \'wp-content\' && zip -r "$PWD/' . $filename . '" . -x \'kaihatsu-room/*\'',
			Backup::local_zip_command( $filename, array( 'wp-content' ) )
		);
		$this->assertSame( '', Backup::local_zip_command( $filename, array( '.' ) ) );
		$this->assertSame( '', Backup::local_zip_command( '', array( 'wp-content/uploads' ) ) );
	}

	public function test_create_individual_archives_creates_one_zip_per_directory() {
		list( $name_a, $abs_a ) = $this->make_upload_dir( array( 'a.txt' => 'a' ) );
		list( $name_b, $abs_b ) = $this->make_upload_dir( array( 'b.txt' => 'b' ) );
		$rel_a                  = Backup::normalize_dir( $abs_a );
		$rel_b                  = Backup::normalize_dir( $abs_b );

		$archives = Backup::create_individual_archives( array( $rel_a, $rel_b ) );
		$this->assertNotWPError( $archives );
		$this->assertCount( 2, $archives );
		foreach ( $archives as $archive ) {
			$this->created_archives[] = $archive['file'];
			$this->assertCount( 1, $archive['dirs'] );
			$this->assertSame( 1, $archive['files'] );
		}
		$this->assertNotSame( $archives[0]['file'], $archives[1]['file'] );
		$this->assertStringContainsString( '-' . $name_a . '.zip', $archives[0]['file'] );
		$this->assertStringContainsString( '-' . $name_b . '.zip', $archives[1]['file'] );

		$base   = 'ddk-individual-' . strtolower( wp_generate_password( 6, false ) );
		$custom = Backup::create_individual_archives( array( $rel_a, $rel_b ), $base );
		$this->assertNotWPError( $custom );
		$this->assertCount( 2, $custom );
		foreach ( $custom as $archive ) {
			$this->created_archives[] = $archive['file'];
			$this->assertCount( 1, $archive['dirs'] );
		}
		$this->assertStringStartsWith( $base . '-' . $name_a, $custom[0]['file'] );
		$this->assertStringStartsWith( $base . '-' . $name_b, $custom[1]['file'] );
	}

	public function test_suggest_destination_accepts_precomputed_original() {
		list( $name, $abs ) = $this->make_upload_dir( array( 'one.txt' => 'one' ) );
		$relative            = Backup::normalize_dir( $abs );
		$result              = Backup::create_archive( array( $relative ), 'ddk-suggest-' . $name );
		$this->assertNotWPError( $result );
		$this->created_archives[] = $result['file'];

		$this->assertSame( 'wp-content/uploads', Backup::suggest_destination( $result['file'], 'wp-content/uploads' ) );
		$this->assertSame( '.', Backup::suggest_destination( $result['file'], '.' ) );
		$this->assertSame( $relative, Backup::suggest_destination( $result['file'], $relative ) );
	}

	public function test_missing_metadata_falls_back_to_unique_restore_directory() {
		list( $name, $abs ) = $this->make_upload_dir( array( 'one.txt' => 'one' ) );
		$relative           = Backup::normalize_dir( $abs );
		$result             = Backup::create_archive( array( $relative ), 'ddk-nometa-' . $name );
		$this->assertNotWPError( $result );
		$this->created_archives[] = $result['file'];

		$meta = Backup::get_backup_dir() . '/ddk-nometa-' . $name . '.json';
		$this->assertFileExists( $meta );
		unlink( $meta );

		$this->assertSame( '', Backup::get_original_destination( $result['file'] ) );
		$this->assertStringStartsWith( 'wp-content/restore/', Backup::suggest_destination( $result['file'] ) );
	}

	public function test_local_zip_and_unzip_commands_match_single_target_flat_layout() {
		$filename = 'backup-20261222-201938-ipsum.zip';
		$dirs     = array( 'wp-content/themes/ipsum' );

		$this->assertSame(
			'cd \'wp-content/themes/ipsum\' && zip -r "$PWD/' . $filename . '" .',
			Backup::local_zip_command( $filename, $dirs )
		);
		$this->assertSame(
			'cd \'wp-content/themes/ipsum\' && unzip -o "$PWD/' . $filename . '"',
			Backup::local_unzip_command( $filename, $dirs )
		);
		$this->assertSame(
			'unzip -o "$PWD/' . $filename . '"',
			Backup::local_unzip_command( $filename, array( 'wp-content/themes/ipsum', 'wp-content/uploads' ) )
		);
		$this->assertSame(
			'cd \'wp-content\' && unzip -o "$PWD/' . $filename . '"',
			Backup::local_unzip_command( $filename, array( 'wp-content' ) )
		);
		$this->assertSame( '', Backup::local_unzip_command( '', $dirs ) );
	}

	public function test_create_archive_respects_zipignore_files_and_negation() {
		list( $name, $abs ) = $this->make_upload_dir(
			array(
				'.zipignore'          => "*.log\ncache/\n!important.log\n",
				'app.log'             => 'ignored',
				'important.log'       => 'kept',
				'keep.txt'            => 'kept',
				'cache/secret.txt'    => 'ignored',
				'nested/.zipignore'   => "*.tmp\n",
				'nested/drop.tmp'     => 'ignored',
				'nested/ok.txt'       => 'kept',
			)
		);
		$relative = Backup::normalize_dir( $abs );
		$this->assertIsString( $relative );
		$result = Backup::create_archive( array( $relative ), 'ddk-zipignore-' . $name );
		$this->assertNotWPError( $result );
		$this->created_archives[] = $result['file'];
		$this->assertSame( 5, $result['files'] );

		$reader  = new ZipReader( $result['path'] );
		$entries = $reader->get_entries();
		$reader->close();
		$names = array();
		foreach ( $entries as $entry ) {
			if ( ! empty( $entry['is_dir'] ) || '/' === substr( $entry['name'], -1 ) ) {
				continue;
			}
			$names[] = $entry['name'];
		}
		sort( $names );
		$this->assertSame(
			array(
				'.zipignore',
				'important.log',
				'keep.txt',
				'nested/.zipignore',
				'nested/ok.txt',
			),
			$names
		);
	}

	public function test_extract_rejects_nonexistent_archive_and_unsafe_destination() {
		$this->assertWPError( Backup::extract_archive( 'missing.zip' ) );

		list( $name, $abs ) = $this->make_upload_dir( array( 'one.txt' => 'one' ) );
		$result             = Backup::create_archive( array( Backup::normalize_dir( $abs ) ), 'ddk-unsafe-dest-' . $name );
		$this->assertNotWPError( $result );
		$this->created_archives[] = $result['file'];

		$this->assertWPError( Backup::extract_archive( $result['file'], '../outside' ) );
		$this->assertWPError( Backup::extract_archive( $result['file'], 'wp-content/kaihatsu-room/restore' ) );
	}
}
