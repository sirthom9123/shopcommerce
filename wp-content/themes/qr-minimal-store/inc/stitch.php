<?php
/**
 * Stitch Express / Stitch Pay Later messaging (theme side only; the payment plugin itself is untouched).
 *
 * Everything here switches off by itself if no Stitch gateway is enabled.
 *
 * @package qr-minimal-store
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * True when a Stitch gateway is enabled in WooCommerce > Payments.
 */
function qr_minimal_store_stitch_active() {
	static $active = null;
	if ( null !== $active ) {
		return $active;
	}
	$active = (bool) apply_filters( 'qr_minimal_store_stitch_active', false );
	if ( $active ) {
		return $active;
	}
	if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			if ( false !== strpos( (string) $id, 'stitch' ) && 'yes' === $gateway->enabled ) {
				$active = true;
				break;
			}
		}
	}
	return $active;
}

/**
 * "Payfast" or "Payfast or Stitch", for trust lines.
 */
function qr_minimal_store_payment_processor_label() {
	return qr_minimal_store_stitch_active()
		? __( 'Payfast or Stitch', 'qr-minimal-store' )
		: __( 'Payfast', 'qr-minimal-store' );
}

/**
 * Official Stitch logo: the markup Stitch's own plugin widget outputs (white wordmark on
 * Stitch purple), unaltered apart from sizing and an accessible name.
 */
function qr_minimal_store_stitch_logo() {
	$svg = <<<'SVG'
<svg viewBox="0 0 996 171" fill="none" xmlns="http://www.w3.org/2000/svg" preserveAspectRatio="xMidYMid meet" role="img" aria-label="Stitch" focusable="false"><g clip-path="url(#qr-stitch-clip)"><path d="M182.115 85.5L190.451 77.1637C203.347 64.2675 220.875 57 239.186 57H307.301C338.723 57 364.23 82.5075 364.23 113.929C364.23 145.492 338.722 171 307.23 171H110.865V142.5H307.23C322.976 142.5 335.73 129.746 335.73 114C335.73 98.2537 322.976 85.5 307.23 85.5H182.115ZM57 85.5C41.2537 85.5 28.5 72.7463 28.5 57C28.5 41.2537 41.2537 28.5 57 28.5H253.365V0H57C25.5075 0 0 25.5075 0 57C0 88.4925 25.5075 114 57 114H125.044C143.284 114 160.811 106.733 173.779 93.8363L182.115 85.5H57Z" fill="#FFFFFF"></path><path d="M495.9 90.63C499.819 95.2613 501.814 101.531 501.814 109.44C501.814 116.28 499.819 122.336 495.757 127.538C491.767 132.739 486.281 136.8 479.441 139.579C472.601 142.429 464.977 143.854 456.641 143.854C441.75 143.854 429.78 140.434 420.731 133.594C411.682 126.754 407.122 117.206 406.98 104.951H425.291C425.576 111.791 428.64 117.42 434.34 121.695C440.04 126.041 447.521 128.179 456.57 128.179C464.621 128.179 471.105 126.611 476.164 123.405C481.151 120.199 483.645 115.995 483.645 110.794C483.645 106.305 482.434 102.885 480.083 100.534C477.731 98.1825 474.596 96.5438 470.82 95.6175C467.044 94.6913 461.629 93.8363 454.646 92.91C444.814 91.6988 436.763 90.1313 430.493 88.2075C424.223 86.2838 419.164 83.1488 415.316 78.945C411.469 74.67 409.474 68.8275 409.474 61.4175C409.474 54.72 411.397 48.735 415.174 43.5338C418.95 38.3325 424.151 34.2713 430.706 31.35C437.261 28.4288 444.671 27.0038 452.865 27.0038C466.26 27.0038 477.161 30.1388 485.64 36.4088C494.047 42.6788 498.75 51.585 499.605 63.1988H481.294C480.581 57.2138 477.66 52.2975 472.601 48.45C467.542 44.6025 461.201 42.6075 453.577 42.6075C445.954 42.6075 439.541 44.175 434.767 47.3813C429.994 50.5875 427.642 54.7913 427.642 59.9925C427.642 63.84 428.783 66.8325 430.991 68.8988C433.2 70.965 436.121 72.39 439.612 73.1738C443.104 73.8863 448.447 74.7413 455.572 75.6675C465.547 76.8788 473.812 78.5175 480.296 80.5838C486.78 82.65 491.981 85.9988 495.971 90.63H495.9ZM544.208 45.2438H573.064V28.5H544.208V0H525.896V28.5H505.305V45.2438H525.896V112.718C525.896 122.978 528.176 130.53 532.736 135.304C537.296 140.078 544.92 142.429 555.679 142.429H576.697V125.685H544.279V45.2438H544.208ZM744.42 43.4625C752.471 43.4625 759.311 45.6 765.011 49.9463C770.64 54.2925 774.416 60.0638 776.198 67.4025H794.722C792.514 54.8625 787.028 45.03 778.264 37.905C769.5 30.78 758.456 27.1463 745.061 27.1463C734.018 27.1463 724.256 29.5688 715.778 34.4138C707.299 39.2588 700.673 46.0988 695.97 54.8625C691.268 63.6263 688.916 73.815 688.916 85.2863C688.916 96.7575 691.196 106.946 695.828 115.781C700.459 124.616 706.943 131.528 715.279 136.444C723.615 141.36 733.305 143.854 744.349 143.854C757.886 143.854 769.073 140.22 777.908 133.024C786.671 125.828 792.3 115.853 794.651 103.17H776.34C774.701 110.794 771.068 116.708 765.368 121.054C759.668 125.4 752.685 127.538 744.349 127.538C733.447 127.538 724.613 123.619 717.844 115.781C711.075 107.944 707.655 97.755 707.655 85.2863C707.655 72.8175 711.075 62.8425 717.844 55.0763C724.613 47.31 733.447 43.4625 744.349 43.4625H744.42ZM895.47 39.6863C886.991 31.35 875.805 27.1463 861.911 27.1463C853.005 27.1463 845.381 28.9988 839.254 32.7038C833.055 36.4088 828.139 41.2538 824.363 47.2388V0H806.051V142.5H824.363V85.5C824.363 72.675 827.426 62.5575 833.625 55.0763C839.824 47.595 848.16 43.89 858.776 43.89C868.751 43.89 876.446 46.9538 881.79 53.1525C887.134 59.3513 889.841 68.3288 889.841 80.085V142.429H908.153V78.945C908.153 61.0613 903.878 47.9513 895.399 39.615L895.47 39.6863ZM655.429 45.2438H684.285V28.5H655.429V0H637.118V28.5H616.526V45.2438H637.118V112.718C637.118 122.978 639.398 130.53 643.958 135.304C648.518 140.078 656.141 142.429 666.9 142.429H687.919V125.685H655.5V45.2438H655.429ZM585.604 18.3113H603.915V0H585.604V18.3113ZM585.604 142.5H603.915V28.5H585.604V142.5Z" fill="#FFFFFF"></path></g><defs><clipPath id="qr-stitch-clip"><rect width="908.152" height="171" fill="#FFFFFF"></rect></clipPath></defs></svg>
SVG;
	return '<span class="qr-stitch-logo">' . $svg . '</span>'; // Static markup, nothing user-supplied.
}

