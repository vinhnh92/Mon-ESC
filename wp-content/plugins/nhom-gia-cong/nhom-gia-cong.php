<?php
/**
 * Plugin Name: Nhôm Gia Công
 * Description: Bán nhôm định hình cắt theo chiều dài (mm), khoan lỗ theo vị trí, taro ren hai đầu — tự tính giá, lưu thông số gia công vào đơn hàng. Kèm checkout kiểu Việt Nam và nút gọi/Zalo.
 * Version:     1.5.0
 * Author:      V3DP
 * Text Domain: nhom-gia-cong
 * Requires Plugins: woocommerce
 * Requires PHP: 7.4
 */

defined( 'ABSPATH' ) || exit;

define( 'NDH_VERSION', '1.5.0' );

final class NDH_Gia_Cong {

	/** Khoảng cách tối thiểu từ tâm lỗ khoan tới đầu thanh (mm). */
	const EDGE_MIN = 5;
	const MAX_HOLES = 30;
	/** Số loại thanh tối đa trong một lần thêm vào giỏ. */
	const MAX_BARS = 50;
	/** Mặt khoan: lỗ khoan xuyên suốt thanh; Mặt 2 vuông góc Mặt 1; "Cả 2 mặt" tính như 2 lỗ. */
	const FACES = array( 1 => 'Mặt 1', 2 => 'Mặt 2', 3 => 'Cả 2 mặt' );
	/** Thanh 2 rãnh (VD 2040): Mặt 1 là mặt rộng có 2 rãnh, chọn khoan ở rãnh nào; "Cả 2 rãnh" tính 2 lỗ. */
	const SLOTS = array( 1 => 'Rãnh 1', 2 => 'Rãnh 2', 3 => 'Cả 2 rãnh' );
	/** Thanh 2 rãnh có 2 lỗ tâm mỗi đầu: chọn taro lỗ nào; "Cả 2 lỗ" tính 2 lần phí taro. */
	const CORES = array( 1 => 'Lỗ tâm 1', 2 => 'Lỗ tâm 2', 3 => 'Cả 2 lỗ' );

	/** Thông số kỹ thuật hiển thị (meta `_ndh_{key}`). */
	const SPECS = array(
		'series'      => 'Hệ',
		'slot'        => 'Rãnh',
		'center_hole' => 'Lỗ tâm',
		'weight'      => 'Trọng lượng (kg/m)',
		'finish'      => 'Bề mặt',
	);

