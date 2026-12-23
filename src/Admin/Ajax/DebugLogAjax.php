<?php
/**
 * Debug Log Ajax admin screen.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Admin\Ajax;

use KaihatsuRoom\Admin\Admin;
use KaihatsuRoom\Admin\Pages\DebugLogPage;

defined( 'ABSPATH' ) || exit;

/**
 * Debug Log Ajax admin screen.
 *
 * @package KaihatsuRoom
 */
class DebugLogAjax extends Admin {

	/**
	 * Ajax debug log.
	 *
	 * @return mixed
	 */
	public static function ajax_debug_log() {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => '権限がありません。' ), 403 );
		}
		wp_send_json_success( DebugLogPage::get_debug_log_payload() );
	}
}
