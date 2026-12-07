<?php
/**
 * Plugin Name: QR Store — Checkout Guard
 * Description: Server-side checkout validation for the Blocks and classic checkout (names, email, phone, address, notes), honeypot, minimum-time check and per-IP rate limiting to block junk orders. Rejections are logged without personal data.
 * Version: 1.1.1
 * Author: Yehuda Solutions
 * Requires at least: 6.6
 * Requires Plugins: woocommerce
 * Requires PHP: 8.0
 * WC requires at least: 9.0
 * WC tested up to: 11.1
 * Text Domain: qr-checkout-guard
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'QR_CG_VERSION', '1.1.1' );
require_once __DIR__ . '/includes/class-qr-cg-validator.php';

add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

final class QR_Checkout_Guard {

	public const MIN_SECONDS = 4;
	public const WINDOW      = 10 * MINUTE_IN_SECONDS;
	public const MAX_TOTAL   = 20;
	public const MAX_FAILED  = 8;
	public const LOG_OPTION  = 'qr_cg_log';
	public const DOMAINS_OPT = 'qr_cg_extra_domains';
	public const LOG_MAX     = 200;

	public static function init() {
		add_filter( 'woocommerce_checkout_fields', array( __CLASS__, 'field_attributes' ), 50 );
		add_action( 'woocommerce_checkout_after_customer_details', array( __CLASS__, 'render_bot_fields' ) );
		add_filter( 'woocommerce_checkout_posted_data', array( __CLASS__, 'clean_posted_data' ) );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate' ), 10, 2 );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( __CLASS__, 'validate_store_api' ), 5, 2 );
		add_action( 'admin_menu', array( __CLASS__, 'admin_menu' ) );
	}

	/* ---------- UX attributes ---------- */

	public static function field_attributes( $fields ) {
		$map = array(
			'first_name' => array( 'minlength' => 2, 'maxlength' => 40 ),
			'last_name'  => array( 'minlength' => 2, 'maxlength' => 40 ),
			'company'    => array( 'maxlength' => 100 ),
			'address_1'  => array( 'minlength' => 3, 'maxlength' => 100 ),
			'address_2'  => array( 'maxlength' => 100 ),
			'city'       => array( 'minlength' => 2, 'maxlength' => 60 ),
			'postcode'   => array( 'maxlength' => 12 ),
			'phone'      => array( 'minlength' => 9, 'maxlength' => 20, 'inputmode' => 'tel' ),
			'email'      => array( 'maxlength' => 100, 'inputmode' => 'email' ),
		);
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			foreach ( $map as $key => $attrs ) {
				$id = $group . '_' . $key;
				if ( isset( $fields[ $group ][ $id ] ) ) {
					$fields[ $group ][ $id ]['custom_attributes'] = array_merge(
						isset( $fields[ $group ][ $id ]['custom_attributes'] ) ? (array) $fields[ $group ][ $id ]['custom_attributes'] : array(),
						$attrs
					);
				}
			}
		}
		if ( isset( $fields['order']['order_comments'] ) ) {
			$fields['order']['order_comments']['custom_attributes'] = array_merge(
				(array) ( $fields['order']['order_comments']['custom_attributes'] ?? array() ),
				array( 'maxlength' => 500 )
			);
		}
		return $fields;
	}

	public static function render_bot_fields() {
		?>
		<div class="qr-cg-hp" aria-hidden="true" style="position:absolute;left:-9999px;height:0;overflow:hidden;">
			<label for="qr_cg_website"><?php esc_html_e( 'Website', 'qr-checkout-guard' ); ?></label>
			<input type="text" name="qr_cg_website" id="qr_cg_website" value="" tabindex="-1" autocomplete="off">
		</div>
		<input type="hidden" name="qr_cg_ts" value="<?php echo esc_attr( (string) time() ); ?>">
		<?php
	}

	/* ---------- Sanitising ---------- */

	public static function clean_posted_data( $data ) {
		if ( isset( $data['order_comments'] ) ) {
			$data['order_comments'] = trim( wp_strip_all_tags( (string) $data['order_comments'] ) );
		}
		return $data;
	}

	/* ---------- Rate limiting ---------- */

	/** Client IP. Behind a proxy/CDN, return the real IP via the qr_cg_client_ip filter. */
	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return (string) apply_filters( 'qr_cg_client_ip', $ip );
	}

	private static function ip_hash() {
		return hash_hmac( 'sha256', self::client_ip(), wp_salt( 'auth' ) );
	}

	private static function key( $kind ) {
		return 'qr_cg_' . $kind . '_' . substr( self::ip_hash(), 0, 32 );
	}

	/** Fixed window: the window starts at the first hit and is NOT extended by later hits. */
	private static function count( $kind ) {
		$row = get_transient( self::key( $kind ) );
		return ( is_array( $row ) && $row['start'] + self::WINDOW > time() ) ? (int) $row['n'] : 0;
	}

	private static function bump( $kind ) {
		$row = get_transient( self::key( $kind ) );
		if ( ! is_array( $row ) || $row['start'] + self::WINDOW <= time() ) {
			$row = array( 'n' => 0, 'start' => time() );
		}
		++$row['n'];
		set_transient( self::key( $kind ), $row, max( 1, $row['start'] + self::WINDOW - time() ) );
	}

	public static function extra_domains() {
		$raw  = (string) get_option( self::DOMAINS_OPT, '' );
		$list = array_filter( array_map( 'trim', preg_split( '/[\s,]+/', strtolower( $raw ) ) ) );
		return (array) apply_filters( 'qr_cg_disposable_domains', array_values( $list ) );
	}

	/** Friendly messages by field type and code. */
	private static function message( $label, $type, $code ) {
		if ( 'rate' === $code ) {
			return __( 'Too many attempts. Please wait a few minutes and try again, or contact us on WhatsApp.', 'qr-checkout-guard' );
		}
		if ( 'bot' === $code ) {
			return __( 'We could not process your order. Please refresh the page and try again.', 'qr-checkout-guard' );
		}
		if ( 'disposable' === $code ) {
			return __( 'Please use a permanent email address (temporary email services are not accepted).', 'qr-checkout-guard' );
		}
		if ( 'toolong' === $code ) {
			/* translators: %s: field label */
			return sprintf( __( '%s is too long (maximum 500 characters).', 'qr-checkout-guard' ), $label );
		}
		$msgs = array(
			/* translators: %s: field label */
			'name'     => __( 'Please enter your full %s (letters only, at least 2 characters).', 'qr-checkout-guard' ),
			'email'    => __( 'Please enter a valid email address, for example name@example.com.', 'qr-checkout-guard' ),
			'phone'    => __( 'Please enter a valid phone number, for example 082 123 4567 or +27 82 123 4567.', 'qr-checkout-guard' ),
			'address'  => __( 'Please enter a valid %s.', 'qr-checkout-guard' ),
			'city'     => __( 'Please enter a valid %s.', 'qr-checkout-guard' ),
			'postcode' => __( 'Please enter a valid %s (South African postcodes are 4 digits).', 'qr-checkout-guard' ),
			'length'   => __( '%s is too long.', 'qr-checkout-guard' ),
		);
		return sprintf( $msgs[ $type ] ?? $msgs['address'], strtolower( $label ) );
	}

	/* ---------- Validation ---------- */

	/**
	 * Run every field rule over a flat array keyed like classic checkout data
	 * (billing_first_name, shipping_city, order_comments ...).
	 *
	 * @return array<string,array> field id => array( message, code )
	 */
	private static function collect( array $data, $include_shipping ) {
		$found  = array();
		$groups = $include_shipping ? array( 'billing', 'shipping' ) : array( 'billing' );
		$extra  = self::extra_domains();
		foreach ( $groups as $g ) {
			$country = isset( $data[ $g . '_country' ] ) ? (string) $data[ $g . '_country' ] : '';
			$checks  = array(
				'first_name' => array( 'name', QR_CG_Validator::name( $data[ $g . '_first_name' ] ?? '' ) ),
				'last_name'  => array( 'name', QR_CG_Validator::name( $data[ $g . '_last_name' ] ?? '' ) ),
				'address_1'  => array( 'address', QR_CG_Validator::address( $data[ $g . '_address_1' ] ?? '', true ) ),
				'address_2'  => array( 'address', QR_CG_Validator::address( $data[ $g . '_address_2' ] ?? '', false ) ),
				'city'       => array( 'city', QR_CG_Validator::city( $data[ $g . '_city' ] ?? '' ) ),
				'postcode'   => array( 'postcode', QR_CG_Validator::postcode( $data[ $g . '_postcode' ] ?? '', $country ) ),
			);
			if ( 'billing' === $g ) {
				$checks['email'] = array( 'email', QR_CG_Validator::email( $data['billing_email'] ?? '', $extra ) );
				$checks['phone'] = array( 'phone', QR_CG_Validator::phone( $data['billing_phone'] ?? '' ) );
			}
			foreach ( $checks as $key => $res ) {
				if ( '' === $res[1] ) {
					continue;
				}
				$id           = $g . '_' . $key;
				$label        = ucfirst( $g ) . ' ' . str_replace( array( 'address_1', 'address_2', '_' ), array( 'street address', 'address line 2', ' ' ), $key );
				$found[ $id ] = array( self::message( $label, $res[0], $res[1] ), $res[1] );
			}
			foreach ( $data as $k => $v ) {
				if ( 0 === strpos( $k, $g . '_' ) && is_string( $v ) && QR_CG_Validator::len( $v ) > 200 && ! isset( $found[ $k ] ) ) {
					$found[ $k ] = array( self::message( ucfirst( str_replace( '_', ' ', $k ) ), 'length', '' ), 'length' );
				}
			}
		}
		if ( '' !== QR_CG_Validator::notes( $data['order_comments'] ?? '' ) ) {
			$found['order_comments'] = array( self::message( 'Order notes', 'length', 'toolong' ), 'toolong' );
		}
		return $found;
	}

	/** True if this visitor is over the limit. Limited attempts are not counted, so the lock always expires. */
	private static function rate_limited() {
		$max_total  = (int) apply_filters( 'qr_cg_max_total', self::MAX_TOTAL );
		$max_failed = (int) apply_filters( 'qr_cg_max_failed', self::MAX_FAILED );
		if ( self::count( 'total' ) >= $max_total || self::count( 'failed' ) >= $max_failed ) {
			return true;
		}
		self::bump( 'total' );
		return false;
	}

	/** Classic shortcode checkout. */
	public static function validate( $data, $errors ) {
		$hp     = isset( $_POST['qr_cg_website'] ) ? trim( (string) wp_unslash( $_POST['qr_cg_website'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ts     = isset( $_POST['qr_cg_ts'] ) ? absint( wp_unslash( $_POST['qr_cg_ts'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$reject = array();
		if ( '' !== $hp ) {
			$reject['honeypot'] = 'bot';
		} elseif ( $ts < 1 || $ts > time() + 30 || ( time() - $ts ) < self::MIN_SECONDS ) {
			$reject['timing'] = 'bot';
		}
		if ( self::rate_limited() ) {
			$reject['rate'] = 'rate';
		}
		foreach ( self::collect( $data, ! empty( $data['ship_to_different_address'] ) ) as $id => $res ) {
			$errors->add( 'qr_cg_' . $id, $res[0], array( 'id' => $id ) );
			$reject[ $id ] = $res[1];
		}
		if ( isset( $reject['honeypot'] ) || isset( $reject['timing'] ) ) {
			$errors->add( 'qr_cg_bot', self::message( '', '', 'bot' ) );
		}
		if ( isset( $reject['rate'] ) ) {
			$errors->add( 'qr_cg_rate', self::message( '', '', 'rate' ) );
		}
		if ( $reject ) {
			if ( ! isset( $reject['rate'] ) && array_diff_key( $reject, array( 'honeypot' => 1, 'timing' => 1 ) ) ) {
				self::bump( 'failed' );
			}
			self::log( $reject );
		}
	}

	/** Blocks checkout (Store API). Throwing here stops the order before payment. */
	public static function validate_store_api( $order, $request = null ) {
		// The same hook also fires on background PATCH updates; only guard the real place-order POST.
		if ( $request instanceof \WP_REST_Request && 'POST' !== $request->get_method() ) {
			return;
		}
		$data = array(
			'billing_first_name' => $order->get_billing_first_name(),
			'billing_last_name'  => $order->get_billing_last_name(),
			'billing_address_1'  => $order->get_billing_address_1(),
			'billing_address_2'  => $order->get_billing_address_2(),
			'billing_city'       => $order->get_billing_city(),
			'billing_postcode'   => $order->get_billing_postcode(),
			'billing_country'    => $order->get_billing_country(),
			'billing_email'      => $order->get_billing_email(),
			'billing_phone'      => $order->get_billing_phone() ? $order->get_billing_phone() : $order->get_shipping_phone(),
			'order_comments'     => (string) $order->get_customer_note(),
		);
		$ship = $order->has_shipping_address();
		foreach ( $order->get_shipping_methods() as $method ) {
			if ( 0 === strpos( (string) $method->get_method_id(), 'pickup' ) ) {
				$ship = false; // Pickup: the shipping address is the store's own.
			}
		}
		if ( $ship ) {
			foreach ( array( 'first_name', 'last_name', 'address_1', 'address_2', 'city', 'postcode', 'country' ) as $f ) {
				$data[ 'shipping_' . $f ] = (string) $order->{ 'get_shipping_' . $f }();
			}
			// Same as billing ("use same address"): don't report every problem twice.
			$same = true;
			foreach ( array( 'first_name', 'last_name', 'address_1', 'address_2', 'city', 'postcode', 'country' ) as $f ) {
				if ( $data[ 'shipping_' . $f ] !== (string) $data[ 'billing_' . $f ] ) {
					$same = false;
				}
			}
			if ( $same ) {
				$ship = false;
			}
		}
		$reject = array();
		if ( self::rate_limited() ) {
			$reject['rate'] = 'rate';
		}
		$messages = array();
		foreach ( self::collect( $data, $ship ) as $id => $res ) {
			$messages[]    = $res[0];
			$reject[ $id ] = $res[1];
		}
		if ( ! $reject ) {
			return;
		}
		if ( ! isset( $reject['rate'] ) ) {
			self::bump( 'failed' );
		}
		self::log( $reject );
		if ( isset( $reject['rate'] ) ) {
			array_unshift( $messages, self::message( '', '', 'rate' ) );
		}
		throw new \Automattic\WooCommerce\StoreApi\Exceptions\RouteException(
			'qr_cg_invalid',
			implode( ' ', array_unique( $messages ) ),
			400
		);
	}

	/** Log field names and codes only: no names, emails or phone numbers. */
	private static function log( array $reject ) {
		$log   = (array) get_option( self::LOG_OPTION, array() );
		$log[] = array(
			't'  => time(),
			'ip' => substr( self::ip_hash(), 0, 10 ),
			'r'  => $reject,
		);
		update_option( self::LOG_OPTION, array_slice( $log, -self::LOG_MAX ), false );
	}

	/* ---------- Admin ---------- */

	public static function admin_menu() {
		add_submenu_page( 'woocommerce', 'Checkout Guard', 'Checkout Guard', 'manage_woocommerce', 'qr-checkout-guard', array( __CLASS__, 'admin_page' ) );
	}

	public static function admin_page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( isset( $_POST['qr_cg_save'] ) && check_admin_referer( 'qr_cg_save' ) ) {
			update_option( self::DOMAINS_OPT, sanitize_textarea_field( wp_unslash( $_POST['qr_cg_domains'] ?? '' ) ), false );
			echo '<div class="notice notice-success"><p>Saved.</p></div>';
		}
		if ( isset( $_POST['qr_cg_clear'] ) && check_admin_referer( 'qr_cg_save' ) ) {
			delete_option( self::LOG_OPTION );
		}
		$log = array_reverse( (array) get_option( self::LOG_OPTION, array() ) );
		echo '<div class="wrap"><h1>Checkout Guard</h1><form method="post">';
		wp_nonce_field( 'qr_cg_save' );
		echo '<h2>Extra blocked email domains</h2><p>One per line, in addition to the built-in list.</p>';
		echo '<textarea name="qr_cg_domains" rows="5" cols="50">' . esc_textarea( (string) get_option( self::DOMAINS_OPT, '' ) ) . '</textarea>';
		echo '<p><button class="button button-primary" name="qr_cg_save" value="1">Save</button></p>';
		echo '<h2>Recent rejections (no personal data stored)</h2>';
		echo '<p>If many legitimate customers show up here for the same field, the rule for that field is too strict.</p>';
		echo '<table class="widefat striped"><thead><tr><th>When</th><th>Visitor (hash)</th><th>Rejected fields</th></tr></thead><tbody>';
		foreach ( $log as $row ) {
			$parts = array();
			foreach ( (array) $row['r'] as $f => $c ) {
				$parts[] = $f . ' (' . $c . ')';
			}
			echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $row['t'] ) ) . '</td><td>' . esc_html( $row['ip'] ) . '</td><td>' . esc_html( implode( ', ', $parts ) ) . '</td></tr>';
		}
		if ( ! $log ) {
			echo '<tr><td colspan="3">None yet.</td></tr>';
		}
		echo '</tbody></table><p><button class="button" name="qr_cg_clear" value="1">Clear log</button></p></form></div>';
	}
}

add_action( 'plugins_loaded', array( 'QR_Checkout_Guard', 'init' ) );