/**
 * Short paragraph for the "Pay your way" blocks (home, gaming landing). Empty when Stitch is off.
 * Stitch's own qualifiers are kept; no instalment count or amount.
 */
function qr_minimal_store_stitch_payway_markup() {
	if ( ! qr_minimal_store_stitch_active() ) {
		return '';
	}
	return sprintf(
		'<p class="qr-payway__stitch">%1$s %2$s %3$s</p>',
		esc_html__( 'Or split your purchase into interest-free instalments with Stitch Pay Later.', 'qr-minimal-store' ),
		esc_html__( 'No interest or fees when you pay on time. Subject to a credit and affordability check.', 'qr-minimal-store' ),
		qr_minimal_store_stitch_logo() // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
	);
}

/**
 * Footer payment strip: the qr-payment-badges strip (Payfast, Mobicred, RCS; plugin untouched)
 * plus a Stitch Pay Later line when Stitch is enabled.
 */
function qr_minimal_store_footer_payment_strip() {
	if ( function_exists( 'qr_payment_badges_strip' ) ) {
		qr_payment_badges_strip();
	}
	if ( ! qr_minimal_store_stitch_active() ) {
		return;
	}
	printf(
		'<p class="qr-pay-strip qr-pay-strip--stitch"><span class="qr-pay-strip__label">%1$s</span>%2$s<small class="qr-pay-strip__note">%3$s</small></p>',
		esc_html__( 'Pay later with', 'qr-minimal-store' ),
		qr_minimal_store_stitch_logo(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		esc_html__( 'No interest or fees when you pay on time. Subject to a credit and affordability check.', 'qr-minimal-store' )
	);
}

// Cart: Stitch Pay Later box (no amounts or instalment counts: Stitch's own plugin text varies, and the cart total changes in the browser).
// Placed before the Mobicred line and Payfast/Mobicred logo strip (qr-payment-badges appends those at priority 10).
add_filter( 'render_block_woocommerce/cart-accepted-payment-methods-block', 'qr_minimal_store_cart_stitch_box', 9 );
function qr_minimal_store_cart_stitch_box( $content ) {
	if ( ! qr_minimal_store_stitch_active() ) {
		return $content;
	}
	return $content . sprintf(
		'<div class="qr-credit-line qr-credit-line--cart qr-stitch-line"><span class="qr-stitch-line__text">%1$s</span>%2$s<p class="qr-stitch-line__fine">%3$s <a href="%4$s" target="_blank" rel="noopener noreferrer">%5$s<span class="screen-reader-text"> %6$s</span></a></p></div>',
		esc_html__( 'Or pay in interest-free instalments with Stitch Pay Later.', 'qr-minimal-store' ),
		qr_minimal_store_stitch_logo(), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static SVG.
		esc_html__( 'No interest or fees when you pay on time. Subject to a credit and affordability check.', 'qr-minimal-store' ),
		esc_url( 'https://stitch.me/pay-later' ),
		esc_html__( 'More about Stitch Pay Later', 'qr-minimal-store' ),
		esc_html__( '(opens in a new tab)', 'qr-minimal-store' )
	);
}
