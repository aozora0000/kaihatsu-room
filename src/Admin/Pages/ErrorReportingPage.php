<?php
/**
 * Error Reporting admin screen.
 *
 * @package KaihatsuRoom
 */

namespace KaihatsuRoom\Admin\Pages;

use KaihatsuRoom\Admin\Admin;
use KaihatsuRoom\Config\ErrorReporting;

defined( 'ABSPATH' ) || exit;

/**
 * Error Reporting admin screen.
 *
 * @package KaihatsuRoom
 */
class ErrorReportingPage extends Admin {

	const SLUG = 'kaihatsu-room-error-reporting';

	/**
	 * Save error_reporting expression as an option bitmask.
	 *
	 * @return mixed
	 */
	public static function handle_save_error_reporting() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( '権限がありません。', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'kaihatsu_room_save_error_reporting', 'kaihatsu_room_error_reporting_nonce' );

		$expression = isset( $_POST['error_reporting'] ) ? sanitize_text_field( wp_unslash( $_POST['error_reporting'] ) ) : '';
		$result         = ErrorReporting::evaluate_error_reporting_expression( $expression );
		$display_errors = ! empty( $_POST['display_errors'] );
		if ( is_wp_error( $result ) ) {
			self::store_error( $result->get_error_message() );
			self::redirect( self::SLUG, array( 'ddk_error' => 1 ) );
		}

