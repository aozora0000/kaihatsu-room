<?php
/**
 * Tests for file-based mail capture and EML parsing.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Tests;

use KaihatsuRoom\MailCapture;
use WP_UnitTestCase;

class MailCaptureTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		MailCapture::get_mail_dir();
		MailCapture::clear_mails();
		MailCapture::set_enabled( true );
	}

	public function tear_down() {
		MailCapture::clear_mails();
		delete_option( MailCapture::OPTION_CAPTURE_ENABLED );
		parent::tear_down();
	}

	public function test_capture_is_disabled_by_default_and_can_be_enabled() {
		delete_option( MailCapture::OPTION_CAPTURE_ENABLED );
		$this->assertFalse( MailCapture::is_enabled() );

		$result = MailCapture::capture(
			null,
			array(
				'to'      => 'off@example.com',
				'subject' => 'off',
				'message' => 'body',
			)
		);
		$this->assertNull( $result );
		$this->assertSame( 0, MailCapture::count_mails() );

		MailCapture::set_enabled( true );
		$this->assertTrue( MailCapture::is_enabled() );
		$result = MailCapture::capture(
			null,
			array(
				'to'      => 'on@example.com',
				'subject' => 'on',
				'message' => 'body',
			)
		);
		$this->assertTrue( $result );
		$this->assertSame( 1, MailCapture::count_mails() );
	}

	public function test_capture_saves_eml_file_instead_of_sending() {
		$result = MailCapture::capture(
			null,
			array(
				'to'          => 'テスト <to@example.com>, second@example.com',
				'subject'     => '日本語の件名',
				'message'     => '<p>本文</p>',
				'headers'     => "Content-Type: text/html; charset=UTF-8\nX-Test: yes",
				'attachments' => array(),
			)
		);

		$this->assertTrue( $result );
		$this->assertSame( 1, MailCapture::count_mails() );

		$mails = MailCapture::get_mails( 10 );
		$this->assertCount( 1, $mails );
		$mail = $mails[0];
		$this->assertSame( '日本語の件名', $mail->subject );
		$this->assertSame( '<p>本文</p>', $mail->message );
		$this->assertSame( 'text/html; charset=UTF-8', $mail->content_type );
		$this->assertStringEndsWith( '.eml', $mail->id );

		$recipients = json_decode( $mail->to_recipients, true );
		$this->assertSame( array( 'テスト <to@example.com>', 'second@example.com' ), $recipients );

		$headers = json_decode( $mail->headers, true );
		$this->assertContains( 'X-Test: yes', $headers );

		$path = MailCapture::get_mail_path( $mail->id );
		$this->assertSame( 0, strpos( $path, MailCapture::get_mail_dir() . '/' ) );
		$this->assertFileExists( $path );
		$raw = file_get_contents( $path );
		$this->assertStringContainsString( 'X-Test: yes', $raw );
		$this->assertStringContainsString( base64_encode( '<p>本文</p>' ), $raw );

		$loaded = MailCapture::get_mail( $mail->id );
		$this->assertSame( '日本語の件名', $loaded->subject );
		$this->assertSame( '<p>本文</p>', $loaded->message );
	}

	public function test_capture_can_be_disabled_with_filter() {
		add_filter( 'kaihatsu_room_capture_mail', '__return_false' );
		$result = MailCapture::capture(
			null,
			array(
				'to'      => 'x@example.com',
				'subject' => 'skip',
				'message' => 'body',
			)
		);
		remove_filter( 'kaihatsu_room_capture_mail', '__return_false' );

		$this->assertNull( $result );
		$this->assertSame( 0, MailCapture::count_mails() );
	}

	public function test_capture_with_attachment_round_trips_eml_multipart() {
		$attachment = tempnam( get_temp_dir(), 'ddk-eml-' );
		file_put_contents( $attachment, 'attachment content' );

		MailCapture::capture(
			null,
			array(
				'to'          => 'to@example.com',
				'subject'     => '日本語の件名',
				'message'     => '<p>本文</p>',
				'headers'     => array(
					'From: Sender <sender@example.com>',
					'Content-Type: text/html; charset=UTF-8',
					'X-Test: yes',
				),
				'attachments' => array( $attachment ),
			)
		);

		$mails = MailCapture::get_mails( 1 );
		$this->assertCount( 1, $mails );
		$mail = MailCapture::get_mail( $mails[0]->id );
		$this->assertSame( '<p>本文</p>', $mail->message );
		$this->assertSame( 'text/html; charset=UTF-8', $mail->content_type );

		$parsed_attachments = json_decode( $mail->attachments, true );
		$this->assertSame( array( basename( $attachment ) ), $parsed_attachments );

		$raw = file_get_contents( MailCapture::get_mail_path( $mail->id ) );
		$this->assertStringContainsString( 'From: Sender <sender@example.com>', $raw );
		$this->assertStringContainsString( 'Subject: =?UTF-8?', $raw );
		$this->assertStringContainsString( 'X-Test: yes', $raw );
		$this->assertStringContainsString( 'Content-Type: multipart/mixed; boundary="', $raw );
		$this->assertStringContainsString( 'filename="' . basename( $attachment ) . '"', $raw );
		$this->assertStringContainsString( chunk_split( base64_encode( 'attachment content' ) ), $raw );

		unlink( $attachment );
	}

	public function test_delete_and_clear_remove_eml_files() {
		MailCapture::capture(
			null,
			array(
				'to'      => 'a@example.com',
				'subject' => 'one',
				'message' => 'body1',
			)
		);
		MailCapture::capture(
			null,
			array(
				'to'      => 'b@example.com',
				'subject' => 'two',
				'message' => 'body2',
			)
		);
		$mails = MailCapture::get_mails( 10 );
		$this->assertCount( 2, $mails );

		$id = $mails[0]->id;
		$this->assertTrue( MailCapture::delete_mail( $id ) );
		$this->assertNull( MailCapture::get_mail( $id ) );
		$this->assertSame( 1, MailCapture::count_mails() );

		$this->assertTrue( MailCapture::clear_mails() );
		$this->assertSame( 0, MailCapture::count_mails() );
		$this->assertSame( '', MailCapture::get_mail_path( '../outside.eml' ) );
	}
}
