<?php
/**
 * Plugin Name: QR Store — Stitch Order Tracking
 * Description: Records Stitch Express / Stitch Pay Later events on the WooCommerce order (private notes + order meta), without editing the Stitch plugin.
 * Version: 1.0.0
 * Author: Yehuda Solutions
 * Requires at least: 6.6
 * Requires Plugins: woocommerce
 * Requires PHP: 8.0
 * WC requires at least: 9.0
 * WC tested up to: 11.1
 * Text Domain: qr-stitch-tracking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'QR_STITCH_TRACKING_VERSION', '1.0.0' );

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/**
 * The Stitch plugin has no action hooks, so this observes it from outside:
 *  - payment step result (Blocks and classic) = payment link created / failed
 *  - woocommerce_payment_complete        = paid (return page, webhook or background reconcile)
 *  - Stitch's own "Unpaid status" log line = customer came back without paying (status + payment ID)
 *  - webhook responses that carry an order id (only sent after the HMAC signature check passed)
 *
 * Meta: _stitch_payment_id, _stitch_status. Nothing here changes payment behaviour.
 */
final class QR_Stitch_Tracking {

	private const GATEWAYS = array( 'stitch-express', 'stitch-express-pay-later' );

	/** Reference and route of the Stitch REST request being handled (untrusted until Stitch's log confirms it). */
	private static $pending = null;

	/** Order whose payment is being created in this request (set just before the gateway runs). */
	private static $paying_order_id = 0;