		$saved = ErrorReporting::save_mask( (int) $result, $display_errors );
		if ( is_wp_error( $saved ) ) {
			self::store_error( $saved->get_error_message() );
			self::redirect( self::SLUG, array( 'ddk_error' => 1 ) );
		}
		self::store_success( 'エラー報告設定を保存しました。' );
		self::redirect( self::SLUG, array( 'ddk_notice' => 'error_reporting_saved' ) );
	}

	/**
	 * Render error reporting settings page.
	 *
	 * @return mixed
	 */
	public static function render_error_reporting_page() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			return;
		}

		$constants  = ErrorReporting::error_constants();
		$presets    = ErrorReporting::error_reporting_presets();
		$all        = ErrorReporting::all_errors_mask();
		$base       = (int) ini_get( 'error_reporting' );
		$mask           = ErrorReporting::get_current_mask();
		$display_errors = ErrorReporting::get_display_errors();
		$expression = ErrorReporting::error_reporting_expression( $mask );
		$preset_key = 'custom';
		foreach ( $presets as $key => $preset_data ) {
			if ( false !== strpos( $preset_data['expression'], 'error_reporting()' ) ) {
				continue;
			}
			$evaluated = ErrorReporting::evaluate_error_reporting_expression( $preset_data['expression'], $base );
			if ( ! is_wp_error( $evaluated ) && (int) $evaluated === $mask ) {
				$preset_key = $key;
				break;
			}
		}

		$operators = array(
			'&' => 'AND',
			'|' => 'OR',
			'^' => 'XOR',
			'~' => 'NOT',
			'(' => '開き括弧',
			')' => '閉じ括弧',
		);

		self::render_notices();
		?>
		<div class="wrap ddk-wrap">
			<h1>エラー報告設定</h1>
			<p class="ddk-lead">エラー定数と演算子（<code>&amp;</code> / <code>|</code> / <code>^</code> / <code>~</code> / <code>( )</code>）で error_reporting を設定します。<br>保存した整数ビットマスクは <code>wp-content/mu-plugins/kaihatsu-room.php</code> に <code>error_reporting(...)</code> として書き込まれ、次回リクエストから適用されます。</p>

			<div class="ddk-card ddk-error-reporting-summary">
				<h2>error_reporting の設定内容</h2>
				<p class="ddk-error-reporting-current"><strong>現在の設定: <code><?php echo esc_html( (string) ( $mask & $all ) ); ?></code>（<code><?php echo esc_html( 'error_reporting(' . $expression . ');' ); ?></code>）</strong></p>
				<p class="ddk-error-reporting-current"><strong>display_errors: <code><?php echo esc_html( $display_errors ? 'ON' : 'OFF' ); ?></code>（<code><?php echo esc_html( "ini_set( 'display_errors', '" . ( $display_errors ? '1' : '0' ) . "' );" ); ?></code>）</strong></p>
				<p class="description"><code>error_reporting</code> は PHP が報告するエラーの種類を整数のビットマスクで指定する設定です。<br>各エラー定数はそれぞれ 1 つのビットを持ち、<code>|</code> で追加、<code>&amp; ~</code> で除外、<code>^</code> で反転、<code>( )</code> で優先順位を指定できます。</p>
				<h2>エラー定数の説明</h2>
				<?php
				$matched_constants = array();
				foreach ( $constants as $constant_name => $constant_data ) {
					if ( ( $mask & (int) $constant_data['value'] ) === (int) $constant_data['value'] ) {
						$matched_constants[ $constant_name ] = $constant_data;
					}
				}
				?>
				<?php if ( empty( $matched_constants ) ) : ?>
					<p class="description">該当する定数はありません。</p>
				<?php else : ?>
					<table class="ddk-info-list">
						<tbody>
							<?php foreach ( $matched_constants as $constant_name => $constant_data ) : ?>
								<tr class="ddk-error-constant-matched">
									<th scope="row"><code><?php echo esc_html( $constant_name . '（' . (int) $constant_data['value'] . '）' ); ?></code></th>
									<td><?php echo esc_html( $constant_data['desc'] ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="ddk-card" id="ddk-error-reporting-form">
				<input type="hidden" name="action" value="kaihatsu_room_save_error_reporting">
				<?php wp_nonce_field( 'kaihatsu_room_save_error_reporting', 'kaihatsu_room_error_reporting_nonce' ); ?>
				<h2>エラー報告レベル</h2>
				<div
					class="ddk-error-reporting-builder"
					id="ddk-error-reporting-builder"
					data-all-mask="<?php echo esc_attr( (string) $all ); ?>"
					data-base-mask="<?php echo esc_attr( (string) $base ); ?>"
				>
					<div class="ddk-error-reporting-row">
						<label for="ddk-error-reporting-preset">プリセット</label>
						<select id="ddk-error-reporting-preset" class="regular-text">
							<?php foreach ( $presets as $key => $preset_data ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" data-expression="<?php echo esc_attr( $preset_data['expression'] ); ?>" <?php selected( $preset_key, $key ); ?>><?php echo esc_html( $preset_data['label'] ); ?></option>
							<?php endforeach; ?>
							<option value="custom" data-expression="" <?php selected( $preset_key, 'custom' ); ?>>カスタム（式を直接編集）</option>
						</select>
					</div>
					<div class="ddk-error-reporting-row">
						<label for="ddk-error-reporting">式</label>
						<input type="text" class="large-text code" id="ddk-error-reporting" name="error_reporting" value="<?php echo esc_attr( $expression ); ?>" aria-describedby="ddk-error-reporting-error">
					</div>
					<p class="ddk-error-reporting-computed">
						計算結果: <code id="ddk-error-reporting-int"><?php echo esc_html( (string) ( $mask & $all ) ); ?></code>
						PHPコード: <code id="ddk-error-reporting-code"><?php echo esc_html( 'error_reporting(' . $expression . ');' ); ?></code>
					</p>
					<p class="ddk-error-reporting-error" id="ddk-error-reporting-error" role="alert"></p>
					<fieldset class="ddk-fieldset ddk-error-reporting-constants">
						<legend>エラー定数（チェックで式を自動作成）</legend>
						<div class="ddk-error-constants-grid">
							<?php foreach ( $constants as $constant_name => $constant_data ) : ?>
								<?php
								$constant_value     = (int) $constant_data['value'];
								$constant_available = ( ( $constant_value & $all ) === $constant_value );
								$constant_checked   = $constant_available && ( ( $mask & $constant_value ) === $constant_value );
								?>
								<label class="ddk-error-constant<?php echo $constant_available ? '' : ' is-disabled'; ?>">
									<input type="checkbox" class="ddk-error-reporting-constant" data-name="<?php echo esc_attr( $constant_name ); ?>" value="<?php echo esc_attr( (string) $constant_value ); ?>" <?php checked( $constant_checked ); ?> <?php disabled( ! $constant_available ); ?>>
									<span class="ddk-error-constant__name"><?php echo esc_html( $constant_name . '（' . $constant_value . '）' ); ?></span>
									<span class="ddk-error-constant__desc" title="<?php echo esc_attr( $constant_data['desc'] ); ?>"><?php echo esc_html( $constant_data['desc'] ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</fieldset>
					<div class="ddk-error-operators" role="group" aria-label="演算子">
						<span class="ddk-error-operators__label">演算子:</span>
						<?php foreach ( $operators as $operator => $operator_label ) : ?>
							<button type="button" class="button ddk-error-operator" data-operator="<?php echo esc_attr( $operator ); ?>" title="<?php echo esc_attr( $operator_label ); ?>"><?php echo esc_html( $operator . ' ' . $operator_label ); ?></button>
						<?php endforeach; ?>
					</div>
				</div>
				<h2>display_errors</h2>
				<div class="ddk-error-reporting-row">
					<label for="ddk-error-display-errors">エラーを画面に表示</label>
					<label class="ddk-switch">
						<input type="checkbox" id="ddk-error-display-errors" name="display_errors" value="1" <?php checked( $display_errors ); ?>>
						<span class="ddk-switch__track" aria-hidden="true"></span>
						<span class="ddk-switch__state"><?php echo $display_errors ? 'ON' : 'OFF'; ?></span>
					</label>
				</div>
				<p class="description">ON にすると PHP のエラーを画面に表示します。OFF の場合は <code>ini_set( 'display_errors', '0' );</code> を mu-plugin に書き込みます。</p>
				<code class="ddk-setting-code"><?php echo esc_html( "ini_set( 'display_errors', '" . ( $display_errors ? '1' : '0' ) . "' );" ); ?></code>
				<p class="submit ddk-submit">
					<button type="submit" class="button">エラー報告設定を保存</button>
				</p>
			</form>
		</div>
		<?php
	}
}
