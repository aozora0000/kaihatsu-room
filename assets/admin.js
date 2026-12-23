( function () {
	'use strict';

	var config = window.devDebugKitViewer || {};

	function initSwitches() {
		var checkboxes = document.querySelectorAll( '.ddk-switch input[type="checkbox"]' );
		checkboxes.forEach( function ( checkbox ) {
			checkbox.addEventListener( 'change', function () {
				var wrapper = checkbox.closest( '.ddk-switch' );
				if ( ! wrapper ) {
					return;
				}
				var state = wrapper.querySelector( '.ddk-switch__state' );
				if ( state ) {
					state.textContent = checkbox.checked ? 'ON' : 'OFF';
				}
			} );
		} );
	}

	function initViewers() {
		var viewers = document.querySelectorAll( '[data-ddk-viewer]' );

		viewers.forEach( function ( root ) {
			var type = root.getAttribute( 'data-ddk-viewer' );
			var listEl = root.querySelector( '.ddk-viewer__list' );
			var metaEl = root.querySelector( '.ddk-viewer__meta' );
			var checkedEl = root.querySelector( '.ddk-checked-at' );
			var statusEl = root.querySelector( '.ddk-viewer__status' );
			var autoEl = root.querySelector( '.ddk-auto-refresh' );
			var intervalEl = root.querySelector( '.ddk-interval' );
			var refreshBtn = root.querySelector( '.ddk-refresh' );

			var isQuery = type === 'query';
			var action = isQuery ? 'kaihatsu_room_get_query_log' : 'kaihatsu_room_get_debug_log';
			var signature = root.getAttribute( 'data-signature' ) || '';
			var timer = null;
			var loading = false;

			function setStatus( text, isError ) {
				if ( ! statusEl ) {
					return;
				}
				statusEl.textContent = text;
				statusEl.classList.toggle( 'is-error', !! isError );
			}

			function refresh( manual ) {
				if ( loading || ! config.ajaxUrl ) {
					return;
				}
				if ( ! manual && document.hidden ) {
					return;
				}

				loading = true;
				if ( refreshBtn ) {
					refreshBtn.classList.add( 'is-loading' );
				}
				setStatus( '取得中…', false );

				var body = new URLSearchParams();
				body.append( 'action', action );
				body.append( 'nonce', config.nonce || '' );

				fetch( config.ajaxUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
					},
					body: body.toString(),
				} )
					.then( function ( response ) {
						if ( ! response.ok ) {
							throw new Error( 'HTTP ' + response.status );
						}
						return response.json();
					} )
					.then( function ( json ) {
						if ( ! json || ! json.success || ! json.data ) {
							throw new Error(
								( json && json.data && json.data.message ) || '取得に失敗しました'
							);
						}

						var data = json.data;
						var changed = data.signature !== signature;

						if ( changed ) {
							signature = data.signature;
							root.setAttribute( 'data-signature', signature );
							if ( listEl ) {
								listEl.innerHTML = data.html;
								if ( manual ) {
									listEl.scrollTop = 0;
								}
							}
						}

						if ( metaEl && typeof data.meta === 'string' ) {
							metaEl.textContent = data.meta;
						}
						if ( checkedEl && typeof data.checked_at === 'string' ) {
							checkedEl.textContent = data.checked_at;
						}
						setStatus( changed ? '更新しました' : '更新はありません', false );
					} )
					.catch( function ( error ) {
						setStatus( 'エラー: ' + error.message, true );
					} )
					.finally( function () {
						loading = false;
						if ( refreshBtn ) {
							refreshBtn.classList.remove( 'is-loading' );
						}
					} );
			}

			function schedule() {
				if ( timer ) {
					clearInterval( timer );
					timer = null;
				}
				if ( isQuery || ! autoEl || ! autoEl.checked ) {
					return;
				}
				var ms = parseInt( intervalEl ? intervalEl.value : '10000', 10 ) || 10000;
				timer = setInterval( function () {
					refresh( false );
				}, ms );
			}

			if ( refreshBtn ) {
				refreshBtn.addEventListener( 'click', function () {
					refresh( true );
				} );
			}
			if ( ! isQuery && autoEl ) {
				autoEl.addEventListener( 'change', schedule );
			}
			if ( ! isQuery && intervalEl ) {
				intervalEl.addEventListener( 'change', schedule );
			}

			schedule();
		} );
	}

	function initSelect2() {
		var controls = document.querySelectorAll( '[data-ddk-select2]' );

		controls.forEach( function ( root ) {
			var tagsEl = root.querySelector( '.ddk-select2__tags' );
			var searchEl = root.querySelector( '.ddk-select2__search' );
			var dropdownEl = root.querySelector( '.ddk-select2__dropdown' );
			var valuesEl = root.querySelector( '.ddk-select2__values' );
			var name = root.getAttribute( 'data-ddk-name' ) || 'backup_dirs[]';
			var placeholder = root.getAttribute( 'data-ddk-placeholder' ) || '';
			var allowCustom = root.getAttribute( 'data-ddk-allow-custom' ) === '1';
			var options = [];

			if ( ! tagsEl || ! searchEl || ! dropdownEl || ! valuesEl ) {
				return;
			}

			try {
				options = JSON.parse( root.getAttribute( 'data-ddk-options' ) || '[]' );
			} catch ( error ) {
				options = [];
			}
			options = Array.isArray( options ) ? options.map( String ) : [];

			var selected = [];
			valuesEl.querySelectorAll( 'input[type="hidden"]' ).forEach( function ( input ) {
				if ( input.value && selected.indexOf( input.value ) === -1 ) {
					selected.push( input.value );
				}
			} );

			var choices = [];
			var activeIndex = -1;

			function isSelected( value ) {
				return selected.indexOf( value ) !== -1;
			}

			function updatePlaceholder() {
				if ( selected.length ) {
					searchEl.placeholder = allowCustom ? '追加するディレクトリを検索・入力…' : '追加するディレクトリを検索…';
				} else {
					searchEl.placeholder = placeholder;
				}
			}

			function renderTags() {
				tagsEl.innerHTML = '';
				selected.forEach( function ( value ) {
					var tag = document.createElement( 'span' );
					tag.className = 'ddk-select2__tag';

					var label = document.createElement( 'span' );
					label.className = 'ddk-select2__tag-label';
					label.textContent = value;

					var remove = document.createElement( 'button' );
					remove.type = 'button';
					remove.className = 'ddk-select2__remove';
					remove.setAttribute( 'aria-label', value + ' を削除' );
					remove.textContent = '×';
					remove.addEventListener( 'click', function ( event ) {
						event.stopPropagation();
						removeValue( value );
						searchEl.focus();
					} );

					tag.appendChild( label );
					tag.appendChild( remove );
					tagsEl.appendChild( tag );
				} );
				updatePlaceholder();
			}

			function renderValues() {
				valuesEl.innerHTML = '';
				selected.forEach( function ( value ) {
					var input = document.createElement( 'input' );
					input.type = 'hidden';
					input.name = name;
					input.value = value;
					valuesEl.appendChild( input );
				} );
			}

			function highlightActive() {
				dropdownEl.querySelectorAll( '.ddk-select2__option' ).forEach( function ( node, index ) {
					var active = index === activeIndex;
					node.classList.toggle( 'is-active', active );
					if ( active && typeof node.scrollIntoView === 'function' ) {
						node.scrollIntoView( { block: 'nearest' } );
					}
				} );
			}

			function renderDropdown() {
				var query = searchEl.value.trim();
				var lower = query.toLowerCase();
				var matches = options.filter( function ( value ) {
					return ! isSelected( value ) && value.toLowerCase().indexOf( lower ) !== -1;
				} );
				var hiddenCount = Math.max( 0, matches.length - 100 );
				matches = matches.slice( 0, 100 );

				choices = matches.map( function ( value ) {
					return { value: value, custom: false };
				} );

				if ( allowCustom && query !== '' && options.indexOf( query ) === -1 && ! isSelected( query ) ) {
					choices.push( { value: query, custom: true } );
				}

				dropdownEl.innerHTML = '';

				if ( ! choices.length ) {
					var empty = document.createElement( 'div' );
					empty.className = 'ddk-select2__empty';
					empty.textContent = options.length && ! allowCustom && selected.length >= options.length
						? 'すべて選択済みです。'
						: ( allowCustom ? '一致する候補がありません。パスを入力して Enter で追加できます。' : '一致するディレクトリがありません。' );
					dropdownEl.appendChild( empty );
					activeIndex = -1;
					return;
				}

				choices.forEach( function ( choice, index ) {
					var option = document.createElement( 'button' );
					option.type = 'button';
					option.className = 'ddk-select2__option' + ( choice.custom ? ' is-custom' : '' );
					option.textContent = choice.custom ? '追加: ' + choice.value : choice.value;
					option.addEventListener( 'mouseenter', function () {
						activeIndex = index;
						highlightActive();
					} );
					option.addEventListener( 'click', function ( event ) {
						event.preventDefault();
						addValue( choice.value );
					} );
					dropdownEl.appendChild( option );
				} );

				if ( hiddenCount > 0 ) {
					var note = document.createElement( 'div' );
					note.className = 'ddk-select2__note';
					note.textContent = '他 ' + hiddenCount + ' 件（検索で絞り込んでください）';
					dropdownEl.appendChild( note );
				}

				activeIndex = 0;
				highlightActive();
			}

			function openDropdown() {
				if ( dropdownEl.hidden ) {
					dropdownEl.hidden = false;
					root.classList.add( 'is-open' );
				}
				renderDropdown();
			}

			function closeDropdown() {
				dropdownEl.hidden = true;
				root.classList.remove( 'is-open' );
				activeIndex = -1;
			}

			function addValue( value ) {
				value = ( value || '' ).trim();
				if ( ! value || isSelected( value ) ) {
					searchEl.value = '';
					renderDropdown();
					return;
				}
				selected.push( value );
				searchEl.value = '';
				renderTags();
				renderValues();
				openDropdown();
				searchEl.focus();
			}

			function removeValue( value ) {
				selected = selected.filter( function ( item ) {
					return item !== value;
				} );
				renderTags();
				renderValues();
				if ( ! dropdownEl.hidden ) {
					renderDropdown();
				}
			}

			searchEl.addEventListener( 'focus', openDropdown );
			searchEl.addEventListener( 'click', openDropdown );
			searchEl.addEventListener( 'input', openDropdown );
			searchEl.addEventListener( 'keydown', function ( event ) {
				var key = event.key;
				if ( key === 'ArrowDown' || key === 'ArrowUp' ) {
					event.preventDefault();
					if ( dropdownEl.hidden ) {
						openDropdown();
						return;
					}
					if ( ! choices.length ) {
						return;
					}
					if ( key === 'ArrowDown' ) {
						activeIndex = ( activeIndex + 1 ) % choices.length;
					} else {
						activeIndex = ( activeIndex - 1 + choices.length ) % choices.length;
					}
					highlightActive();
					return;
				}
				if ( key === 'Enter' ) {
					event.preventDefault();
					if ( dropdownEl.hidden ) {
						openDropdown();
						return;
					}
					if ( activeIndex >= 0 && choices[ activeIndex ] ) {
						addValue( choices[ activeIndex ].value );
					}
					return;
				}
				if ( key === 'Escape' ) {
					event.preventDefault();
					closeDropdown();
					return;
				}
				if ( key === 'Backspace' && searchEl.value === '' && selected.length ) {
					event.preventDefault();
					removeValue( selected[ selected.length - 1 ] );
				}
			} );

			root.addEventListener( 'click', function ( event ) {
				if ( event.target.closest && ( event.target.closest( '.ddk-select2__remove' ) || event.target.closest( '.ddk-select2__dropdown' ) ) ) {
					return;
				}
				if ( event.target === searchEl ) {
					return;
				}
				searchEl.focus();
				openDropdown();
			} );

			document.addEventListener( 'click', function ( event ) {
				if ( ! root.contains( event.target ) ) {
					closeDropdown();
				}
			} );

			renderTags();
			renderValues();
		} );
	}

	function initDbDump() {
		var form = document.getElementById( 'ddk-db-dump-form' );
		if ( form ) {
			var groups = [
				{ name: 'structure_tables[]', all: '#ddk-db-structure-all', none: '#ddk-db-structure-none' },
				{ name: 'data_tables[]', all: '#ddk-db-data-all', none: '#ddk-db-data-none' }
			];

			groups.forEach( function ( group ) {
				var boxes = form.querySelectorAll( 'input[name="' + group.name + '"]' );
				var selectAll = form.querySelector( group.all );
				var selectNone = form.querySelector( group.none );

				function setAll( checked ) {
					boxes.forEach( function ( box ) {
						box.checked = checked;
					} );
				}

				if ( selectAll ) {
					selectAll.addEventListener( 'click', function () {
						setAll( true );
					} );
				}
				if ( selectNone ) {
					selectNone.addEventListener( 'click', function () {
						setAll( false );
					} );
				}
			} );
		}

		var restoreForm = document.getElementById( 'ddk-db-restore-form' );
		if ( restoreForm ) {
			restoreForm.addEventListener( 'submit', function ( event ) {
				var confirmBox = restoreForm.querySelector( 'input[name="restore_confirm"]' );
				if ( confirmBox && ! confirmBox.checked ) {
					window.alert( '「テーブルを削除してリストアすることを確認しました」にチェックしてください。' );
					event.preventDefault();
					return;
				}
				if ( ! window.confirm( 'アップロードした SQL で対象テーブルを削除してリストアします（実行前に現在のDBバックアップを自動作成します）。続けますか？' ) ) {
					event.preventDefault();
				}
			} );
		}

		document.querySelectorAll( '.ddk-db-restore-saved-form' ).forEach( function ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				var confirmBox = form.querySelector( 'input[name="restore_saved_confirm"]' );
				if ( confirmBox && ! confirmBox.checked ) {
					window.alert( '「テーブルを削除してこのダンプからリストアすることを確認しました」にチェックしてください。' );
					event.preventDefault();
					return;
				}
				var file = form.getAttribute( 'data-ddk-file' ) || '';
				if ( ! window.confirm( '「' + file + '」で対象テーブルを削除してリストアします（実行前に現在のDBバックアップを自動作成します）。続けますか？' ) ) {
					event.preventDefault();
				}
			} );
		} );
	}

	function initBackupExtract() {
		document.querySelectorAll( '.ddk-backup-item' ).forEach( function ( item ) {
			var destinations = item.querySelectorAll( 'input[data-ddk-backup-destination]' );
			destinations.forEach( function ( input ) {
				input.addEventListener( 'input', function () {
					destinations.forEach( function ( other ) {
						if ( other !== input ) {
							other.value = input.value;
						}
					} );
				} );
			} );
		} );

		var forms = document.querySelectorAll( '.ddk-extract-form' );
		forms.forEach( function ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				var original = ( form.getAttribute( 'data-ddk-original' ) || '' ).replace( /\\/g, '/' );
				var input = form.querySelector( 'input[name="backup_destination"]' );
				var isUpload = '1' === form.getAttribute( 'data-ddk-upload' );

				if ( original && input ) {
					var destination = String( input.value || '' ).trim().replace( /\\/g, '/' );
					while ( 0 === destination.indexOf( './' ) ) {
						destination = destination.slice( 2 );
					}
					destination = destination.replace( /\/+$/, '' );
					if ( '' === destination ) {
						destination = original;
					}
					if ( '/' === destination ) {
						destination = '.';
					}
					if ( destination === original ) {
						var label = '.' === original ? 'WordPress ルート' : original;
						if ( ! window.confirm( '元のディレクトリ（' + label + '）に展開します。既存のファイルは上書きされます。続けますか？' ) ) {
							event.preventDefault();
							return;
						}
						var overwrite = form.querySelector( 'input[name="backup_overwrite"]' );
						if ( overwrite ) {
							overwrite.checked = true;
						}
					}
				}

				if ( isUpload ) {
					var fileInput = form.querySelector( 'input[name="backup_upload"]' );
					if ( ! fileInput || ! fileInput.files || ! fileInput.files.length ) {
						window.alert( 'アップロードする ZIP ファイルを選択してください。' );
						event.preventDefault();
						return;
					}
					if ( ! window.confirm( 'アップロードした ZIP で「' + fileInput.files[ 0 ].name + '」を上書きします。続けますか？' ) ) {
						event.preventDefault();
					}
				}
			} );
		} );
	}

	function initDbAnonymizeRules() {
		var form = document.getElementById( 'ddk-db-anonymize-rules-form' );
		var tbody = form ? form.querySelector( 'tbody' ) : null;
		var template = document.getElementById( 'ddk-anonymize-rule-template' );
		var addButton = document.getElementById( 'ddk-add-anonymize-rule' );
		if ( ! form || ! tbody || ! template || ! addButton ) {
			return;
		}
		var nextIndex = tbody.querySelectorAll( '.ddk-anonymize-rule-row' ).length;

		function syncRandomState( row ) {
			var random = row.querySelector( 'input[name$="[random]"]' );
			var data = row.querySelector( 'input[name$="[replace_data]"]' );
			if ( random && data ) {
				data.disabled = random.checked;
			}
		}

		tbody.querySelectorAll( '.ddk-anonymize-rule-row' ).forEach( syncRandomState );
		tbody.addEventListener( 'change', function ( event ) {
			var target = event.target;
			if ( target && target.matches && target.matches( 'input[name$="[random]"]' ) ) {
				var row = target.closest( '.ddk-anonymize-rule-row' );
				if ( row ) {
					syncRandomState( row );
				}
			}
		} );

		addButton.addEventListener( 'click', function () {
			var holder = document.createElement( 'tbody' );
			holder.innerHTML = template.innerHTML.replace( /__INDEX__/g, String( nextIndex++ ) ).trim();
			var row = holder.querySelector( '.ddk-anonymize-rule-row' );
			if ( row ) {
				tbody.appendChild( row );
				syncRandomState( row );
			}
		} );

		form.addEventListener( 'click', function ( event ) {
			var remove = event.target.closest ? event.target.closest( '.ddk-remove-anonymize-rule' ) : null;
			if ( ! remove ) {
				return;
			}
			var row = remove.closest( '.ddk-anonymize-rule-row' );
			if ( row && row.parentNode ) {
				row.parentNode.removeChild( row );
			}
		} );
	}

	function initErrorReportingBuilder() {
		var root = document.getElementById( 'ddk-error-reporting-builder' );
		if ( ! root ) {
			return;
		}
		var input = document.getElementById( 'ddk-error-reporting' );
		var preset = document.getElementById( 'ddk-error-reporting-preset' );
		var intEl = document.getElementById( 'ddk-error-reporting-int' );
		var codeEl = document.getElementById( 'ddk-error-reporting-code' );
		var errorEl = document.getElementById( 'ddk-error-reporting-error' );
		if ( ! input || ! intEl || ! codeEl || ! errorEl ) {
			return;
		}
		var form = root.closest( 'form' );
		var submitButtons = form ? Array.prototype.slice.call( form.querySelectorAll( 'button[type="submit"], input[type="submit"]' ) ) : [];
		var allMask = parseInt( root.getAttribute( 'data-all-mask' ), 10 ) || 32767;
		var baseMask = parseInt( root.getAttribute( 'data-base-mask' ), 10 ) || 0;
		var checkboxes = Array.prototype.slice.call( root.querySelectorAll( '.ddk-error-reporting-constant' ) );
		var constants = { E_ALL: allMask };
		checkboxes.forEach( function ( checkbox ) {
			constants[ checkbox.getAttribute( 'data-name' ) ] = parseInt( checkbox.value, 10 );
		} );
		var presets = [];
		if ( preset ) {
			Array.prototype.slice.call( preset.options ).forEach( function ( option ) {
				if ( 'custom' !== option.value ) {
					presets.push( { key: option.value, expression: option.getAttribute( 'data-expression' ) || '' } );
				}
			} );
		}

		function evaluateExpression( expression ) {
			var tokens = [];
			var text = String( expression || '' );
			var i = 0;
			while ( i < text.length ) {
				var ch = text.charAt( i );
				if ( /\s/.test( ch ) ) {
					i++;
					continue;
				}
				if ( /[0-9]/.test( ch ) ) {
					var numStart = i;
					while ( i < text.length && /[0-9]/.test( text.charAt( i ) ) ) {
						i++;
					}
					var numText = text.slice( numStart, i );
					var num = parseInt( numText, 10 );
					if ( numText.length > 10 || num > 2147483647 ) {
						throw new Error( '数値が大きすぎます。' );
					}
					tokens.push( { type: 'num', value: num } );
					continue;
				}
				if ( /[A-Za-z_]/.test( ch ) ) {
					var nameStart = i;
					while ( i < text.length && /[A-Za-z0-9_]/.test( text.charAt( i ) ) ) {
						i++;
					}
					var name = text.slice( nameStart, i ).toUpperCase();
					if ( 'ERROR_REPORTING' === name ) {
						var j = i;
						while ( j < text.length && /\s/.test( text.charAt( j ) ) ) {
							j++;
						}
						if ( '(' !== text.charAt( j ) ) {
							throw new Error( 'error_reporting() の書き方が不正です。' );
						}
						j++;
						while ( j < text.length && /\s/.test( text.charAt( j ) ) ) {
							j++;
						}
						if ( ')' !== text.charAt( j ) ) {
							throw new Error( 'error_reporting() の書き方が不正です。' );
						}
						i = j + 1;
						tokens.push( { type: 'base', value: baseMask } );
						continue;
					}
					tokens.push( { type: 'const', value: name } );
					continue;
				}
				if ( '&|^~()'.indexOf( ch ) !== -1 ) {
					tokens.push( { type: 'op', value: ch } );
					i++;
					continue;
				}
				throw new Error( '使用できない文字が含まれています（使える演算子: & | ^ ~ ( )）' );
			}
			if ( ! tokens.length ) {
				throw new Error( '式を入力してください。' );
			}
			var index = 0;
			function parsePrimary() {
				if ( index >= tokens.length ) {
					throw new Error( '式が不正です。' );
				}
				var token = tokens[ index++ ];
				if ( 'num' === token.type || 'base' === token.type ) {
					return token.value;
				}
				if ( 'const' === token.type ) {
					if ( Object.prototype.hasOwnProperty.call( constants, token.value ) ) {
						return constants[ token.value ];
					}
					throw new Error( '未知の定数です: ' + token.value );
				}
				if ( 'op' === token.type && '(' === token.value ) {
					var value = parseOr();
					if ( index >= tokens.length || tokens[ index ].type !== 'op' || tokens[ index ].value !== ')' ) {
						throw new Error( '括弧が閉じられていません。' );
					}
					index++;
					return value;
				}
				throw new Error( '式が不正です。' );
			}
			function parseUnary() {
				if ( index < tokens.length && tokens[ index ].type === 'op' && tokens[ index ].value === '~' ) {
					index++;
					return ~parseUnary();
				}
				return parsePrimary();
			}
			function parseAnd() {
				var value = parseUnary();
				while ( index < tokens.length && tokens[ index ].type === 'op' && tokens[ index ].value === '&' ) {
					index++;
					value &= parseUnary();
				}
				return value;
			}
			function parseXor() {
				var value = parseAnd();
				while ( index < tokens.length && tokens[ index ].type === 'op' && tokens[ index ].value === '^' ) {
					index++;
					value ^= parseAnd();
				}
				return value;
			}
			function parseOr() {
				var value = parseXor();
				while ( index < tokens.length && tokens[ index ].type === 'op' && tokens[ index ].value === '|' ) {
					index++;
					value |= parseXor();
				}
				return value;
			}
			var result = parseOr();
			if ( index !== tokens.length ) {
				throw new Error( '式が不正です。' );
			}
			return result & allMask;
		}

		function availableCheckboxes() {
			return checkboxes.filter( function ( checkbox ) {
				return ! checkbox.disabled;
			} );
		}

		function expressionFromCheckboxes() {
			var active = availableCheckboxes();
			var checked = [];
			var unchecked = [];
			active.forEach( function ( checkbox ) {
				if ( checkbox.checked ) {
					checked.push( checkbox.getAttribute( 'data-name' ) );
				} else {
					unchecked.push( checkbox.getAttribute( 'data-name' ) );
				}
			} );
			if ( ! checked.length ) {
				return '0';
			}
			if ( ! unchecked.length ) {
				return 'E_ALL';
			}
			if ( checked.length > unchecked.length ) {
				return 'E_ALL & ' + unchecked.map( function ( name ) {
					return '~' + name;
				} ).join( ' & ' );
			}
			return checked.join( ' | ' );
		}

		function setInvalidState( message ) {
			errorEl.textContent = message;
			input.setAttribute( 'aria-invalid', 'true' );
			input.setCustomValidity( message );
			submitButtons.forEach( function ( button ) {
				button.disabled = true;
			} );
		}

		function clearInvalidState() {
			errorEl.textContent = '';
			input.setAttribute( 'aria-invalid', 'false' );
			input.setCustomValidity( '' );
			submitButtons.forEach( function ( button ) {
				button.disabled = false;
			} );
		}

		function renderFromExpression( expression ) {
			var mask = evaluateExpression( expression );
			clearInvalidState();
			intEl.textContent = String( mask );
			codeEl.textContent = 'error_reporting(' + ( expression.trim() || '0' ) + ');';
			checkboxes.forEach( function ( checkbox ) {
				if ( checkbox.disabled ) {
					checkbox.checked = false;
					return;
				}
				var bit = parseInt( checkbox.value, 10 );
				checkbox.checked = ( mask & bit ) === bit;
			} );
			if ( preset ) {
				var matched = 'custom';
				presets.forEach( function ( item ) {
					if ( 'custom' !== matched ) {
						return;
					}
					if ( item.expression === expression.trim() ) {
						matched = item.key;
						return;
					}
					if ( 'exclude_warning' === item.key ) {
						return;
					}
					try {
						if ( evaluateExpression( item.expression ) === mask ) {
							matched = item.key;
						}
					} catch ( e ) {
						// Ignore invalid preset expression.
					}
				} );
				preset.value = matched;
			}
		}

		function applyInput() {
			try {
				renderFromExpression( input.value );
				return true;
			} catch ( e ) {
				setInvalidState( e.message );
				return false;
			}
		}

		input.addEventListener( 'input', function () {
			applyInput();
		} );

		if ( preset ) {
			preset.addEventListener( 'change', function () {
				var option = preset.options[ preset.selectedIndex ];
				if ( ! option || 'custom' === option.value ) {
					return;
				}
				input.value = option.getAttribute( 'data-expression' ) || '';
				applyInput();
			} );
		}

		checkboxes.forEach( function ( checkbox ) {
			checkbox.addEventListener( 'change', function () {
				if ( checkbox.disabled ) {
					checkbox.checked = false;
					return;
				}
				input.value = expressionFromCheckboxes();
				applyInput();
			} );
		} );

		Array.prototype.slice.call( root.querySelectorAll( '.ddk-error-operator' ) ).forEach( function ( button ) {
			button.addEventListener( 'click', function () {
				var op = button.getAttribute( 'data-operator' );
				var start = typeof input.selectionStart === 'number' ? input.selectionStart : input.value.length;
				var end = typeof input.selectionEnd === 'number' ? input.selectionEnd : start;
				if ( '(' === op ) {
					input.value = input.value.slice( 0, start ) + '()' + input.value.slice( end );
					input.focus();
					input.setSelectionRange( start + 1, start + 1 );
				} else if ( ')' === op ) {
					input.value = input.value.slice( 0, start ) + ')' + input.value.slice( end );
					input.focus();
					input.setSelectionRange( start + 1, start + 1 );
				} else {
					var insert = ' ' + op + ' ';
					input.value = input.value.slice( 0, start ) + insert + input.value.slice( end );
					input.focus();
					input.setSelectionRange( start + insert.length, start + insert.length );
				}
				applyInput();
			} );
		} );

		if ( form ) {
			form.addEventListener(
				'submit',
				function ( event ) {
					if ( ! applyInput() ) {
						event.preventDefault();
						event.stopImmediatePropagation();
						input.focus();
					}
				},
				true
			);
		}

		applyInput();
	}

	function initTestLoginGuard() {
		var enabled = document.getElementById( 'ddk-test-login-enabled' );
		var password = document.getElementById( 'ddk-test-login-password' );
		if ( ! enabled || ! password ) {
			return;
		}
		var form = enabled.closest( 'form' );

		function updateState() {
			var wrap = enabled.closest( '.ddk-switch' );
			var state = wrap ? wrap.querySelector( '.ddk-switch__state' ) : null;
			if ( state ) {
				state.textContent = enabled.checked ? 'ON' : 'OFF';
			}
		}

		function showPasswordRequired() {
			enabled.checked = false;
			updateState();
			window.alert( 'テスト用パスワードを入力するとログインフィルターを ON にできます。' );
		}

		enabled.addEventListener( 'change', function () {
			if ( enabled.checked && '' === password.value.trim() ) {
				showPasswordRequired();
			}
		} );

		password.addEventListener( 'input', function () {
			if ( enabled.checked && '' === password.value.trim() ) {
				enabled.checked = false;
				updateState();
			}
		} );

		if ( form ) {
			form.addEventListener( 'submit', function ( event ) {
				if ( enabled.checked && '' === password.value.trim() ) {
					event.preventDefault();
					showPasswordRequired();
				}
			} );
		}
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		initSwitches();
		initViewers();
		initSelect2();
		initDbDump();
		initDbAnonymizeRules();
		initErrorReportingBuilder();
		initBackupExtract();
		initTestLoginGuard();
	} );
} )();
