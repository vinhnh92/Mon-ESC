/**
 * Bộ cấu hình gia công thanh nhôm — nhiều bảng, mỗi bảng là một loại thanh (chiều dài, lỗ khoan,
 * taro, số thanh). Khách thêm / nhân bản / xoá / thu gọn từng bảng, rồi thêm cả bộ vào giỏ một lần.
 * Công thức calc() phải khớp với NDH_Gia_Cong::calc() trong PHP (PHP là nơi tính giá thật).
 */
( function () {
	var root = document.querySelector( '.ndh-config' );
	if ( ! root ) {
		return;
	}
	var cfg = JSON.parse( root.getAttribute( 'data-config' ) );
	var form = root.closest( 'form' );
	var barsEl = root.querySelector( '.ndh-bars' );
	var barTpl = root.querySelector( '.ndh-bar-tpl' );
	var holeTpl = root.querySelector( '.ndh-hole-tpl' );
	var setRows = root.querySelector( '.ndh-set__rows' );
	var setSum = root.querySelector( '.ndh-set__sum' );
	var setError = root.querySelector( '.ndh-set__error' );
	var SVGNS = 'http://www.w3.org/2000/svg';
	// Chỉ số dùng trong tên trường — chỉ cần không trùng; thứ tự hiển thị đánh số lại riêng.
	var barSeq = barsEl.children.length;
	var holeSeq = 1000;

	if ( form ) {
		form.classList.add( 'ndh-form' ); // CSS ẩn ô số lượng mặc định — mỗi bảng có ô "Số thanh" riêng.
	}

	var money = function ( n ) {
		return new Intl.NumberFormat( 'vi-VN' ).format( Math.round( n ) ) + ' ₫';
	};
	var num = function ( v ) {
		var n = parseFloat( String( v ).replace( ',', '.' ) );
		return isNaN( n ) ? 0 : n;
	};
	var fmt = function ( n ) {
		return new Intl.NumberFormat( 'vi-VN', { maximumFractionDigits: 1 } ).format( n );
	};
	var cards = function () {
		return Array.prototype.filter.call( barsEl.children, function ( c ) {
			return c.classList.contains( 'ndh-bar-card' );
		} );
	};
	var q = function ( card, sel ) {
		return card.querySelector( sel );
	};

	/* ------------------------------------------------------------ Mã nhôm (sản phẩm đại diện nhiều mã) */

	var variants = cfg.variants || [];
	var variantOf = function ( code ) {
		return variants.filter( function ( v ) {
			return v.code === code;
		} )[ 0 ] || null;
	};
	/** Cấu hình áp cho một thanh (giống with_variant() bên PHP). */
	var cfgOf = function ( spec ) {
		var v = variantOf( spec.variant );
		return v ? { price_m: v.price_m, tap_sizes: v.tap_sizes, label: v.label } : { price_m: cfg.price_m, tap_sizes: cfg.tap_sizes, label: '' };
	};
	/** Lỗ chỉ khoan ở Mặt 2 (mặt hẹp, 1 rãnh): khoá ô chọn rãnh. */
	function syncSlot( row ) {
		var s = row && row.querySelector( '.ndh-hole__slot' );
		if ( s ) {
			s.disabled = row.querySelector( '.ndh-hole__face' ).value === '2';
		}
	}

	/** Đổi mã: dựng lại danh sách cỡ taro theo mã, giữ cỡ đang chọn nếu mã mới vẫn có; hiện thông số mã. */
	function syncVariant( card ) {
		var sel = q( card, '.ndh-variant' );
		if ( ! sel ) {
			return;
		}
		var v = variantOf( sel.value );
		var info = q( card, '.ndh-variant__info' );
		if ( info ) {
			info.textContent = v ? [ v.slot && 'Rãnh ' + v.slot, v.center_hole && 'lỗ tâm ' + v.center_hole, v.finish ].filter( Boolean ).join( ' · ' ) : '';
		}
		card.querySelectorAll( '.ndh-tap' ).forEach( function ( t ) {
			var keep = t.value;
			while ( t.options.length > 1 ) {
				t.remove( 1 );
			}
			( v ? v.tap_sizes : cfg.tap_sizes ).forEach( function ( s ) {
				t.add( new Option( s, s ) );
			} );
			t.value = Array.prototype.some.call( t.options, function ( o ) {
				return o.value === keep;
			} ) ? keep : '';
		} );
	}

	/* ------------------------------------------------------------ Đọc & tính một thanh */

	function readSpec( card ) {
		var holes = [];
		card.querySelectorAll( '.ndh-hole' ).forEach( function ( row ) {
			var pos = row.querySelector( '.ndh-hole__pos' );
			if ( pos.value !== '' ) {
				var slotSel = row.querySelector( '.ndh-hole__slot' );
				holes.push( { el: pos, pos: num( pos.value ), face: row.querySelector( '.ndh-hole__face' ).value, slot: slotSel && ! slotSel.disabled ? slotSel.value : '1', dia: String( ( row.querySelector( 'select[name*="[dia]"]' ) || {} ).value || '' ) } );
			}
		} );
		var val = function ( sel ) {
			var e = q( card, sel );
			return e ? e.value : '';
		};
		return {
			variant: val( '.ndh-variant' ),
			len: num( val( '.ndh-len' ) ),
			qty: Math.max( 1, parseInt( val( '.ndh-qty' ), 10 ) || 1 ),
			holes: holes,
			tapA: val( '.ndh-tap-a' ),
			tapB: val( '.ndh-tap-b' ),
			holeA: val( '.ndh-taphole-a' ) || '1',
			holeB: val( '.ndh-taphole-b' ) || '1'
		};
	}

	/**
	 * Số lỗ tính phí (phải khớp drill_count() bên PHP): "Cả 2 mặt" = Mặt 1 + Mặt 2;
	 * trên Mặt 1 của thanh 2 rãnh, "Cả 2 rãnh" = 2 lỗ.
	 */
	function drillCount( spec ) {
		return spec.holes.reduce( function ( n, h ) {
			var f = String( h.face );
			return n + ( f !== '2' ? ( String( h.slot ) === '3' ? 2 : 1 ) : 0 ) + ( f !== '1' ? 1 : 0 );
		}, 0 );
	}

	/** Số lỗ taro tính phí: mỗi đầu 1 lỗ, "Cả 2 lỗ" tâm = 2 (khớp tap_count() bên PHP). */
	function tapCount( spec ) {
		var one = function ( size, hole ) {
			return size ? ( cfg.slots > 1 && String( hole ) === '3' ? 2 : 1 ) : 0;
		};
		return one( spec.tapA, spec.holeA ) + one( spec.tapB, spec.holeB );
	}

	var CORE = { '1': 'lỗ 1', '2': 'lỗ 2', '3': '2 lỗ' };
	/** "M6" hoặc "M6 lỗ 1" (thanh 2 rãnh). */
	var tapText = function ( size, hole ) {
		return size + ( cfg.slots > 1 ? ' ' + CORE[ String( hole ) ] : '' );
	};

	function calc( spec ) {
		var parts = {
			material: cfgOf( spec ).price_m * spec.len / 1000,
			drill: drillCount( spec ) * cfg.drill_fee,
			tap: tapCount( spec ) * cfg.tap_fee
		};
		var sum = parts.material + parts.drill + parts.tap;
		return { parts: parts, total: Math.ceil( sum / 100 ) * 100 };
	}

	/** Trả về danh sách lỗi của thanh; đánh dấu ô sai. */
	function validate( card, spec ) {
		var errs = [];
		var lenInput = q( card, '.ndh-len' );
		var lenOk = spec.len >= cfg.min_len && spec.len <= cfg.max_len;
		if ( ! lenInput.value ) {
			errs.push( 'chưa nhập chiều dài' );
		} else if ( ! lenOk ) {
			errs.push( 'chiều dài phải từ ' + fmt( cfg.min_len ) + ' đến ' + fmt( cfg.max_len ) + ' mm' );
		}
		lenInput.classList.toggle( 'is-invalid', !! lenInput.value && ! lenOk );
		var badHole = false;
		spec.holes.forEach( function ( h ) {
			var ok = h.pos >= cfg.edge_min && h.pos <= spec.len - cfg.edge_min;
			h.el.classList.toggle( 'is-invalid', ! ok );
			badHole = badHole || ! ok;
		} );
		if ( badHole ) {
			errs.push( 'lỗ khoan phải cách hai đầu thanh ít nhất ' + cfg.edge_min + ' mm' );
		}
		if ( spec.holes.length > cfg.max_holes ) {
			errs.push( 'tối đa ' + cfg.max_holes + ' lỗ' );
		}
		return errs;
	}

	function el( name, attrs, text ) {
		var n = document.createElementNS( SVGNS, name );
		Object.keys( attrs ).forEach( function ( k ) {
			n.setAttribute( k, attrs[ k ] );
		} );
		if ( text ) {
			n.textContent = text;
		}
		return n;
	}

	/**
	 * Sơ đồ 2 hình chiếu: mỗi hình có các lỗ khoan ở mặt đó (lỗ "cả 2 mặt" hiện ở cả hai).
	 * Lỗ "6+8" vẽ 2 vòng đồng tâm (lỗ xuyên tâm + lỗ trên cạnh cài).
	 */
	function draw( card, spec ) {
		var svg = q( card, '.ndh-diagram__svg' );
		while ( svg.firstChild ) {
			svg.removeChild( svg.firstChild );
		}
		var x0 = 66, x1 = 334;
		// slots: số rãnh trên mặt đang vẽ (Mặt 1 của thanh 2040 có 2 rãnh).
		var view = function ( oy, title, holes, slots ) {
			var y0 = oy + ( slots > 1 ? 17 : 20 ), y1 = oy + ( slots > 1 ? 45 : 42 ), cy = ( y0 + y1 ) / 2;
			var lanes = slots > 1 ? { '1': [ cy - 6 ], '2': [ cy + 6 ], '3': [ cy - 6, cy + 6 ] } : null;
			svg.appendChild( el( 'text', { x: 2, y: cy + 5, class: 'ndh-svg-face' }, title ) );
			svg.appendChild( el( 'rect', { x: x0, y: y0, width: x1 - x0, height: y1 - y0, rx: 2, class: 'ndh-svg-bar' } ) );
			( lanes ? [ cy - 6, cy + 6 ] : [ cy ] ).forEach( function ( ly ) {
				svg.appendChild( el( 'line', { x1: x0, y1: ly, x2: x1, y2: ly, class: 'ndh-svg-slot' } ) );
			} );
			svg.appendChild( el( 'text', { x: x0 - 6, y: cy + 5, class: 'ndh-svg-end', 'text-anchor': 'end' }, 'A' ) );
			svg.appendChild( el( 'text', { x: x1 + 6, y: cy + 5, class: 'ndh-svg-end' }, 'B' ) );
			[ [ spec.tapA, x0, 1, 'start', spec.holeA ], [ spec.tapB, x1, -1, 'end', spec.holeB ] ].forEach( function ( t ) {
				if ( ! t[ 0 ] ) {
					return;
				}
				for ( var i = 0; i < 4; i++ ) {
					svg.appendChild( el( 'line', { x1: t[ 1 ] + t[ 2 ] * ( 3 + i * 4 ), y1: y0 + 5, x2: t[ 1 ] + t[ 2 ] * ( 7 + i * 4 ), y2: y1 - 5, class: 'ndh-svg-thread' } ) );
				}
				svg.appendChild( el( 'text', { x: t[ 1 ], y: oy + 13, class: 'ndh-svg-tap', 'text-anchor': t[ 3 ] }, tapText( t[ 0 ], t[ 4 ] ) ) );
			} );
			if ( ! spec.len ) {
				return;
			}
			if ( ! holes.length ) {
				svg.appendChild( el( 'text', { x: ( x0 + x1 ) / 2, y: y1 + 15, class: 'ndh-svg-none', 'text-anchor': 'middle' }, 'không khoan' ) );
			}
			holes.forEach( function ( h ) {
				var x = x0 + ( x1 - x0 ) * Math.min( Math.max( h.pos / spec.len, 0 ), 1 );
				var bad = h.el.classList.contains( 'is-invalid' );
				var cls = bad ? 'ndh-svg-hole is-bad' : 'ndh-svg-hole';
				( lanes ? lanes[ String( h.slot ) ] || lanes[ '1' ] : [ cy ] ).forEach( function ( hy ) {
					if ( h.dia.indexOf( '+' ) > -1 ) {
						svg.appendChild( el( 'circle', { cx: x, cy: hy, r: lanes ? 5.5 : 7, class: cls } ) );
					}
					svg.appendChild( el( 'circle', { cx: x, cy: hy, r: lanes ? 3.5 : 4.5, class: cls } ) );
				} );
				svg.appendChild( el( 'text', { x: x, y: y1 + 15, class: 'ndh-svg-dim', 'text-anchor': 'middle' }, String( h.pos ) ) );
			} );
		};
		var on = function ( face ) {
			return spec.holes.filter( function ( h ) {
				return String( h.face ) === face || String( h.face ) === '3';
			} );
		};
		view( 0, 'Mặt 1', on( '1' ), cfg.slots );
		view( 68, 'Mặt 2', on( '2' ).map( function ( h ) {
			return Object.assign( {}, h, { slot: '1' } ); // Mặt 2 (mặt hẹp) chỉ có 1 rãnh
		} ), 1 );
		svg.appendChild( el( 'text', { x: 180, y: 148, class: 'ndh-svg-len', 'text-anchor': 'middle' },
			spec.len > 0 ? 'L = ' + spec.len + ' mm · Mặt 2 vuông góc Mặt 1' : 'Nhập chiều dài để xem sơ đồ' ) );
	}

	/** Mô tả ngắn hiện trên đầu bảng (thấy được cả khi thu gọn). */
	function brief( spec ) {
		if ( ! spec.len ) {
			return 'chưa nhập chiều dài';
		}
		var b = [ fmt( spec.len ) + ' mm' ];
		if ( variants.length ) {
			b.unshift( cfgOf( spec ).label );
		}
		if ( spec.holes.length ) {
			b.push( drillCount( spec ) + ' lỗ' );
		}
		var taps = [ spec.tapA && 'A ' + tapText( spec.tapA, spec.holeA ), spec.tapB && 'B ' + tapText( spec.tapB, spec.holeB ) ].filter( Boolean );
		if ( taps.length ) {
			b.push( 'taro ' + taps.join( ', ' ) );
		}
		return b.join( ' · ' ) + ' · ×' + spec.qty;
	}

	function updateCard( card, n ) {
		var spec = readSpec( card );
		var errs = validate( card, spec );
		draw( card, spec );
		q( card, '.ndh-bar-card__no' ).textContent = n;
		q( card, '.ndh-bar-card__brief' ).textContent = brief( spec );
		var rowsEl = q( card, '.ndh-summary__rows' );
		rowsEl.innerHTML = '';
		card.classList.toggle( 'has-error', errs.length > 0 && !! spec.len );
		if ( errs.length ) {
			q( card, '.ndh-total' ).textContent = '—';
			q( card, '.ndh-grand' ).textContent = '';
			q( card, '.ndh-bar-card__price' ).textContent = '';
			return { n: n, spec: spec, errs: errs, total: 0 };
		}
		var r = calc( spec );
		var rows = [
			[ 'Nhôm ' + ( variants.length ? cfgOf( spec ).label + ' ' : '' ) + fmt( spec.len ) + ' mm × ' + money( cfgOf( spec ).price_m ) + '/m', r.parts.material ]
		];
		if ( spec.holes.length ) {
			rows.push( [ 'Khoan ' + drillCount( spec ) + ' lỗ', r.parts.drill ] );
		}
		var taps = tapCount( spec );
		if ( taps ) {
			rows.push( [ 'Taro ' + taps + ( cfg.slots > 1 ? ' lỗ' : ' đầu' ), r.parts.tap ] );
		}
		rows.forEach( function ( row ) {
			var d = document.createElement( 'div' );
			d.innerHTML = '<span></span><span></span>';
			d.children[ 0 ].textContent = row[ 0 ];
			d.children[ 1 ].textContent = money( row[ 1 ] );
			rowsEl.appendChild( d );
		} );
		q( card, '.ndh-total' ).textContent = money( r.total );
		q( card, '.ndh-grand' ).textContent = spec.qty > 1 ? spec.qty + ' thanh: ' + money( r.total * spec.qty ) : '';
		q( card, '.ndh-bar-card__price' ).textContent = money( r.total * spec.qty );
		return { n: n, spec: spec, errs: [], total: r.total * spec.qty };
	}

	function updateAll() {
		var list = cards();
		var results = list.map( function ( c, i ) {
			return updateCard( c, i + 1 );
		} );
		list.forEach( function ( c ) {
			q( c, '.ndh-bar-card__remove' ).hidden = list.length < 2;
		} );
		setRows.innerHTML = '';
		var sum = 0, pieces = 0, ok = true;
		results.forEach( function ( r ) {
			var d = document.createElement( 'div' );
			d.innerHTML = '<span></span><span></span>';
			d.children[ 0 ].textContent = 'Thanh ' + r.n + ': ' + ( variants.length ? cfgOf( r.spec ).label + ' ' : '' ) + ( r.spec.len ? fmt( r.spec.len ) + ' mm × ' + r.spec.qty : 'chưa nhập' );
			d.children[ 1 ].textContent = r.errs.length ? '—' : money( r.total );
			setRows.appendChild( d );
			sum += r.total;
			pieces += r.spec.qty;
			ok = ok && ! r.errs.length;
		} );
		setSum.textContent = ok ? money( sum ) : '—';
		root.querySelector( '.ndh-set__pieces' ).textContent = results.length + ' loại · ' + pieces + ' thanh';
		if ( ok ) {
			setError.hidden = true;
		}
		return results;
	}

	/* ------------------------------------------------------------ Thêm / bớt / thu gọn */

	function setOpen( card, open ) {
		q( card, '.ndh-bar-card__body' ).hidden = ! open;
		q( card, '.ndh-bar-card__toggle' ).setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		card.classList.toggle( 'is-collapsed', ! open );
	}

	function addHole( card, values ) {
		var list = q( card, '.ndh-holes__list' );
		if ( ! list || ! holeTpl ) {
			return null;
		}
		var wrap = document.createElement( 'div' );
		wrap.innerHTML = holeTpl.innerHTML.replace( /__b__/g, card.getAttribute( 'data-b' ) ).replace( /__i__/g, String( holeSeq++ ) ).trim();
		var row = wrap.firstChild;
		if ( values ) {
			row.querySelector( '.ndh-hole__pos' ).value = values.pos;
			row.querySelectorAll( 'select' )[ 0 ].value = values.dia;
			row.querySelector( '.ndh-hole__face' ).value = values.face;
				if ( row.querySelector( '.ndh-hole__slot' ) && values.slot ) {
					row.querySelector( '.ndh-hole__slot' ).value = values.slot;
				}
			}
			syncSlot( row );
		list.appendChild( row );
		return row;
	}

	function newCard( from ) {
		var b = String( barSeq++ );
		var wrap = document.createElement( 'div' );
		wrap.innerHTML = barTpl.innerHTML.replace( /__b__/g, b ).trim();
		var card = wrap.firstChild;
		card.setAttribute( 'data-b', b );
		if ( from ) {
			if ( q( from, '.ndh-variant' ) ) {
				q( card, '.ndh-variant' ).value = q( from, '.ndh-variant' ).value;
			}
			syncVariant( card );
			[ '.ndh-len', '.ndh-qty', '.ndh-tap-a', '.ndh-tap-b', '.ndh-taphole-a', '.ndh-taphole-b', '.ndh-note' ].forEach( function ( sel ) {
				var src = q( from, sel ), dst = q( card, sel );
				if ( src && dst ) {
					dst.value = src.value;
				}
			} );
			from.querySelectorAll( '.ndh-hole' ).forEach( function ( row ) {
				addHole( card, {
					pos: row.querySelector( '.ndh-hole__pos' ).value,
					dia: row.querySelectorAll( 'select' )[ 0 ].value,
					face: row.querySelector( '.ndh-hole__face' ).value,
					slot: ( row.querySelector( '.ndh-hole__slot' ) || {} ).value
				} );
			} );
		}
		return card;
	}

	// Gắn chỉ số tên trường cho các bảng do server vẽ sẵn (ndh_bars[0], ndh_bars[1]…).
	cards().forEach( function ( c, i ) {
		c.setAttribute( 'data-b', String( i ) );
	} );

	root.querySelector( '.ndh-add-bar' ).addEventListener( 'click', function () {
		if ( cards().length >= 50 ) {
			return;
		}
		// Thu gọn các bảng đã nhập xong cho gọn, mở bảng mới.
		updateAll().forEach( function ( r, i ) {
			if ( ! r.errs.length ) {
				setOpen( cards()[ i ], false );
			}
		} );
		var card = newCard( null );
		var last = cards()[ cards().length - 1 ];
		if ( last && q( last, '.ndh-variant' ) ) {
			q( card, '.ndh-variant' ).value = q( last, '.ndh-variant' ).value; // thanh mới cùng mã với thanh trước
		}
		syncVariant( card );
		barsEl.appendChild( card );
		updateAll();
		q( card, '.ndh-len' ).focus();
	} );

	barsEl.addEventListener( 'click', function ( e ) {
		var t = e.target.closest( 'button' );
		if ( ! t ) {
			return;
		}
		var card = t.closest( '.ndh-bar-card' );
		if ( t.classList.contains( 'ndh-bar-card__toggle' ) ) {
			setOpen( card, card.classList.contains( 'is-collapsed' ) );
		} else if ( t.classList.contains( 'ndh-bar-card__copy' ) ) {
			setOpen( card, false );
			var copy = newCard( card );
			card.after( copy );
			updateAll();
			q( copy, '.ndh-len' ).focus();
		} else if ( t.classList.contains( 'ndh-bar-card__remove' ) ) {
			if ( cards().length > 1 && window.confirm( 'Xoá Thanh ' + q( card, '.ndh-bar-card__no' ).textContent + '?' ) ) {
				card.remove();
				updateAll();
			}
		} else if ( t.classList.contains( 'ndh-add-hole' ) ) {
			if ( card.querySelectorAll( '.ndh-hole' ).length < cfg.max_holes ) {
				addHole( card ).querySelector( '.ndh-hole__pos' ).focus();
				updateAll();
			}
		} else if ( t.classList.contains( 'ndh-add-even' ) ) {
			var len = num( q( card, '.ndh-len' ).value );
			if ( ! len ) {
				q( card, '.ndh-len' ).focus();
				return;
			}
			var n = parseInt( window.prompt( 'Số lỗ cần chia đều?', '3' ), 10 );
			if ( ! n || n < 1 ) {
				return;
			}
			var m = num( window.prompt( 'Lỗ đầu/cuối cách đầu thanh bao nhiêu mm?', '20' ) );
			n = Math.min( n, cfg.max_holes );
			q( card, '.ndh-holes__list' ).innerHTML = '';
			for ( var i = 0; i < n; i++ ) {
				var p = n === 1 ? len / 2 : m + i * ( len - 2 * m ) / ( n - 1 );
				addHole( card, { pos: Math.round( p * 2 ) / 2, dia: cfg.drill_sizes[ 0 ], face: 1, slot: 1 } );
			}
			updateAll();
		} else if ( t.classList.contains( 'ndh-hole__remove' ) ) {
			t.closest( '.ndh-hole' ).remove();
			updateAll();
		}
	} );

	root.addEventListener( 'input', updateAll );
	root.addEventListener( 'change', function ( e ) {
		if ( e.target.classList.contains( 'ndh-variant' ) ) {
			syncVariant( e.target.closest( '.ndh-bar-card' ) );
		}
		if ( e.target.classList.contains( 'ndh-hole__face' ) ) {
			syncSlot( e.target.closest( '.ndh-hole' ) );
		}
		updateAll();
	} );
	cards().forEach( syncVariant );
	root.querySelectorAll( '.ndh-bars .ndh-hole' ).forEach( syncSlot );

	// Chỉ gửi khi mọi thanh đều hợp lệ; thanh sai (kể cả đang thu gọn) được mở ra và cuộn tới.
	if ( form ) {
		form.addEventListener( 'submit', function ( e ) {
			var bad = updateAll().filter( function ( r ) {
				return r.errs.length;
			} );
			if ( ! bad.length ) {
				return;
			}
			e.preventDefault();
			setError.textContent = bad.map( function ( r ) {
				return 'Thanh ' + r.n + ': ' + r.errs.join( ', ' ) + '.';
			} ).join( ' ' );
			setError.hidden = false;
			var card = cards()[ bad[ 0 ].n - 1 ];
			setOpen( card, true );
			card.scrollIntoView( { behavior: 'smooth', block: 'start' } );
			var first = card.querySelector( '.is-invalid' ) || q( card, '.ndh-len' );
			first.focus( { preventScroll: true } );
		} );
	}

	updateAll();

	// Nút Zalo/Gọi nổi ở góc phải dưới đè lên giá và nút "Thêm vào giỏ" — ẩn tạm khi khu đó đang hiện.
	var floatBox = document.querySelector( '.ndh-float' );
	if ( floatBox && 'IntersectionObserver' in window ) {
		var visible = new Set();
		var io = new IntersectionObserver( function ( entries ) {
			entries.forEach( function ( e ) {
				if ( e.isIntersecting ) {
					visible.add( e.target );
				} else {
					visible.delete( e.target );
				}
			} );
			floatBox.classList.toggle( 'is-tucked', visible.size > 0 );
		} );
		[ root.querySelector( '.ndh-set' ), form && form.querySelector( '[type="submit"]' ) ].filter( Boolean ).forEach( function ( t ) {
			io.observe( t );
		} );
	}
} )();
