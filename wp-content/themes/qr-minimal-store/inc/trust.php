<?php
/**
 * Trust signals: business details, WhatsApp, courier email wording, email footer address.
 * Details come from qr-store-bootstrap (qr_store_business) with the same values as fallback.
 *
 * @package QR_Minimal_Store
 */

defined( 'ABSPATH' ) || exit;

/**
 * @return array<string, string>
 */
function qr_minimal_store_business() {
	if ( function_exists( 'qr_store_business' ) ) {
		return qr_store_business();
	}
	return array(
		'company'      => 'Yehuda Solutions (Pty) Ltd',
		'trading_as'   => 'Y-Store',
		'reg_no'       => '2026/092132/07',
		'phone'        => '064 513 3490',
		'phone_intl'   => '+27 64 513 3490',
		'whatsapp_url' => 'https://wa.me/27645133490',
		'street'       => '22 Etienne Street, Equestria',
		'city'         => 'Pretoria',
		'postcode'     => '0054',
		'hours'        => '8:00 to 17:00, Monday to Friday',
		'response'     => 'Payments made before 13:00 on a working day are processed the same day and sent out the following day.',
	);
}

/**
 * @return string
 */
function qr_minimal_store_contact_url() {
	return home_url( '/contact/' );
}

/**
 * Small "Pay securely · returns · WhatsApp" line for cart and checkout (escaped HTML).
 *
 * @return string
 */
function qr_minimal_store_reassurance_line() {
	$biz = qr_minimal_store_business();
	return sprintf(
		'<p class="qr-reassure">%1$s &middot; %2$s &middot; %3$s <a href="%4$s" rel="noopener">%5$s</a></p>',
		/* translators: %s: payment processor(s) */
		esc_html( sprintf( __( 'Secure payment via %s', 'qr-minimal-store' ), qr_minimal_store_payment_processor_label() ) ),
		esc_html__( '30-day returns', 'qr-minimal-store' ),
		esc_html__( 'Questions?', 'qr-minimal-store' ),
		esc_url( $biz['whatsapp_url'] ),
		esc_html__( 'WhatsApp us', 'qr-minimal-store' )
	);
}

// Cart: same line under the checkout button.
add_filter( 'render_block_woocommerce/proceed-to-checkout-block', 'qr_minimal_store_cart_reassurance_block', 20 );
function qr_minimal_store_cart_reassurance_block( $content ) {
	return $content . qr_minimal_store_reassurance_line();
}

// Floating WhatsApp button (small screens only via CSS; not in the checkout flow).
add_action( 'wp_footer', 'qr_minimal_store_whatsapp_button', 5 );
function qr_minimal_store_whatsapp_button() {
	if ( is_admin() || qr_minimal_store_is_checkout_flow() ) {
		return;
	}
	$biz = qr_minimal_store_business();
	printf(
		'<a class="qr-wa-float" href="%1$s" rel="noopener" aria-label="%2$s"><svg width="26" height="26" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" focusable="false"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5.1-1.3A10 10 0 1 0 12 2zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.700 6.700 0 0 1-3.300-2.900c-.2-.4.2-.4.700-1.300.1-.2 0-.3 0-.4l-.8-1.800c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.200 5.300 5.300 0 0 0 1.100 2.800 12 12 0 0 0 4.600 4c1.700.7 2.400.8 3.200.7.500-.1 1.500-.6 1.700-1.200.2-.6.2-1.100.2-1.200-.1-.1-.3-.2-.5-.3z"/></svg></a>',
		esc_url( $biz['whatsapp_url'] ),
		esc_attr__( 'Chat with us on WhatsApp', 'qr-minimal-store' )
	);
}

/* ---------- Emails ---------- */

// Sent-to-courier (WooCommerce "completed") email: say it is on its way, not "finished processing".
add_filter( 'gettext_woocommerce', 'qr_minimal_store_courier_email_text', 10, 2 );
function qr_minimal_store_courier_email_text( $translation, $text ) {
	if ( 'We have finished processing your order.' === $text ) {
		return __( 'Good news: your order is on its way. It has been sent to the courier and should reach you in 2–3 working days.', 'qr-minimal-store' );
	}
	return $translation;
}

add_filter( 'woocommerce_email_subject_customer_completed_order', 'qr_minimal_store_courier_email_subject', 20, 2 );
function qr_minimal_store_courier_email_subject( $subject, $order ) {
	if ( $order instanceof WC_Order ) {
		/* translators: %s: order number */
		return sprintf( __( 'Your Y-Store order #%s is on its way', 'qr-minimal-store' ), $order->get_order_number() );
	}
	return $subject;
}

add_filter( 'woocommerce_email_heading_customer_completed_order', 'qr_minimal_store_courier_email_heading', 20 );
function qr_minimal_store_courier_email_heading() {
	return __( 'Your order is on its way', 'qr-minimal-store' );
}

// Email footer: correct the street number saved in WooCommerce settings (2010 -> 22 Etienne Street).
add_filter( 'woocommerce_email_footer_text', 'qr_minimal_store_email_footer_address', 20 );
function qr_minimal_store_email_footer_address( $text ) {
	return str_replace( '2010 Etienne Street', '22 Etienne Street', (string) $text );
}
