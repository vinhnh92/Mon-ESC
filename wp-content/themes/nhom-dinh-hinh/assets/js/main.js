( function () {
	var toggle = document.querySelector( '.nav-toggle' );
	var nav = document.getElementById( 'primary-nav' );
	if ( ! toggle || ! nav ) {
		return;
	}
	toggle.addEventListener( 'click', function () {
		var open = nav.classList.toggle( 'is-open' );
		toggle.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		document.body.classList.toggle( 'nav-open', open );
	} );
	document.addEventListener( 'keydown', function ( e ) {
		if ( 'Escape' !== e.key ) {
			return;
		}
		closeSubs();
		if ( nav.classList.contains( 'is-open' ) ) {
			toggle.click();
		}
	} );

	/* Menu sổ xuống: nút mũi tên bên cạnh mục cha (dùng cho cảm ứng, điện thoại, bàn phím). */
	function closeSubs( except ) {
		nav.querySelectorAll( '.menu-item-has-children.is-open' ).forEach( function ( li ) {
			if ( li !== except ) {
				li.classList.remove( 'is-open' );
				li.querySelector( '.submenu-toggle' ).setAttribute( 'aria-expanded', 'false' );
			}
		} );
	}
	nav.querySelectorAll( '.menu-item-has-children' ).forEach( function ( li ) {
		var link = li.querySelector( 'a' );
		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = 'submenu-toggle';
		btn.setAttribute( 'aria-expanded', 'false' );
		btn.setAttribute( 'aria-label', 'Mở danh sách ' + link.textContent.trim() );
		link.after( btn );
		btn.addEventListener( 'click', function () {
			var open = ! li.classList.contains( 'is-open' );
			closeSubs( li );
			li.classList.toggle( 'is-open', open );
			btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		} );
	} );
	document.addEventListener( 'click', function ( e ) {
		if ( ! nav.contains( e.target ) ) {
			closeSubs();
		}
	} );

	/* Bảng danh mục bên trái: mở/thu nhóm con; trên điện thoại bấm tiêu đề để mở cả bảng. */
	document.querySelectorAll( '.cat-panel__expand' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var open = btn.closest( '.cat-panel__item' ).classList.toggle( 'is-open' );
			btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		} );
	} );
	var panel = document.querySelector( '.cat-panel' );
	if ( panel ) {
		var pt = panel.querySelector( '.cat-panel__toggle' );
		pt.addEventListener( 'click', function () {
			pt.setAttribute( 'aria-expanded', panel.classList.toggle( 'is-open' ) ? 'true' : 'false' );
		} );
	}
} )();
