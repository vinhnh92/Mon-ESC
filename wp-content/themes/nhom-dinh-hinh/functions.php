<?php
/**
 * Theme Nhôm Định Hình.
 */

defined( 'ABSPATH' ) || exit;

define( 'NDH_THEME_VERSION', '1.2.1' );

add_action( 'after_setup_theme', function () {
	load_theme_textdomain( 'nhom-dinh-hinh', get_template_directory() . '/languages' );
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script' ) );
	add_theme_support( 'custom-logo', array( 'height' => 60, 'width' => 200, 'flex-width' => true, 'flex-height' => true ) );
	add_theme_support( 'responsive-embeds' );

	add_theme_support( 'woocommerce', array(
		'thumbnail_image_width' => 400,
		'single_image_width'    => 700,
		'product_grid'          => array( 'default_columns' => 4, 'default_rows' => 3, 'min_columns' => 2, 'max_columns' => 5 ),
	) );
	add_theme_support( 'wc-product-gallery-zoom' );
	add_theme_support( 'wc-product-gallery-lightbox' );
	add_theme_support( 'wc-product-gallery-slider' );

	register_nav_menus( array(
		'primary' => __( 'Menu chính', 'nhom-dinh-hinh' ),
		'footer'  => __( 'Menu chân trang', 'nhom-dinh-hinh' ),
	) );
} );

add_action( 'wp_enqueue_scripts', function () {
	wp_enqueue_style( 'ndh-fonts', 'https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700;800&display=swap', array(), null );
	wp_enqueue_style( 'nhom-dinh-hinh', get_template_directory_uri() . '/assets/css/main.css', array(), NDH_THEME_VERSION );
	wp_enqueue_script( 'nhom-dinh-hinh', get_template_directory_uri() . '/assets/js/main.js', array(), NDH_THEME_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
} );

add_action( 'widgets_init', function () {
	register_sidebar( array(
		'name'          => __( 'Sidebar cửa hàng', 'nhom-dinh-hinh' ),
		'id'            => 'shop',
		'description'   => __( 'Hiển thị bên trái trang danh sách sản phẩm (lọc giá, danh mục…).', 'nhom-dinh-hinh' ),
		'before_widget' => '<section id="%1$s" class="widget %2$s">',
		'after_widget'  => '</section>',
		'before_title'  => '<h3 class="widget-title">',
		'after_title'   => '</h3>',
	) );
} );

/** Số điện thoại hotline (cài trong Cài đặt > Tổng quan, do plugin Nhôm Gia Công thêm vào). */
function ndh_phone() {
	return (string) get_option( 'ndh_phone', '' );
}

/**
 * Hình mặt cắt thanh nhôm định hình (dùng cho logo và banner).
 */
function ndh_profile_svg( $class = '' ) {
	$slot = '<polygon points="16,-1 16,3.5 11,3.5 14.5,11 25.5,11 29,3.5 24,3.5 24,-1" class="ndh-cut"/>';
	$out  = '<svg class="' . esc_attr( $class ) . '" viewBox="-1 -1 42 42" aria-hidden="true" focusable="false">';
	$out .= '<rect x="0" y="0" width="40" height="40" rx="1.5" class="ndh-metal"/>';
	foreach ( array( 0, 90, 180, 270 ) as $deg ) {
		$out .= '<g transform="rotate(' . $deg . ' 20 20)">' . $slot . '</g>';
	}
	$out .= '<circle cx="20" cy="20" r="4.2" class="ndh-cut"/>';
	foreach ( array( array( 5.5, 5.5 ), array( 34.5, 5.5 ), array( 5.5, 34.5 ), array( 34.5, 34.5 ) ) as $c ) {
		$out .= '<circle cx="' . $c[0] . '" cy="' . $c[1] . '" r="2.2" class="ndh-cut"/>';
	}
	return $out . '</svg>';
}

/**
 * Logo V3DP (lục giác đỏ, chữ V vàng). $with_text = true thêm chữ "V3DP" bên dưới như logo gốc
 * (assets/img/logo-v3dp.png). Toạ độ lấy theo ảnh gốc 1680 x 1424.
 */
function ndh_logo_svg( $with_text = true, $class = 'v3dp-logo' ) {
	$box  = $with_text ? '320 84 1040 1266' : '320 84 1040 904';
	$out  = '<svg class="' . esc_attr( $class ) . '" viewBox="' . $box . '" role="img" aria-label="V3DP" focusable="false">';
	$out .= '<polygon fill="#C81E16" points="585,94 1095,94 1350,536 1095,978 585,978 330,536"/><g fill="#FFB000">';
	foreach ( array(
		'562,281 710,281 737,352 590,352', '970,281 1118,281 1090,352 943,352',
		'599,375 745,375 772,447 627,447', '935,375 1081,375 1053,447 908,447',
		'636,469 780,469 807,541 664,541', '900,469 1044,469 1016,541 873,541',
		'673,564 816,564 840,628 864,564 1007,564 979,635 701,635',
		'710,658 970,658 942,729 738,729', '747,752 933,752 905,824 775,824',
	) as $pts ) {
		$out .= '<polygon points="' . $pts . '"/>';
	}
	if ( $with_text ) {
		$out .= '<text x="845" y="1335" text-anchor="middle" font-size="304" font-weight="800" textLength="871" lengthAdjust="spacingAndGlyphs" style="font-family:inherit">V3DP</text>';
	}
	return $out . '</g></svg>';
}

// Favicon = lục giác V3DP (khi chưa chọn "Biểu tượng trang web" trong Tuỳ biến) — cả site, wp-admin và trang đăng nhập.
function ndh_favicon_tags() {
	if ( ! has_site_icon() ) {
		$img = get_template_directory_uri() . '/assets/img/';
		$ver = '?v=' . NDH_THEME_VERSION;
		printf( '<link rel="icon" type="image/png" sizes="32x32" href="%s">' . "\n", esc_url( $img . 'favicon-32.png' . $ver ) );
		printf( '<link rel="icon" type="image/svg+xml" href="%s">' . "\n", esc_url( $img . 'logo-v3dp-mark.svg' . $ver ) );
		printf( '<link rel="apple-touch-icon" href="%s">' . "\n", esc_url( $img . 'apple-touch-icon.png' . $ver ) );
	}
}
add_action( 'wp_head', 'ndh_favicon_tags' );
add_action( 'admin_head', 'ndh_favicon_tags' );
add_action( 'login_head', 'ndh_favicon_tags' );

if ( class_exists( 'WooCommerce' ) ) {
	require get_template_directory() . '/inc/woocommerce.php';
}

// Dùng emoji gốc của hệ điều hành, bỏ script emoji của WordPress (nhẹ hơn, không gọi CDN ngoài).
add_action( 'init', function () {
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	remove_action( 'admin_print_scripts', 'print_emoji_detection_script' );
	remove_action( 'wp_print_styles', 'print_emoji_styles' );
	remove_action( 'admin_print_styles', 'print_emoji_styles' );
	remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
	remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
} );
