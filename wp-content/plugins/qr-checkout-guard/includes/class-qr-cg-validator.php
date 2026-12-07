<?php
/**
 * Pure field validators (no WordPress calls except is_email in email()).
 * Each returns '' when OK, otherwise a short code ('invalid', 'disposable', 'toolong').
 */
if ( ! defined( 'ABSPATH' ) && ! defined( 'QR_CG_TESTING' ) ) {
	exit;
}

class QR_CG_Validator {

	/** Short starter list; extend in WooCommerce > Checkout Guard or via the qr_cg_disposable_domains filter. */
	public const DEFAULT_DISPOSABLE = array(
		'mailinator.com', 'guerrillamail.com', '10minutemail.com', 'tempmail.com', 'temp-mail.org',
		'trashmail.com', 'yopmail.com', 'sharklasers.com', 'getnada.com', 'throwawaymail.com',
		'maildrop.cc', 'dispostable.com', 'fakeinbox.com', 'test.com', 'example.com', 'example.net', 'example.org',
	);

	public static function len( $v ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( (string) $v, 'UTF-8' ) : strlen( (string) $v );
	}

	/** True for strings made of one repeated character, ignoring spaces ("aaa", "111"). */
	public static function is_repeated( $v ) {
		$flat = preg_replace( '/\s+/u', '', mb_strtolower( (string) $v, 'UTF-8' ) );
		if ( self::len( $flat ) < 2 ) {
			return false;
		}
		return 1 === count( array_unique( preg_split( '//u', $flat, -1, PREG_SPLIT_NO_EMPTY ) ) );
	}

	public static function has_letter( $v ) {
		return (bool) preg_match( '/\p{L}/u', (string) $v );
	}

	public static function name( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		$n = self::len( $v );
		if ( $n < 2 || $n > 60 || ! self::has_letter( $v ) || self::is_repeated( $v ) ) {
			return 'invalid';
		}
		if ( ! preg_match( "/^['\u{2018}\u{2019}\u{02BC}]?[\\p{L}\\p{M}][\\p{L}\\p{M}\\s'\u{2018}\u{2019}\u{02BC}.\\-]*$/u", $v ) ) {
			return 'invalid';
		}
		return '';
	}

	public static function email( $v, array $extra_disposable = array() ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		if ( strlen( $v ) > 100 || ! is_email( $v ) ) {
			return 'invalid';
		}
		$domain = strtolower( substr( strrchr( $v, '@' ), 1 ) );
		if ( false === strpos( $domain, '.' ) || ! preg_match( '/\.[a-z]{2,}$/', $domain ) ) {
			return 'invalid';
		}
		if ( preg_match( '/\.(test|invalid|localhost|example)$/', $domain ) ) {
			return 'disposable';
		}
		$blocked = array_map( 'strtolower', array_merge( self::DEFAULT_DISPOSABLE, $extra_disposable ) );
		if ( in_array( $domain, $blocked, true ) ) {
			return 'disposable';
		}
		return '';
	}

	public static function phone( $v ) {
		$v = trim( preg_replace( '/[\p{Cf}\p{Z}]+/u', ' ', (string) $v ) );
		if ( '' === $v ) {
			return '';
		}
		if ( strlen( $v ) > 30 || ! preg_match( '/^\+?[0-9\s\-().]+$/', $v ) ) {
			return 'invalid';
		}
		$digits = preg_replace( '/\D/', '', $v );
		$n      = strlen( $digits );
		if ( $n < 9 || $n > 15 || self::is_repeated( $digits ) ) {
			return 'invalid';
		}
		return '';
	}

	/** Street / address line. $required_letter: address line 1 must contain a letter. */
	public static function address( $v, $required_letter = true ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		$n = self::len( $v );
		if ( $n > 100 ) {
			return 'invalid';
		}
		if ( $required_letter && ( $n < 3 || ! self::has_letter( $v ) || self::is_repeated( $v ) || ctype_digit( str_replace( ' ', '', $v ) ) ) ) {
			return 'invalid';
		}
		return '';
	}

	public static function city( $v ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		if ( self::len( $v ) < 2 || self::len( $v ) > 60 || ! self::has_letter( $v ) || self::is_repeated( $v ) ) {
			return 'invalid';
		}
		return '';
	}

	public static function postcode( $v, $country ) {
		$v = trim( (string) $v );
		if ( '' === $v ) {
			return '';
		}
		if ( 'ZA' === $country ) {
			return ( preg_match( '/^\d{4}$/', $v ) && '0000' !== $v ) ? '' : 'invalid';
		}
		return ( strlen( $v ) > 12 || self::is_repeated( $v ) ) ? 'invalid' : '';
	}

	public static function notes( $v ) {
		return self::len( (string) $v ) > 500 ? 'toolong' : '';
	}
}