	public static function init() {
		// Remember which order is being paid, before the gateway runs (Blocks 1, classic via order_processed).
		add_action( 'woocommerce_rest_checkout_process_payment_with_context', array( __CLASS__, 'remember_paying_order' ), 1, 2 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'remember_paying_order_id' ), 1, 1 );
		// Blocks checkout: runs after WooCommerce's legacy handler (999) has called the gateway.
		add_action( 'woocommerce_rest_checkout_process_payment_with_context', array( __CLASS__, 'on_blocks_payment_result' ), 1000, 2 );
		// Classic checkout and the order-pay page.
		add_filter( 'woocommerce_payment_successful_result', array( __CLASS__, 'on_classic_payment_result' ), 99, 2 );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'on_payment_complete' ), 10, 1 );
		add_filter( 'rest_pre_dispatch', array( __CLASS__, 'stash_request' ), 5, 3 );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'on_webhook_response' ), 20, 3 );
		add_filter( 'woocommerce_logger_log_message', array( __CLASS__, 'on_stitch_log' ), 10, 3 );
	}

	private static function is_stitch_order( $order ) {
		return $order instanceof WC_Order && in_array( $order->get_payment_method(), self::GATEWAYS, true );
	}

	/** Adds a note and updates meta, once per distinct event. */
	private static function record( WC_Order $order, $event_key, $note, $status = '', $payment_id = '' ) {
		try {
			if ( $order->get_meta( '_qr_stitch_last_event' ) === $event_key ) {
				return;
			}
			$order->update_meta_data( '_qr_stitch_last_event', $event_key );
			if ( '' !== $status ) {
				$order->update_meta_data( '_stitch_status', $status );
			}
			if ( '' !== $payment_id ) {
				$order->update_meta_data( '_stitch_payment_id', $payment_id );
			}
			$order->add_order_note( $note ); // Private note.
			$order->save();
		} catch ( \Throwable $e ) {
			unset( $e ); // Tracking must never break checkout.
		}
	}

	/** Records whether the gateway produced a payment link. Order status stays Pending (Stitch's own 'awaiting-payment' is not a registered status). */
	private static function record_attempt( $order, $success ) {
		if ( ! self::is_stitch_order( $order ) ) {
			return;
		}
		// Failures are recorded from Stitch's own error log (on_stitch_log), because WooCommerce aborts before this runs.
		if ( $success ) {
			self::record( $order, 'started_' . microtime( true ), 'Stitch: payment link created, customer sent to the Stitch payment page.', 'STARTED' );
		}
	}

	public static function remember_paying_order( $context ) {
		$order                 = is_object( $context ) ? $context->order : null;
		self::$paying_order_id = $order instanceof WC_Order ? (int) $order->get_id() : 0;
	}

	public static function remember_paying_order_id( $order_id ) {
		self::$paying_order_id = (int) $order_id;
	}

	public static function on_blocks_payment_result( $context, &$result ) {
		try {
			// Magic __get without __isset: read directly, do not use empty().
			$order = is_object( $context ) ? $context->order : null;
			if ( $order instanceof WC_Order && is_object( $result ) ) {
				self::record_attempt( $order, 'success' === $result->status );
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
	}

	public static function on_classic_payment_result( $result, $order_id ) {
		try {
			if ( is_array( $result ) ) {
				self::record_attempt( wc_get_order( $order_id ), 'success' === ( $result['result'] ?? '' ) );
			}
		} catch ( \Throwable $e ) {
			unset( $e );
		}
		return $result;
	}

	public static function on_payment_complete( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! self::is_stitch_order( $order ) ) {
			return;
		}
		$payment_id = (string) $order->get_transaction_id();
		$via        = self::$pending ? ( 'webhook' === self::$pending['kind'] ? 'webhook from Stitch' : 'the customer\'s return from Stitch' ) : 'Stitch\'s background check';
		self::record(
			$order,
			'paid_' . $payment_id,
			sprintf( 'Stitch: payment confirmed (ID %s) via %s.', $payment_id, $via ),
			'PAID',
			$payment_id
		);
	}

	public static function stash_request( $result, $server, $request ) {
		self::$pending = null;
		$route         = $request instanceof WP_REST_Request ? $request->get_route() : '';
		if ( '/stitch-express/v1/callback' === $route ) {
			self::$pending = array(
				'kind'       => 'return',
				'reference'  => (string) $request->get_param( 'reference' ),
				'payment_id' => (string) $request->get_param( 'payment_id' ),
			);
		} elseif ( '/stitch-express/v1/webhook' === $route ) {
			$body          = json_decode( (string) $request->get_body(), true );
			self::$pending = array(
				'kind'       => 'webhook',
				'reference'  => is_array( $body ) ? (string) ( $body['reference'] ?? '' ) : '',
				'payment_id' => is_array( $body ) ? (string) ( $body['payment_id'] ?? '' ) : '',
			);
		}
		return $result;
	}

	private static function order_from_reference( $reference ) {
		$parts = explode( '-', (string) $reference );
		if ( 2 > count( $parts ) || ! ctype_digit( $parts[1] ) ) {
			return null;
		}
		$order = wc_get_order( (int) $parts[1] );
		return self::is_stitch_order( $order ) ? $order : null;
	}

	/**
	 * Stitch logs "Unpaid status (PENDING) for payment <id>" only after Stitch's own API confirmed that
	 * payment exists for the reference, so the stashed reference can be trusted at that point.
	 */
	public static function on_stitch_log( $message, $level = '', $context = array() ) {
		if ( ! is_array( $context ) || 'stitch-express' !== ( $context['source'] ?? '' ) ) {
			return $message;
		}
		if ( 'error' === $level && self::$paying_order_id && ! self::$pending ) {
			$order = wc_get_order( self::$paying_order_id );
			if ( self::is_stitch_order( $order ) ) {
				$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( (string) $message ) ) );
				self::record(
					$order,
					'linkfail_' . md5( $text ),
					'Stitch: could not create the payment link, customer stayed on the store. Stitch error: ' . mb_substr( $text, 0, 200 ),
					'LINK_FAILED'
				);
			}
			return $message;
		}
		if ( ! self::$pending ) {
			return $message;
		}
		if ( ! preg_match( '/Unpaid status \(([A-Z_]+)\) for payment (\S+)/', (string) $message, $m ) ) {
			return $message;
		}
		if ( self::$pending['payment_id'] !== $m[2] ) {
			return $message;
		}
		$order = self::order_from_reference( self::$pending['reference'] );
		if ( $order && ! $order->is_paid() ) {
			$what = 'webhook' === self::$pending['kind'] ? 'webhook from Stitch says' : 'customer came back from Stitch without paying, Stitch says';
			self::record(
				$order,
				'unpaid_' . self::$pending['kind'] . '_' . $m[1] . '_' . $m[2],
				sprintf( 'Stitch: %s %s (payment ID %s).', $what, $m[1], $m[2] ),
				$m[1],
				$m[2]
			);
		}
		return $message;
	}

	/** Webhook replies that include an order id exist only after the HMAC signature was verified. */
	public static function on_webhook_response( $response, $server, $request ) {
		if ( ! $request instanceof WP_REST_Request || '/stitch-express/v1/webhook' !== $request->get_route() || ! $response instanceof WP_REST_Response ) {
			return $response;
		}
		$data   = $response->get_data();
		$status = (int) $response->get_status();
		if ( ! is_array( $data ) || empty( $data['order_id'] ) || 200 === $status ) {
			return $response; // 200 is recorded by on_payment_complete / already applied.
		}
		$error = (string) ( $data['error'] ?? '' );
		if ( 0 === strpos( $error, 'Payment not completed' ) ) {
			return $response; // Recorded from Stitch's log line with the status.
		}
		$order = self::self_order( (int) $data['order_id'] );
		if ( $order ) {
			self::record(
				$order,
				'webhook_' . $status . '_' . md5( $error ),
				sprintf( 'Stitch: webhook received but not applied (HTTP %d: %s).', $status, $error ),
				'',
				self::$pending ? self::$pending['payment_id'] : ''
			);
		}
		return $response;
	}

	private static function self_order( $order_id ) {
		$order = wc_get_order( $order_id );
		return self::is_stitch_order( $order ) ? $order : null;
	}
}

add_action( 'plugins_loaded', array( 'QR_Stitch_Tracking', 'init' ) );
