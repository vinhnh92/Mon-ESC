<?php
/**
 * Khung chung cho mọi trang WooCommerce.
 */
defined( 'ABSPATH' ) || exit;
get_header();

// Trang danh sách sản phẩm: bảng danh mục bên trái (+ widget "Sidebar cửa hàng" nếu có).
$with_sidebar = is_shop() || is_product_taxonomy() || ( is_search() && 'product' === get_query_var( 'post_type' ) );
?>
<div class="container shop-wrap <?php echo $with_sidebar ? 'has-sidebar' : ''; ?>">
	<?php if ( $with_sidebar ) : ?>
		<aside class="shop-sidebar">
			<?php ndh_category_panel(); ?>
			<?php if ( is_active_sidebar( 'shop' ) ) : ?>
				<?php dynamic_sidebar( 'shop' ); ?>
			<?php endif; ?>
		</aside>
	<?php endif; ?>
	<div class="shop-content">
		<?php woocommerce_content(); ?>
	</div>
</div>
<?php
get_footer();
