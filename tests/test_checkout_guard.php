<?php
// Run: php tests/test_checkout_guard.php
define( 'QR_CG_TESTING', true );
if ( ! function_exists( 'is_email' ) ) {
	function is_email( $e ) { // Close enough to WP's: needs a dotted domain.
		return (bool) preg_match( '/^[^@\s]+@[^@\s]+\.[^@\s.]+$/', $e );
	}
}
require __DIR__ . '/../wp-content/plugins/qr-checkout-guard/includes/class-qr-cg-validator.php';

$fail = 0;
function check( $label, $got, $expect_ok ) {
	global $fail;
	$ok = ( '' === $got ) === $expect_ok;
	if ( ! $ok ) {
		$fail++;
	}
	printf( "%s %s\n", $ok ? 'PASS' : 'FAIL', $label );
}

foreach ( array( '1', 'aaa', '111', 'A', 'Thabo123', 'x@y' ) as $v ) {
	check( "name reject '$v'", QR_CG_Validator::name( $v ), false );
}
foreach ( array( 'Thabo Mokoena', "Zoë O'Brien", 'Jean-Pierre', 'Mokoena', "D’Souza", 'St. John', 'Li', "'t Hooft", "N\u{02BC}Dour" ) as $v ) {
	check( "name accept '$v'", QR_CG_Validator::name( $v ), true );
}
foreach ( array( '1@example.com', 'x@example.org', 'x@foo.test', '1', 'a@b', '@x.com', 'bob@mailinator.com', 'bob@nodot', str_repeat( 'a', 95 ) . '@x.com' ) as $v ) {
	check( "email reject '" . substr( $v, 0, 20 ) . "'", QR_CG_Validator::email( $v ), false );
}
foreach ( array( 'thabo@gmail.com', 'a.b+c@store.co.za' ) as $v ) {
	check( "email accept '$v'", QR_CG_Validator::email( $v ), true );
}
foreach ( array( '1', '0000000000', '1111111111', 'abc123456789', '12345' ) as $v ) {
	check( "phone reject '$v'", QR_CG_Validator::phone( $v ), false );
}
foreach ( array( '082 123 4567', '+27 82 123 4567', '0821234567', '(011) 555-1234', "082\u{00A0}123\u{00A0}4567", "\u{202A}+27 82 123 4567\u{202C}", '+27 (0) 82 123 45 67' ) as $v ) {
	check( "phone accept '$v'", QR_CG_Validator::phone( $v ), true );
}
check( 'address reject 1', QR_CG_Validator::address( '1' ), false );
check( 'address reject 12345', QR_CG_Validator::address( '12345' ), false );
check( 'address reject aaa', QR_CG_Validator::address( 'aaaa' ), false );
check( 'address accept', QR_CG_Validator::address( '12 Main Road' ), true );
check( 'address2 accept Unit 4', QR_CG_Validator::address( 'Unit 4', false ), true );
check( 'address2 accept 44', QR_CG_Validator::address( '44', false ), true );
check( 'address2 accept 11', QR_CG_Validator::address( '11', false ), true );
check( 'city reject 1', QR_CG_Validator::city( '1' ), false );
check( 'city accept', QR_CG_Validator::city( 'Johannesburg' ), true );
check( 'postcode ZA reject 12', QR_CG_Validator::postcode( '12', 'ZA' ), false );
check( 'postcode ZA reject 1111x', QR_CG_Validator::postcode( '1111x', 'ZA' ), false );
check( 'postcode ZA reject 0000', QR_CG_Validator::postcode( '0000', 'ZA' ), false );
check( 'postcode ZA accept 2196', QR_CG_Validator::postcode( '2196', 'ZA' ), true );
check( 'postcode other accept', QR_CG_Validator::postcode( 'SW1A 1AA', 'GB' ), true );
check( 'notes reject 600', QR_CG_Validator::notes( str_repeat( 'a', 600 ) ), false );
check( 'notes accept', QR_CG_Validator::notes( 'Please leave at gate' ), true );

echo $fail ? "\n$fail FAILED\n" : "\nAll passed\n";
exit( $fail ? 1 : 0 );