	/** Bộ thanh đã kiểm tra hợp lệ, chờ thêm vào giỏ: array( 'product' => id, 'bars' => [...] ). */
	private static $pending = null;
	/** Đang tự thêm các thanh 2..n (bỏ qua các filter dành cho thanh đầu). */
	private static $adding = false;
	/** Thống kê bộ vừa thêm, dùng cho thông báo: array( 'types' => n, 'pieces' => m ). */
	private static $added_set = null;
	/** Đã thêm bộ thành công trong request này — trang sản phẩm hiện lại bảng trống, tránh bấm thêm trùng. */
	private static $set_added = false;

	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		// Admin.
		add_action( 'woocommerce_product_options_general_product_data', array( __CLASS__, 'admin_fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'admin_save' ) );

		// Trang sản phẩm.
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'render_configurator' ) );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 10, 2 );
		add_filter( 'woocommerce_loop_add_to_cart_link', array( __CLASS__, 'loop_button' ), 10, 2 );
		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'product_tab' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'summary_specs' ), 25 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );

		// Giỏ hàng & đơn hàng.
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate' ), 10, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'cart_item_data' ), 10, 2 );
		add_filter( 'woocommerce_add_to_cart_quantity', array( __CLASS__, 'first_bar_qty' ), 10, 2 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'add_remaining_bars' ), 10, 2 );
		add_filter( 'wc_add_to_cart_message_html', array( __CLASS__, 'added_message' ), 10, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_prices' ), 20 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'display_item_data' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_item_meta' ), 10, 3 );

		// Checkout Việt Nam.
		add_filter( 'woocommerce_default_address_fields', array( __CLASS__, 'address_fields' ), 20 );
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'checkout_fields' ), 20 );

		// Liên hệ nhanh.
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'wp_footer', array( __CLASS__, 'floating_contact' ) );
	}

	/* =================================================================
	 * Cấu hình sản phẩm
	 * ================================================================= */

	public static function is_cut( $product ) {
		return $product && 'yes' === $product->get_meta( '_ndh_cut' );
	}

	/**
	 * Các mã nhôm của một sản phẩm đại diện (meta `_ndh_variants`), mỗi dòng:
	 * mã | tên | đơn giá/m | cỡ taro (phẩy) | rãnh | lỗ tâm | bề mặt
	 * Trả về mảng theo mã; rỗng nếu sản phẩm chỉ có một loại thanh.
	 */
	public static function variants( $product ) {
		$out = array();
		foreach ( preg_split( '/\R/', (string) $product->get_meta( '_ndh_variants' ) ) as $line ) {
			$f = array_map( 'trim', explode( '|', $line ) );
			if ( count( $f ) < 3 || '' === $f[0] ) {
				continue;
			}
			$f = array_pad( $f, 7, '' );
			$out[ $f[0] ] = array(
				'code'        => $f[0],
				'label'       => '' !== $f[1] ? $f[1] : $f[0],
				'price_m'     => (float) $f[2],
				'tap_sizes'   => array_values( array_filter( array_map( 'trim', explode( ',', $f[3] ) ), 'strlen' ) ),
				'slot'        => $f[4],
				'center_hole' => $f[5],
				'finish'      => $f[6],
			);
		}
		return $out;
	}

	/** Cấu hình áp cho một thanh: nếu sản phẩm có nhiều mã, lấy đơn giá & cỡ taro của mã đã chọn. */
	public static function with_variant( array $cfg, array $spec ) {
		if ( empty( $cfg['variants'] ) ) {
			return $cfg;
		}
		foreach ( $cfg['variants'] as $v ) {
			if ( isset( $spec['variant'] ) && $v['code'] === $spec['variant'] ) {
				$cfg['price_m']   = $v['price_m'];
				$cfg['tap_sizes'] = $v['tap_sizes'];
				$cfg['variant']   = $v;
				return $cfg;
			}
		}
		return $cfg;
	}

	/** Đọc cấu hình gia công của sản phẩm. */
	public static function config( $product ) {
		$num  = static function ( $key, $default ) use ( $product ) {
			$v = $product->get_meta( "_ndh_{$key}" );
			return '' === $v ? $default : (float) $v;
		};
		$list = static function ( $key ) use ( $product ) {
			return array_values( array_filter( array_map( 'trim', explode( ',', (string) $product->get_meta( "_ndh_{$key}" ) ) ), 'strlen' ) );
		};
		$cfg = array(
			'price_m'     => $num( 'price_m', 0 ),
			'min_len'     => (int) $num( 'min_len', 20 ),
			'max_len'     => (int) $num( 'max_len', 6000 ),
			'drill_fee'   => $num( 'drill_fee', 0 ),
			'drill_sizes' => $list( 'drill_sizes' ),
			'tap_fee'     => $num( 'tap_fee', 0 ),
			'tap_sizes'   => $list( 'tap_sizes' ),
			'edge_min'    => self::EDGE_MIN,
			'max_holes'   => self::MAX_HOLES,
			'slots'       => max( 1, min( 2, (int) $num( 'slots', 1 ) ) ),
			'variants'    => array_values( self::variants( $product ) ),
		);
		if ( $cfg['variants'] ) {
			// Giá hiển thị "từ …/mét"; ô taro hiện nếu có mã nào taro được.
			$cfg['price_m']   = min( wp_list_pluck( $cfg['variants'], 'price_m' ) );
			$cfg['tap_sizes'] = array_values( array_unique( array_merge( ...wp_list_pluck( $cfg['variants'], 'tap_sizes' ) ) ) );
		}
		return $cfg;
	}

	/**
	 * Tính giá 1 thanh theo thông số. Làm tròn lên bội số 100đ.
	 * Công thức phải khớp với hàm calc() trong configurator.js.
	 */
	public static function calc( array $cfg, array $spec ) {
		$cfg   = self::with_variant( $cfg, $spec );
		$parts = array(
			'material' => $cfg['price_m'] * $spec['len'] / 1000,
			'drill'    => self::drill_count( $spec ) * $cfg['drill_fee'],
			'tap'      => self::tap_count( $spec ) * $cfg['tap_fee'],
		);
		return (float) ( ceil( array_sum( $parts ) / 100 ) * 100 );
	}

	/**
	 * Nhãn đường kính khoan. "5" → "Ø5 mm"; "5+10" → lỗ Ø5 xuyên tâm + Ø10 trên cạnh cài
	 * (khoét rộng vách ngoài để đưa đầu bulong / lục giác vào).
	 */
	public static function dia_label( $d ) {
		$d = trim( (string) $d );
		if ( preg_match( '/^([\d.,]+)\s*\+\s*([\d.,]+)$/', $d, $m ) ) {
			return "Ø{$m[1]} xuyên tâm + Ø{$m[2]} trên cạnh cài";
		}
		return "Ø{$d} mm";
	}

	/**
	 * Số lỗ tính phí: "Cả 2 mặt" = lỗ ở Mặt 1 + lỗ ở Mặt 2; trên Mặt 1 của thanh 2 rãnh, "Cả 2 rãnh" = 2 lỗ.
	 * Phải khớp drillCount() trong configurator.js.
	 */
	public static function drill_count( array $spec ) {
		$n = 0;
		foreach ( $spec['holes'] as $h ) {
			$face = (int) $h['face'];
			$slot = isset( $h['slot'] ) ? (int) $h['slot'] : 1;
			$n   += ( 2 !== $face ? ( 3 === $slot ? 2 : 1 ) : 0 ) + ( 1 !== $face ? 1 : 0 );
		}
		return $n;
	}

	/** Số lỗ taro tính phí: mỗi đầu 1 lỗ, hoặc 2 nếu taro cả 2 lỗ tâm (thanh 2 rãnh). */
	public static function tap_count( array $spec ) {
		$n = 0;
		foreach ( array( 'a', 'b' ) as $e ) {
			if ( '' !== $spec[ "tap_{$e}" ] ) {
				$n += isset( $spec[ "tap_{$e}_hole" ] ) && 3 === (int) $spec[ "tap_{$e}_hole" ] ? 2 : 1;
			}
		}
		return $n;
	}

	/** Thanh 1 rãnh: bỏ thông tin rãnh / lỗ tâm. Lỗ chỉ ở Mặt 2 (mặt hẹp, 1 rãnh): không có rãnh để chọn. */
	public static function normalize( array $cfg, array $bar ) {
		foreach ( $bar['holes'] as &$h ) {
			if ( $cfg['slots'] < 2 || 2 === (int) $h['face'] ) {
				unset( $h['slot'] );
			}
		}
		unset( $h );
		foreach ( array( 'a', 'b' ) as $e ) {
			if ( $cfg['slots'] < 2 || '' === $bar[ "tap_{$e}" ] ) {
				unset( $bar[ "tap_{$e}_hole" ] );
			}
		}
		return $bar;
	}

	public static function admin_fields() {
		global $product_object;
		echo '<div class="options_group show_if_simple">';
		woocommerce_wp_checkbox( array(
			'id'          => '_ndh_cut',
			'label'       => 'Cắt theo chiều dài',
			'description' => 'Khách nhập chiều dài (mm), chọn khoan/taro; giá tự tính. Giá thường ở trên sẽ tự đặt bằng đơn giá/mét.',
		) );
		$fields = array(
			'_ndh_price_m'     => array( 'Đơn giá (₫/mét)', '85000' ),
			'_ndh_min_len'     => array( 'Chiều dài tối thiểu (mm)', '20' ),
			'_ndh_max_len'     => array( 'Chiều dài tối đa (mm)', '6000' ),
			'_ndh_drill_fee'   => array( 'Phí khoan (₫/lỗ)', '3000' ),
			'_ndh_drill_sizes' => array( 'Đường kính khoan (mm, cách nhau dấu phẩy; "5+10" = Ø5 xuyên tâm + Ø10 trên cạnh cài)', '5, 5+10' ),
			'_ndh_slots'       => array( 'Số rãnh trên Mặt 1 (1 hoặc 2; 2040 = 2: chọn khoan rãnh nào, taro lỗ tâm nào)', '1' ),
			'_ndh_tap_fee'    => array( 'Phí taro (₫/đầu)', '6000' ),
			'_ndh_tap_sizes'   => array( 'Cỡ ren taro (cách nhau dấu phẩy, để trống nếu không taro được)', 'M5' ),
		);
		foreach ( $fields as $id => $f ) {
			woocommerce_wp_text_input( array( 'id' => $id, 'label' => $f[0], 'placeholder' => $f[1] ) );
		}
		woocommerce_wp_textarea_input( array(
			'id'          => '_ndh_variants',
			'label'       => 'Mã nhôm (nhiều loại)',
			'placeholder' => "2020-B | 2020 bạc | 45000 | M6 | 6,3 mm | Ø5,2 (taro M6) | Anod bạc\n2020-D | 2020 đen | 55000 | M6 | 6,3 mm | Ø5,2 (taro M6) | Anod đen",
			'description' => 'Mỗi dòng một mã: mã | tên | đơn giá/m | cỡ taro | rãnh | lỗ tâm | bề mặt. Khách chọn mã cho từng thanh; giá và cỡ taro theo mã. Để trống nếu sản phẩm chỉ có một loại.',
			'rows'        => 5,
			'style'       => 'height:8em',
		) );
		echo '</div><div class="options_group"><p class="form-field"><strong>Thông số kỹ thuật</strong></p>';
		foreach ( self::SPECS as $key => $label ) {
			woocommerce_wp_text_input( array( 'id' => "_ndh_{$key}", 'label' => $label ) );
		}
		echo '</div>';
	}

	public static function admin_save( $product ) {
		// phpcs:disable WordPress.Security.NonceVerification -- WooCommerce đã kiểm tra nonce khi lưu sản phẩm.
		$product->update_meta_data( '_ndh_cut', isset( $_POST['_ndh_cut'] ) ? 'yes' : 'no' );
		$keys = array_merge(
			array( 'price_m', 'min_len', 'max_len', 'drill_fee', 'drill_sizes', 'tap_fee', 'tap_sizes', 'slots' ),
			array_keys( self::SPECS )
		);
		foreach ( $keys as $key ) {
			if ( isset( $_POST[ "_ndh_{$key}" ] ) ) {
				$product->update_meta_data( "_ndh_{$key}", sanitize_text_field( wp_unslash( $_POST[ "_ndh_{$key}" ] ) ) );
			}
		}
		if ( isset( $_POST['_ndh_variants'] ) ) {
			$product->update_meta_data( '_ndh_variants', sanitize_textarea_field( wp_unslash( $_POST['_ndh_variants'] ) ) );
		}
		// phpcs:enable
		$variants = self::variants( $product );
		if ( $variants ) {
			$product->update_meta_data( '_ndh_price_m', (string) min( wp_list_pluck( $variants, 'price_m' ) ) );
		}
		if ( self::is_cut( $product ) && (float) $product->get_meta( '_ndh_price_m' ) > 0 ) {
			$product->set_regular_price( (string) (float) $product->get_meta( '_ndh_price_m' ) );
			$product->set_sale_price( '' );
		}
	}

	/* =================================================================
	 * Giao diện trang sản phẩm
	 * ================================================================= */

	public static function assets() {
		wp_enqueue_style( 'nhom-gia-cong', plugins_url( 'assets.css', __FILE__ ), array(), NDH_VERSION );
		if ( is_product() ) {
			wp_enqueue_script( 'nhom-gia-cong', plugins_url( 'configurator.js', __FILE__ ), array(), NDH_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
		}
	}

	public static function price_html( $html, $product ) {
		if ( self::is_cut( $product ) ) {
			$cfg  = self::config( $product );
			$from = $cfg['variants'] && count( array_unique( wp_list_pluck( $cfg['variants'], 'price_m' ) ) ) > 1;
			return ( $from ? '<span class="ndh-unit">Từ </span>' : '' ) . wc_price( $cfg['price_m'] ) . '<span class="ndh-unit">/mét</span>';
		}
		return $html;
	}

	public static function loop_button( $html, $product ) {
		if ( self::is_cut( $product ) ) {
			return sprintf( '<a href="%s" class="button ndh-loop-btn">Chọn chiều dài</a>', esc_url( $product->get_permalink() ) );
		}
		return $html;
	}

	public static function render_configurator() {
		global $product;
		if ( ! self::is_cut( $product ) ) {
			return;
		}
		$cfg = self::config( $product );
		// Giữ lại các thanh khách đã nhập nếu thêm vào giỏ bị lỗi; thêm thành công thì bắt đầu bảng mới.
		$bars = self::$set_added ? array() : self::read_request();
		if ( ! $bars ) {
			$bars = array( self::empty_bar() );
		}
		?>
		<div class="ndh-config" data-config="<?php echo esc_attr( wp_json_encode( $cfg ) ); ?>">
			<p class="ndh-config__intro">Mỗi bảng là <strong>một loại thanh</strong> (chiều dài, lỗ khoan, taro riêng). Thêm đủ các loại thanh cho cả bộ khung, rồi bấm <strong>Thêm vào giỏ hàng</strong> một lần.</p>
			<div class="ndh-bars">
				<?php foreach ( array_values( $bars ) as $i => $bar ) : ?>
					<?php self::bar_card( $cfg, $i, $bar ); ?>
				<?php endforeach; ?>
			</div>
			<template class="ndh-bar-tpl"><?php self::bar_card( $cfg, '__b__', self::empty_bar() ); ?></template>
			<?php if ( $cfg['drill_sizes'] ) : ?>
				<template class="ndh-hole-tpl"><?php self::hole_row( $cfg, '__b__', '__i__', array( 'pos' => '', 'dia' => $cfg['drill_sizes'][0], 'face' => 1, 'slot' => 1 ) ); ?></template>
			<?php endif; ?>
			<button type="button" class="ndh-add-bar">+ Thêm thanh khác</button>
			<div class="ndh-set" aria-live="polite">
				<div class="ndh-set__rows"></div>
				<div class="ndh-set__total"><span>Tổng cả bộ<small class="ndh-set__pieces"></small></span><strong class="ndh-set__sum">—</strong></div>
				<p class="ndh-set__error" hidden></p>
			</div>
		</div>
		<?php
	}

	private static function empty_bar() {
		return array( 'variant' => '', 'len' => 0, 'holes' => array(), 'tap_a' => '', 'tap_b' => '', 'note' => '', 'qty' => 1 );
	}

	/** Một bảng thông số = một loại thanh. $i là chỉ số trong tên trường (hoặc '__b__' trong mẫu). */
	private static function bar_card( $cfg, $i, $bar ) {
		$name     = "ndh_bars[{$i}]";
		$id       = "ndh_{$i}";
		$variants = $cfg['variants'];
		if ( $variants ) {
			$codes = wp_list_pluck( $variants, 'code' );
			if ( ! in_array( $bar['variant'], $codes, true ) ) {
				$bar['variant'] = $codes[0];
			}
			$cfg = self::with_variant( $cfg, $bar ); // Ô taro theo mã đang chọn.
		}
		?>
		<section class="ndh-bar-card">
			<div class="ndh-bar-card__head">
				<button type="button" class="ndh-bar-card__toggle" aria-expanded="true" title="Thu gọn / mở bảng">
					<span class="ndh-bar-card__chev" aria-hidden="true"></span>
					<span class="ndh-bar-card__title">Thanh <span class="ndh-bar-card__no"><?php echo is_int( $i ) ? (int) $i + 1 : ''; ?></span></span>
					<span class="ndh-bar-card__brief"></span>
				</button>
				<strong class="ndh-bar-card__price"></strong>
				<button type="button" class="ndh-bar-card__copy" title="Nhân bản thanh này" aria-label="Nhân bản thanh này">⧉</button>
				<button type="button" class="ndh-bar-card__remove" title="Xoá thanh này" aria-label="Xoá thanh này">×</button>
			</div>
			<div class="ndh-bar-card__body">
				<?php if ( $variants ) : ?>
					<div class="ndh-field ndh-field--variant">
						<label for="<?php echo esc_attr( $id ); ?>_variant">Mã nhôm <abbr class="required" title="bắt buộc">*</abbr></label>
						<select id="<?php echo esc_attr( $id ); ?>_variant" class="ndh-variant" name="<?php echo esc_attr( $name ); ?>[variant]">
							<?php foreach ( $variants as $v ) : ?>
								<option value="<?php echo esc_attr( $v['code'] ); ?>" <?php selected( $bar['variant'], $v['code'] ); ?>><?php echo esc_html( $v['label'] . ' — ' . wp_strip_all_tags( wc_price( $v['price_m'] ) ) . '/m' ); ?></option>
							<?php endforeach; ?>
						</select>
						<small class="ndh-variant__info"></small>
					</div>
				<?php endif; ?>
				<div class="ndh-bar-card__row">
					<div class="ndh-field">
						<label for="<?php echo esc_attr( $id ); ?>_len">Chiều dài cắt (mm) <abbr class="required" title="bắt buộc">*</abbr></label>
						<div class="ndh-input-unit">
							<input type="number" id="<?php echo esc_attr( $id ); ?>_len" class="ndh-len" name="<?php echo esc_attr( $name ); ?>[len]" inputmode="decimal" step="0.5"
								min="<?php echo esc_attr( $cfg['min_len'] ); ?>" max="<?php echo esc_attr( $cfg['max_len'] ); ?>"
								value="<?php echo esc_attr( $bar['len'] ? $bar['len'] : '' ); ?>" placeholder="VD: 1250">
							<span>mm</span>
						</div>
						<small>Từ <?php echo esc_html( number_format_i18n( $cfg['min_len'] ) ); ?> đến <?php echo esc_html( number_format_i18n( $cfg['max_len'] ) ); ?> mm. Dung sai ±0,5 mm.</small>
					</div>
					<div class="ndh-field ndh-field--qty">
						<label for="<?php echo esc_attr( $id ); ?>_qty">Số thanh</label>
						<input type="number" id="<?php echo esc_attr( $id ); ?>_qty" class="ndh-qty" name="<?php echo esc_attr( $name ); ?>[qty]" min="1" max="999" step="1" inputmode="numeric" value="<?php echo esc_attr( $bar['qty'] ); ?>">
					</div>
				</div>

				<div class="ndh-diagram" aria-hidden="true"><svg class="ndh-diagram__svg" viewBox="0 0 360 154" preserveAspectRatio="xMidYMid meet"></svg></div>

				<?php if ( $cfg['drill_sizes'] ) : ?>
					<fieldset class="ndh-field ndh-holes">
						<legend>Khoan lỗ <span class="ndh-fee">+<?php echo wp_kses_post( wc_price( $cfg['drill_fee'] ) ); ?>/lỗ</span></legend>
						<?php if ( $cfg['slots'] > 1 ) : ?>
							<small>Vị trí tính từ <strong>đầu A</strong> tới tâm lỗ. Lỗ khoan xuyên suốt thanh. <strong>Mặt 1</strong> = mặt rộng 40 mm có 2 rãnh (chọn rãnh 1, rãnh 2 hoặc cả 2 rãnh — tính 2 lỗ); <strong>Mặt 2</strong> = mặt hẹp 20 mm, 1 rãnh.</small>
						<?php else : ?>
							<small>Vị trí tính từ <strong>đầu A</strong> tới tâm lỗ. Lỗ khoan xuyên suốt thanh (qua 2 vách đối diện). Mặt 2 vuông góc với Mặt 1; <strong>Cả 2 mặt</strong> tính như 2 lỗ.</small>
						<?php endif; ?>
						<div class="ndh-holes__list">
							<?php foreach ( $bar['holes'] as $j => $h ) : ?>
								<?php self::hole_row( $cfg, $i, $j, $h ); ?>
							<?php endforeach; ?>
						</div>
						<div class="ndh-holes__actions">
							<button type="button" class="ndh-add-hole">+ Thêm lỗ</button>
							<button type="button" class="ndh-add-even" title="Chia đều các lỗ trên chiều dài thanh">Chia đều…</button>
						</div>
					</fieldset>
				<?php endif; ?>

				<?php if ( $cfg['tap_sizes'] ) : ?>
					<fieldset class="ndh-field ndh-taps">
						<legend>Taro ren lỗ tâm <span class="ndh-fee">+<?php echo wp_kses_post( wc_price( $cfg['tap_fee'] ) ); ?>/đầu</span></legend>
						<div class="ndh-taps__grid">
							<?php foreach ( array( 'a' => 'Đầu A', 'b' => 'Đầu B' ) as $end => $label ) : ?>
								<div class="ndh-tap-end">
									<label><?php echo esc_html( $label ); ?>
										<select name="<?php echo esc_attr( "{$name}[tap_{$end}]" ); ?>" class="ndh-tap ndh-tap-<?php echo esc_attr( $end ); ?>">
											<option value="">Không taro</option>
											<?php foreach ( $cfg['tap_sizes'] as $size ) : ?>
												<option value="<?php echo esc_attr( $size ); ?>" <?php selected( $bar[ "tap_{$end}" ], $size ); ?>><?php echo esc_html( $size ); ?></option>
											<?php endforeach; ?>
										</select>
									</label>
									<?php if ( $cfg['slots'] > 1 ) : ?>
										<label>Lỗ taro
											<select name="<?php echo esc_attr( "{$name}[tap_{$end}_hole]" ); ?>" class="ndh-taphole ndh-taphole-<?php echo esc_attr( $end ); ?>">
												<?php foreach ( self::CORES as $k => $cl ) : ?>
													<option value="<?php echo esc_attr( $k ); ?>" <?php selected( isset( $bar[ "tap_{$end}_hole" ] ) ? (int) $bar[ "tap_{$end}_hole" ] : 1, $k ); ?>><?php echo esc_html( $cl ); ?></option>
												<?php endforeach; ?>
											</select>
										</label>
									<?php endif; ?>
								</div>
							<?php endforeach; ?>
						</div>
					</fieldset>
				<?php endif; ?>

				<div class="ndh-field">
					<label for="<?php echo esc_attr( $id ); ?>_note">Ghi chú gia công</label>
					<textarea id="<?php echo esc_attr( $id ); ?>_note" class="ndh-note" name="<?php echo esc_attr( $name ); ?>[note]" rows="2" maxlength="300" placeholder="VD: lỗ khoan xuyên 2 mặt, vát mép đầu thanh…"><?php echo esc_textarea( $bar['note'] ); ?></textarea>
				</div>

				<div class="ndh-summary">
					<div class="ndh-summary__rows"></div>
					<div class="ndh-summary__total"><span>Giá 1 thanh</span><strong class="ndh-total">—</strong></div>
					<div class="ndh-grand"></div>
				</div>
			</div>
		</section>
		<?php
	}

	private static function hole_row( $cfg, $b, $i, $h ) {
		$name = "ndh_bars[{$b}][holes][{$i}]";
		?>
		<div class="ndh-hole<?php echo $cfg['slots'] > 1 ? ' ndh-hole--slots' : ''; ?>">
			<label><span>Vị trí (mm)</span>
				<input type="number" step="0.5" min="0" inputmode="decimal" name="<?php echo esc_attr( $name ); ?>[pos]" value="<?php echo esc_attr( $h['pos'] ); ?>" class="ndh-hole__pos">
			</label>
			<label><span>Đường kính</span>
				<select name="<?php echo esc_attr( $name ); ?>[dia]">
					<?php foreach ( $cfg['drill_sizes'] as $d ) : ?>
						<option value="<?php echo esc_attr( $d ); ?>" <?php selected( (string) $h['dia'], (string) $d ); ?>><?php echo esc_html( self::dia_label( $d ) ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<label><span>Mặt khoan</span>
				<select name="<?php echo esc_attr( $name ); ?>[face]" class="ndh-hole__face">
					<?php foreach ( self::FACES as $f => $fl ) : ?>
						<option value="<?php echo esc_attr( $f ); ?>" <?php selected( (int) $h['face'], $f ); ?>><?php echo esc_html( $fl ); ?></option>
					<?php endforeach; ?>
				</select>
			</label>
			<?php if ( $cfg['slots'] > 1 ) : ?>
				<label><span>Rãnh (Mặt 1)</span>
					<select name="<?php echo esc_attr( $name ); ?>[slot]" class="ndh-hole__slot">
						<?php foreach ( self::SLOTS as $k => $sl ) : ?>
							<option value="<?php echo esc_attr( $k ); ?>" <?php selected( isset( $h['slot'] ) ? (int) $h['slot'] : 1, $k ); ?>><?php echo esc_html( $sl ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			<?php endif; ?>
			<button type="button" class="ndh-hole__remove" aria-label="Xoá lỗ">×</button>
		</div>
		<?php
	}

	/* =================================================================
	 * Giỏ hàng
	 * ================================================================= */

	/**
	 * Đọc các thanh khách gửi lên từ form sản phẩm (chưa kiểm tra hợp lệ).
	 * Mỗi phần tử: thông số gia công (len, holes, tap_a, tap_b, note) + qty (số thanh).
	 */
	private static function read_request() {
		// phpcs:disable WordPress.Security.NonceVerification -- form thêm vào giỏ của WooCommerce không dùng nonce.
		if ( ! isset( $_POST['ndh_bars'] ) || ! is_array( $_POST['ndh_bars'] ) ) {
			return array();
		}
		$bars = array();
		foreach ( wp_unslash( $_POST['ndh_bars'] ) as $raw ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- làm sạch từng trường trong parse_bar().
			if ( is_array( $raw ) ) {
				$bars[] = self::parse_bar( $raw );
			}
		}
		// phpcs:enable
		return $bars;
	}

	private static function parse_bar( array $raw ) {
		$holes = array();
		if ( isset( $raw['holes'] ) && is_array( $raw['holes'] ) ) {
			foreach ( $raw['holes'] as $h ) {
				if ( ! is_array( $h ) || ! isset( $h['pos'] ) || '' === trim( (string) $h['pos'] ) ) {
					continue;
				}
				$holes[] = array(
					'pos'  => round( (float) str_replace( ',', '.', (string) $h['pos'] ), 1 ),
					'dia'  => isset( $h['dia'] ) ? sanitize_text_field( (string) $h['dia'] ) : '',
					'face' => isset( $h['face'] ) && isset( self::FACES[ (int) $h['face'] ] ) ? (int) $h['face'] : 1,
					'slot' => isset( $h['slot'] ) && isset( self::SLOTS[ (int) $h['slot'] ] ) ? (int) $h['slot'] : 1,
				);
			}
		}
		usort( $holes, static function ( $a, $b ) {
			return $a['pos'] <=> $b['pos'];
		} );
		$text = static function ( $key ) use ( $raw ) {
			return isset( $raw[ $key ] ) && is_scalar( $raw[ $key ] ) ? sanitize_text_field( (string) $raw[ $key ] ) : '';
		};
		return array(
			'variant' => $text( 'variant' ),
			'len'   => round( (float) str_replace( ',', '.', $text( 'len' ) ), 1 ),
			'holes' => $holes,
			'tap_a' => $text( 'tap_a' ),
			'tap_b' => $text( 'tap_b' ),
			'tap_a_hole' => isset( self::CORES[ (int) $text( 'tap_a_hole' ) ] ) ? (int) $text( 'tap_a_hole' ) : 1,
			'tap_b_hole' => isset( self::CORES[ (int) $text( 'tap_b_hole' ) ] ) ? (int) $text( 'tap_b_hole' ) : 1,
			'note'  => isset( $raw['note'] ) && is_scalar( $raw['note'] ) ? mb_substr( sanitize_textarea_field( (string) $raw['note'] ), 0, 300 ) : '',
			'qty'   => max( 1, min( 999, (int) $text( 'qty' ) ) ),
		);
	}

	/** Thông số gia công của một thanh (bỏ số lượng) — lưu vào dòng giỏ hàng / đơn hàng. */
	private static function spec_of( array $bar ) {
		unset( $bar['qty'] );
		return $bar;
	}

	/** Trả về danh sách lỗi (rỗng nếu hợp lệ). */
	public static function errors( array $cfg, array $spec ) {
		$err = array();
		if ( $cfg['variants'] ) {
			$cfg = self::with_variant( $cfg, $spec );
			if ( empty( $cfg['variant'] ) ) {
				$err[] = 'Chưa chọn mã nhôm.';
			}
		}
		if ( $spec['len'] < $cfg['min_len'] || $spec['len'] > $cfg['max_len'] ) {
			$err[] = sprintf( 'Chiều dài phải từ %s đến %s mm.', number_format_i18n( $cfg['min_len'] ), number_format_i18n( $cfg['max_len'] ) );
		}
		if ( count( $spec['holes'] ) > $cfg['max_holes'] ) {
			$err[] = sprintf( 'Tối đa %d lỗ khoan mỗi thanh.', $cfg['max_holes'] );
		}
		if ( $spec['holes'] && ! $cfg['drill_sizes'] ) {
			$err[] = 'Sản phẩm này không hỗ trợ khoan lỗ.';
		}
		foreach ( $spec['holes'] as $n => $h ) {
			if ( $h['pos'] < $cfg['edge_min'] || $h['pos'] > $spec['len'] - $cfg['edge_min'] ) {
				$err[] = sprintf( 'Lỗ thứ %d: vị trí %s mm phải cách hai đầu thanh ít nhất %d mm.', $n + 1, $h['pos'], $cfg['edge_min'] );
			}
			if ( ! in_array( $h['dia'], $cfg['drill_sizes'], true ) ) {
				$err[] = sprintf( 'Lỗ thứ %d: đường kính không hợp lệ.', $n + 1 );
			}
			if ( ! isset( self::FACES[ $h['face'] ] ) ) {
				$err[] = sprintf( 'Lỗ thứ %d: mặt khoan không hợp lệ.', $n + 1 );
			}
		}
		foreach ( array( 'tap_a' => 'A', 'tap_b' => 'B' ) as $k => $end ) {
			if ( '' !== $spec[ $k ] && ! in_array( $spec[ $k ], $cfg['tap_sizes'], true ) ) {
				$err[] = "Cỡ ren taro đầu {$end} không hợp lệ.";
			}
		}
		return $err;
	}

	public static function validate( $passed, $product_id, $qty ) {
		self::$pending = null;
		$product       = wc_get_product( $product_id );
		if ( ! self::is_cut( $product ) ) {
			return $passed;
		}
		$bars = self::read_request();
		if ( ! $bars ) {
			wc_add_notice( 'Vui lòng nhập thông số gia công cho ít nhất một thanh.', 'error' );
			return false;
		}
		if ( count( $bars ) > self::MAX_BARS ) {
			wc_add_notice( sprintf( 'Tối đa %d loại thanh mỗi lần thêm vào giỏ.', self::MAX_BARS ), 'error' );
			return false;
		}
		$cfg    = self::config( $product );
		$errors = array();
		foreach ( $bars as $n => $bar ) {
			$bars[ $n ] = $bar = self::normalize( $cfg, $bar );
			foreach ( self::errors( $cfg, $bar ) as $e ) {
				$errors[] = ( count( $bars ) > 1 ? 'Thanh ' . ( $n + 1 ) . ': ' : '' ) . $e;
			}
		}
		foreach ( $errors as $e ) {
			wc_add_notice( $e, 'error' );
		}
		if ( $passed && ! $errors ) {
			foreach ( $bars as &$bar ) {
				// Lưu tên mã vào thông số để giỏ hàng / đơn hàng ghi rõ "Mã nhôm".
				$vc = self::with_variant( $cfg, $bar );
				if ( ! empty( $vc['variant'] ) ) {
					$bar['variant_name'] = $vc['variant']['label'];
				} else {
					unset( $bar['variant'] );
				}
			}
			unset( $bar );
			self::$pending = array( 'product' => (int) $product_id, 'bars' => $bars );
		}
		return $passed && ! $errors;
	}

	/** Thanh đầu tiên đi theo luồng thêm vào giỏ của WooCommerce; các thanh sau thêm trong add_remaining_bars(). */
	public static function cart_item_data( $data, $product_id ) {
		if ( isset( $data['ndh'] ) ) {
			return $data; // Thanh 2..n: thông số đã truyền sẵn.
		}
		if ( self::$pending && (int) $product_id === self::$pending['product'] ) {
			// Mỗi thông số khác nhau là một dòng riêng trong giỏ; cùng thông số thì cộng dồn số lượng.
			$data['ndh'] = self::spec_of( self::$pending['bars'][0] );
		}
		return $data;
	}

	public static function first_bar_qty( $qty, $product_id ) {
		if ( ! self::$adding && self::$pending && (int) $product_id === self::$pending['product'] ) {
			return self::$pending['bars'][0]['qty'];
		}
		return $qty;
	}

	public static function add_remaining_bars( $cart_item_key, $product_id ) {
		if ( self::$adding || ! self::$pending || (int) $product_id !== self::$pending['product'] ) {
			return;
		}
		$bars          = self::$pending['bars'];
		self::$pending = null;
		self::$adding  = true;
		foreach ( array_slice( $bars, 1 ) as $bar ) {
			WC()->cart->add_to_cart( $product_id, $bar['qty'], 0, array(), array( 'ndh' => self::spec_of( $bar ) ) );
		}
		self::$adding    = false;
		self::$set_added = true;
		self::$added_set = array( 'types' => count( $bars ), 'pieces' => array_sum( wp_list_pluck( $bars, 'qty' ) ) );
	}

	public static function added_message( $message, $products ) {
		if ( ! self::$added_set ) {
			return $message;
		}
		$name = '';
		foreach ( array_keys( (array) $products ) as $pid ) {
			$name = get_the_title( $pid );
		}
		$text = self::$added_set['types'] > 1
			? sprintf( 'Đã thêm bộ %1$d loại thanh (tổng %2$d thanh) “%3$s” vào giỏ hàng.', self::$added_set['types'], self::$added_set['pieces'], $name )
			: sprintf( 'Đã thêm %1$d thanh “%2$s” vào giỏ hàng.', self::$added_set['pieces'], $name );
		self::$added_set = null;
		return sprintf( '<a href="%s" tabindex="1" class="button wc-forward">%s</a> %s', esc_url( wc_get_cart_url() ), esc_html__( 'View cart', 'woocommerce' ), esc_html( $text ) );
	}

	public static function apply_prices( $cart ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		foreach ( $cart->get_cart() as $item ) {
			if ( isset( $item['ndh'] ) && self::is_cut( $item['data'] ) ) {
				$item['data']->set_price( self::calc( self::config( $item['data'] ), $item['ndh'] ) );
			}
		}
	}

	/** Mô tả thông số gia công thành các cặp nhãn => giá trị dễ đọc. */
	public static function describe( array $spec ) {
		$fmt = static function ( $n ) {
			return rtrim( rtrim( number_format( (float) $n, 1, ',', '.' ), '0' ), ',' );
		};
		$out = array();
		if ( ! empty( $spec['variant_name'] ) ) {
			$out['Mã nhôm'] = $spec['variant_name'];
		}
		$out['Chiều dài'] = $fmt( $spec['len'] ) . ' mm';
		if ( $spec['holes'] ) {
			$holes = array();
			foreach ( $spec['holes'] as $h ) {
				$where   = mb_strtolower( self::FACES[ $h['face'] ] ?? 'Mặt 1' ) . ( isset( $h['slot'] ) ? ', ' . ( 3 === (int) $h['face'] ? 'mặt 1 ' : '' ) . mb_strtolower( self::SLOTS[ (int) $h['slot'] ] ?? '' ) : '' );
				$holes[] = sprintf( '%s mm (%s, %s)', $fmt( $h['pos'] ), self::dia_label( $h['dia'] ), $where );
			}
			$n = self::drill_count( $spec );
			$out['Khoan lỗ'] = count( $holes ) . ' vị trí' . ( $n !== count( $holes ) ? " ({$n} lỗ)" : '' ) . ': ' . implode( '; ', $holes );
		}
		foreach ( array( 'a' => 'A', 'b' => 'B' ) as $e => $E ) {
			if ( '' !== $spec[ "tap_{$e}" ] ) {
				$out[ "Taro đầu {$E}" ] = $spec[ "tap_{$e}" ] . ( isset( $spec[ "tap_{$e}_hole" ] ) ? ' (' . mb_strtolower( self::CORES[ (int) $spec[ "tap_{$e}_hole" ] ] ?? '' ) . ')' : '' );
			}
		}
		if ( '' !== $spec['note'] ) {
			$out['Ghi chú'] = $spec['note'];
		}
		return $out;
	}

	public static function display_item_data( $data, $item ) {
		if ( isset( $item['ndh'] ) ) {
			foreach ( self::describe( $item['ndh'] ) as $k => $v ) {
				$data[] = array( 'key' => $k, 'value' => esc_html( $v ) );
			}
		}
		return $data;
	}

	public static function order_item_meta( $order_item, $key, $values ) {
		if ( isset( $values['ndh'] ) ) {
			foreach ( self::describe( $values['ndh'] ) as $k => $v ) {
				$order_item->add_meta_data( $k, $v );
			}
			// Bản máy đọc được, để xuất phiếu gia công / tích hợp sau này.
			$order_item->add_meta_data( '_ndh_spec', $values['ndh'] );
		}
	}

	/* =================================================================
	 * Thông số kỹ thuật
	 * ================================================================= */

	public static function get_specs( $product ) {
		$specs = array();
		foreach ( self::SPECS as $key => $label ) {
			$v = $product->get_meta( "_ndh_{$key}" );
			if ( '' !== $v ) {
				$specs[ $label ] = $v;
			}
		}
		return $specs;
	}

	public static function product_tab( $tabs ) {
		global $product;
		if ( $product && self::get_specs( $product ) ) {
			$tabs['ndh_specs'] = array(
				'title'    => 'Thông số kỹ thuật',
				'priority' => 15,
				'callback' => static function () {
					global $product;
					echo '<table class="woocommerce-product-attributes shop_attributes"><tbody>';
					foreach ( self::get_specs( $product ) as $l => $v ) {
						printf( '<tr><th>%s</th><td>%s</td></tr>', esc_html( $l ), esc_html( $v ) );
					}
					echo '</tbody></table>';
					$variants = self::variants( $product );
					if ( $variants ) {
						echo '<h3>Các mã nhôm</h3><div class="ndh-variants-wrap"><table class="shop_table ndh-variants"><thead><tr><th>Mã</th><th>Rãnh</th><th>Lỗ tâm</th><th>Bề mặt</th><th>Đơn giá</th></tr></thead><tbody>';
						foreach ( $variants as $v ) {
							printf(
								'<tr><td><strong>%s</strong></td><td>%s</td><td>%s</td><td>%s</td><td>%s/m</td></tr>',
								esc_html( $v['label'] ), esc_html( $v['slot'] ), esc_html( $v['center_hole'] ), esc_html( $v['finish'] ), wp_kses_post( wc_price( $v['price_m'] ) )
							);
						}
						echo '</tbody></table></div>';
					}
				},
			);
		}
		return $tabs;
	}

	public static function summary_specs() {
		global $product;
		$specs = self::get_specs( $product );
		if ( ! $specs ) {
			return;
		}
		echo '<ul class="ndh-chips">';
		foreach ( $specs as $l => $v ) {
			printf( '<li><span>%s</span> %s</li>', esc_html( $l ), esc_html( $v ) );
		}
		echo '</ul>';
	}

	/* =================================================================
	 * Checkout Việt Nam
	 * ================================================================= */

	public static function address_fields( $fields ) {
		unset( $fields['postcode'], $fields['address_2'], $fields['last_name'] );
		$fields['first_name']['label'] = 'Họ và tên';
		$fields['first_name']['class'] = array( 'form-row-wide' );
		$fields['company']['label']    = 'Công ty / xưởng (nếu cần xuất hoá đơn)';
		$fields['company']['required'] = false;
		$fields['address_1']['label']       = 'Địa chỉ';
		$fields['address_1']['placeholder'] = 'Số nhà, tên đường, phường/xã, quận/huyện';
		$fields['city']['label']            = 'Tỉnh / Thành phố';
		if ( isset( $fields['state'] ) ) {
			$fields['state']['required'] = false;
		}
		return $fields;
	}

	public static function checkout_fields( $fields ) {
		if ( isset( $fields['billing']['billing_phone'] ) ) {
			$fields['billing']['billing_phone']['required'] = true;
			$fields['billing']['billing_phone']['class']    = array( 'form-row-wide' );
		}
		if ( isset( $fields['billing']['billing_email'] ) ) {
			$fields['billing']['billing_email']['required'] = false;
			$fields['billing']['billing_email']['class']    = array( 'form-row-wide' );
		}
		if ( isset( $fields['order']['order_comments'] ) ) {
			$fields['order']['order_comments']['placeholder'] = 'VD: giao giờ hành chính, cần xuất hoá đơn VAT (ghi mã số thuế)…';
		}
		return $fields;
	}

	/* =================================================================
	 * Hotline / Zalo
	 * ================================================================= */

	public static function register_settings() {
		foreach ( array( 'ndh_phone' => 'Hotline', 'ndh_zalo' => 'Số Zalo' ) as $opt => $label ) {
			register_setting( 'general', $opt, array( 'sanitize_callback' => array( __CLASS__, 'sanitize_phone' ) ) );
			add_settings_field( $opt, $label . ' (cửa hàng)', static function () use ( $opt ) {
				printf( '<input type="text" class="regular-text" name="%1$s" value="%2$s" />', esc_attr( $opt ), esc_attr( get_option( $opt ) ) );
			}, 'general' );
		}
	}

	public static function sanitize_phone( $v ) {
		return preg_replace( '/[^0-9+]/', '', (string) $v );
	}

	public static function floating_contact() {
		$phone = get_option( 'ndh_phone' );
		$zalo  = get_option( 'ndh_zalo' );
		if ( ! $phone && ! $zalo ) {
			return;
		}
		echo '<div class="ndh-float" aria-label="Liên hệ nhanh">';
		if ( $zalo ) {
			printf( '<a class="ndh-float__zalo" href="%s" target="_blank" rel="noopener">Zalo</a>', esc_url( 'https://zalo.me/' . $zalo ) );
		}
		if ( $phone ) {
			printf( '<a class="ndh-float__call" href="%s">Gọi %s</a>', esc_url( 'tel:' . $phone ), esc_html( $phone ) );
		}
		echo '</div>';
	}
}

add_action( 'plugins_loaded', array( 'NDH_Gia_Cong', 'init' ) );
