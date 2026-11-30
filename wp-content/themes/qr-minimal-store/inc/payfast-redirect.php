<?php
/**
 * Payfast redirect page (order-pay after "Continue to Payfast").
 *
 * The Payfast plugin still builds, signs and auto-submits its own form. This replaces the
 * text around it: no grey overlay, order summary, buttons or cookie banner (consent stays
 * unanswered, so nothing extra is tracked), and a "Continue to Payfast" link after a few
 * seconds in case the redirect does not happen. The emailed "pay for
 * order" page (?pay_for_order=true) is not changed.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const QR_MINIMAL_STORE_PAYFAST_FALLBACK_SECONDS = 8;

add_action( 'before_woocommerce_pay', 'qr_minimal_store_payfast_receipt_hooks' );
function qr_minimal_store_payfast_receipt_hooks() {
	if ( ! function_exists( 'WC' ) || ! WC()->payment_gateways() ) {
		return;
	}
	$gateways = WC()->payment_gateways()->payment_gateways();
	if ( empty( $gateways['payfast'] ) || ! method_exists( $gateways['payfast'], 'generate_payfast_form' ) ) {
		return;
	}
	// Only replace when the plugin's own output was removed, so there is never a second form.
	if ( remove_action( 'woocommerce_receipt_payfast', array( $gateways['payfast'], 'receipt_page' ) ) ) {
		add_action( 'woocommerce_receipt_payfast', 'qr_minimal_store_payfast_receipt' );
	}
}

/**
 * Page and browser tab title on the redirect page, instead of "Pay for order".
 */
add_filter( 'woocommerce_endpoint_order-pay_title', 'qr_minimal_store_payfast_receipt_title' );
function qr_minimal_store_payfast_receipt_title( $title ) {
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, picks the title.
	if ( isset( $_GET['pay_for_order'] ) ) {
		return $title;
	}
	$order = wc_get_order( absint( get_query_var( 'order-pay' ) ) );
	if ( ! $order || 'payfast' !== $order->get_payment_method() ) {
		return $title;
	}
	return __( 'Payfast payment', 'qr-minimal-store' );
}

function qr_minimal_store_payfast_receipt( $order_id ) {
	$gateways = WC()->payment_gateways()->payment_gateways();

	ob_start();
	$gateways['payfast']->generate_payfast_form( $order_id );
	$form = ob_get_clean();

	// No form means Payfast refused the order: show only its message.
	if ( false === strpos( $form, 'id="payfast_payment_form"' ) ) {
		echo $form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the Payfast plugin.
		return;
	}
	?>
	<style>
		.page-wrap .content-card > h1,
		.woocommerce ul.order_details,
		#payfast_payment_form,
		.blockUI,
		#qr-consent-banner { display: none !important; }
		.qr-pf-redirect { max-width: 30rem; margin: 2rem auto 3rem; text-align: center; }
		.qr-pf-redirect h2 { margin: 1.25rem 0 0.5rem; font-size: 1.5rem; }
		.qr-pf-redirect p { margin: 0; }
		.qr-pf-redirect__spinner {
			display: inline-block; width: 48px; height: 48px;
			border: 4px solid #d6e6fb; border-top-color: #0071e3; border-radius: 50%;
			animation: qr-pf-spin 0.8s linear infinite;
		}
		.qr-pf-redirect .qr-pf-redirect__fallback {
			visibility: hidden; margin-top: 1.5rem; padding: 0.75rem; border: 0; background: none;
			color: #0066cc; font: inherit; text-decoration: underline; cursor: pointer;
			text-transform: none; letter-spacing: normal; box-shadow: none;
			animation: qr-pf-show 0s linear <?php echo (int) QR_MINIMAL_STORE_PAYFAST_FALLBACK_SECONDS; ?>s forwards;
		}
		.qr-pf-redirect.is-returned .qr-pf-redirect__spinner,
		.qr-pf-redirect.is-returned .qr-pf-redirect__wait { display: none; }
		.qr-pf-redirect.is-returned .qr-pf-redirect__fallback { visibility: visible; animation: none; }
		@keyframes qr-pf-spin { to { transform: rotate(360deg); } }
		@keyframes qr-pf-show { to { visibility: visible; } }
	</style>
	<div class="qr-pf-redirect" id="qr-pf-redirect">
		<span class="qr-pf-redirect__spinner" aria-hidden="true"></span>
		<h2><?php esc_html_e( 'Taking you to Payfast', 'qr-minimal-store' ); ?></h2>
		<p class="qr-pf-redirect__wait" role="status"><?php esc_html_e( 'We’re taking you to Payfast to complete your order. Please wait a few seconds to be redirected.', 'qr-minimal-store' ); ?></p>
		<button type="submit" form="payfast_payment_form" class="qr-pf-redirect__fallback"><?php esc_html_e( 'Continue to Payfast', 'qr-minimal-store' ); ?></button>
	</div>
	<?php echo $form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by the Payfast plugin. ?>
	<script>
		(function () {
			var box = document.getElementById('qr-pf-redirect');
			function returned() { box.classList.add('is-returned'); }
			// Back from Payfast: the plugin does not submit again, so show the link at once.
			var nav = window.performance ? performance.getEntriesByType('navigation')[0] : null;
			if (nav) {
				if (nav.type === 'back_forward') { returned(); }
			}
			window.addEventListener('pageshow', function (event) {
				if (event.persisted) { returned(); }
			});
		}());
	</script>
	<?php
}
