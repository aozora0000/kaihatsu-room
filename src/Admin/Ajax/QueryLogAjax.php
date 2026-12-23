<?php
/**
 * Query Log Ajax admin screen.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Admin\Ajax;

use KaihatsuRoom\Admin\Admin;
use KaihatsuRoom\Admin\Pages\QueryLogPage;

defined( 'ABSPATH' ) || exit;

/**
 * Query Log Ajax admin screen.
 *
 * @package KaihatsuRoom
 */
class QueryLogAjax extends Admin {

	/**
	 * Ajax query log.
	 *
	 * @return mixed
	 */
	public static function ajax_query_log() {
		check_ajax_referer( self::AJAX_NONCE, 'nonce' );
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_send_json_error( array( 'message' => '権限がありません。' ), 403 );
		}
		wp_send_json_success( QueryLogPage::get_query_log_payload() );
	}
}
