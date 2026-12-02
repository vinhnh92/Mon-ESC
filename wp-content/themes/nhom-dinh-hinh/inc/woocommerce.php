<?php
/**
 * Tích hợp WooCommerce.
 */

defined( 'ABSPATH' ) || exit;

// Bỏ wrapper mặc định — theme tự bọc trong woocommerce.php.
remove_action( 'woocommerce_before_main_content', 'woocommerce_output_content_wrapper', 10 );
remove_action( 'woocommerce_after_main_content', 'woocommerce_output_content_wrapper_end', 10 );
remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );

add_filter( 'woocommerce_breadcrumb_defaults', function ( $args ) {
	$args['home']      = 'Trang chủ';
	$args['delimiter'] = '<span class="sep">/</span>';
	return $args;
} );

add_filter( 'woocommerce_output_related_products_args', function ( $args ) {
	$args['posts_per_page'] = 4;
	$args['columns']        = 4;
	return $args;
} );

// Cập nhật số lượng giỏ hàng trên header qua AJAX.
add_filter( 'woocommerce_add_to_cart_fragments', function ( $fragments ) {
	ob_start();
	ndh_cart_count();
	$fragments['.cart-count'] = ob_get_clean();
	return $fragments;
} );

function ndh_cart_count() {
	$count = WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
	printf( '<span class="cart-count" data-count="%1$d">%1$d</span>', (int) $count );
}

// Hiển thị "% giảm" thay cho chữ "Giảm giá!".
add_filter( 'woocommerce_sale_flash', function ( $html, $post, $product ) {
	$regular = (float) $product->get_regular_price();
	$sale    = (float) $product->get_sale_price();
	if ( $regular > 0 && $sale > 0 ) {
		return '<span class="onsale">-' . round( ( $regular - $sale ) / $regular * 100 ) . '%</span>';
	}
	return $html;
}, 10, 3 );

// Ghi chú cam kết dưới nút thêm vào giỏ.
add_action( 'woocommerce_after_add_to_cart_form', function () {
	echo '<ul class="trust-list">'
		. '<li>✓ Cắt chính xác ±0,5 mm, mặt cắt vuông, sạch bavia</li>'
		. '<li>✓ Gia công & giao trong 24–48h</li>'
		. '<li>✓ Freeship nội thành cho đơn từ 2.000.000đ</li>'
		. '</ul>';
} );

/* ---------------------------------------------------------------- Bảng danh mục bên trái */

/** Biểu tượng nhỏ cho từng danh mục (theo slug); danh mục mới dùng biểu tượng chung. */
function ndh_cat_icon( $slug ) {
	$paths = array(
		'nhom-dinh-hinh'   => '<rect x="4" y="4" width="16" height="16" rx="2"/><path d="M10 4v4h4V4M10 20v-4h4v4M4 10h4v4H4M20 10h-4v4h4"/><circle cx="12" cy="12" r="1.6"/>',
		'phu-kien'         => '<path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4z"/>',
		'ke-goc'           => '<path d="M5 4v15h15"/><path d="M9 4v11h11"/>',
		'oc-bulong'        => '<path d="M9 3h6l2 3-2 3H9L7 6z"/><path d="M10.5 9v12M13.5 9v12M10.5 12h3M10.5 15h3M10.5 18h3"/>',
		'ban-le-tay-nam'   => '<rect x="4" y="3" width="6" height="18" rx="1"/><rect x="14" y="3" width="6" height="18" rx="1"/><path d="M10 7h4M10 17h4"/>',
		'chan-banh-xe'     => '<circle cx="12" cy="17" r="4"/><path d="M12 3v10M8 6h8"/>',
		'nap-bit-che-ranh' => '<rect x="5" y="5" width="14" height="14" rx="3"/><path d="M9 12h6"/>',
	);
	$d = isset( $paths[ $slug ] ) ? $paths[ $slug ] : '<rect x="4" y="4" width="7" height="7" rx="1"/><rect x="13" y="4" width="7" height="7" rx="1"/><rect x="4" y="13" width="7" height="7" rx="1"/><rect x="13" y="13" width="7" height="7" rx="1"/>';
	return '<svg class="cat-panel__icon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d . '</svg>';
}

/** Bảng "Danh mục sản phẩm" hiện bên trái trang cửa hàng / danh mục. */
function ndh_category_panel() {
	$terms = get_terms( array(
		'taxonomy'   => 'product_cat',
		'hide_empty' => true,
		'exclude'    => array( (int) get_option( 'default_product_cat' ) ),
		'orderby'    => 'menu_order',
	) );
	if ( is_wp_error( $terms ) || ! $terms ) {
		return;
	}
	$current  = is_product_category() ? get_queried_object() : null;
	$children = array();
	foreach ( $terms as $t ) {
		$children[ $t->parent ][] = $t;
	}
	$shop = wc_get_page_permalink( 'shop' );
	?>
	<nav class="cat-panel" aria-label="Danh mục sản phẩm">
		<div class="cat-panel__head">
			<button type="button" class="cat-panel__toggle" aria-expanded="false">
				<span class="cat-panel__burger" aria-hidden="true"></span> Danh mục sản phẩm
			</button>
			<a class="cat-panel__all<?php echo is_shop() ? ' is-current' : ''; ?>" href="<?php echo esc_url( $shop ); ?>">Tất cả</a>
		</div>
		<ul class="cat-panel__list">
			<?php foreach ( isset( $children[0] ) ? $children[0] : array() as $t ) : ?>
				<?php
				$subs = isset( $children[ $t->term_id ] ) ? $children[ $t->term_id ] : array();
				$open = (bool) $subs; // Nhóm con mở sẵn; bấm mũi tên để thu lại.
				?>
				<li class="cat-panel__item<?php echo $subs ? ' has-children' : ''; ?><?php echo $open ? ' is-open' : ''; ?>">
					<div class="cat-panel__row<?php echo $current && $current->term_id === $t->term_id ? ' is-current' : ''; ?>">
						<a href="<?php echo esc_url( get_term_link( $t ) ); ?>">
							<?php echo ndh_cat_icon( $t->slug ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							<span><?php echo esc_html( $t->name ); ?></span>
						</a>
						<?php if ( $subs ) : ?>
							<button type="button" class="cat-panel__expand" aria-expanded="<?php echo $open ? 'true' : 'false'; ?>" aria-label="Xem nhóm con của <?php echo esc_attr( $t->name ); ?>"></button>
						<?php else : ?>
							<span class="cat-panel__chev" aria-hidden="true"></span>
						<?php endif; ?>
					</div>
					<?php if ( $subs ) : ?>
						<ul class="cat-panel__sub">
							<?php foreach ( $subs as $s ) : ?>
								<li><a class="<?php echo $current && $current->term_id === $s->term_id ? 'is-current' : ''; ?>" href="<?php echo esc_url( get_term_link( $s ) ); ?>"><?php echo ndh_cat_icon( $s->slug ); // phpcs:ignore WordPress.Security.EscapeOutput ?><span><?php echo esc_html( $s->name ); ?></span><small><?php echo (int) $s->count; ?></small></a></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>
	</nav>
	<?php
}

// Tiêu đề trang cửa hàng.
add_filter( 'woocommerce_page_title', function ( $title ) {
	return is_shop() ? 'Tất cả sản phẩm' : $title;
} );
