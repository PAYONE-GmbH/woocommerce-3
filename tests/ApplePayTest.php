<?php

use Payone\Gateway\ApplePay as ApplePayGateway;
use Payone\Transaction\ApplePay as ApplePayTransaction;
use PHPUnit\Framework\TestCase;

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	// Nur damit die statischen Helfer des Gateways ohne WooCommerce geladen werden können.
	class WC_Payment_Gateway {
	}
}

final class ApplePayTest extends TestCase {
	private function token( array $override = [] ) {
		$token = [
			'paymentData'   => [
				'version'   => 'EC_v1',
				'data'      => base64_encode( 'encrypted' ),
				'signature' => base64_encode( 'signature' ),
				'header'    => [
					'ephemeralPublicKey' => base64_encode( 'key' ),
					'publicKeyHash'      => base64_encode( 'hash' ),
					'transactionId'      => str_repeat( 'ab', 32 ),
				],
			],
			'paymentMethod' => [ 'network' => 'Visa' ],
		];

		return array_replace_recursive( $token, $override );
	}

	private function encode( array $token ) {
		return base64_encode( json_encode( $token ) );
	}

	public function testParseValidToken() {
		$token = $this->token();
		$this->assertSame( $token, ApplePayGateway::parse_token( $this->encode( $token ), [ 'visa', 'masterCard' ] ) );
	}

	public function testParseTokenWithMixedCaseNetwork() {
		$token = $this->token( [ 'paymentMethod' => [ 'network' => 'MasterCard' ] ] );
		$this->assertNotNull( ApplePayGateway::parse_token( $this->encode( $token ), [ 'visa', 'masterCard' ] ) );
	}

	/**
	 * @dataProvider provideInvalidTokens
	 */
	public function testParseInvalidToken( $base64 ) {
		$this->assertNull( ApplePayGateway::parse_token( $base64, [ 'visa', 'masterCard' ] ) );
	}

	public function provideInvalidTokens() {
		$encode = function ( array $override ) {
			return $this->encode( $this->token( $override ) );
		};

		return [
			'empty'                => [ '' ],
			'no base64'            => [ '%%%' ],
			'no json'              => [ base64_encode( 'no json' ) ],
			'wrong version'        => [ $encode( [ 'paymentData' => [ 'version' => 'RSA_v1' ] ] ) ],
			'data missing'         => [ $encode( [ 'paymentData' => [ 'data' => '' ] ] ) ],
			'signature no base64'  => [ $encode( [ 'paymentData' => [ 'signature' => '%%%' ] ] ) ],
			'short transaction id' => [ $encode( [ 'paymentData' => [ 'header' => [ 'transactionId' => 'abc' ] ] ] ) ],
			'network not enabled'  => [ $encode( [ 'paymentMethod' => [ 'network' => 'AmEx' ] ] ) ],
			'unknown network'      => [ $encode( [ 'paymentMethod' => [ 'network' => 'Discover' ] ] ) ],
			'too long'             => [ str_repeat( 'A', 100000 ) ],
		];
	}

	public function testTokenParameters() {
		$token = $this->token( [ 'paymentMethod' => [ 'network' => 'MasterCard' ] ] );

		$this->assertSame( [
			'cardtype'                                           => 'M',
			'add_paydata[paymentdata_token_version]'             => 'EC_v1',
			'add_paydata[paymentdata_token_data]'                => base64_encode( 'encrypted' ),
			'add_paydata[paymentdata_token_signature]'           => base64_encode( 'signature' ),
			'add_paydata[paymentdata_token_ephemeral_publickey]' => base64_encode( 'key' ),
			'add_paydata[paymentdata_token_publickey_hash]'      => base64_encode( 'hash' ),
			'add_paydata[paymentdata_token_transaction_id]'      => str_repeat( 'ab', 32 ),
		], ApplePayTransaction::token_parameters( $token ) );
	}

	/**
	 * @dataProvider provideNetworks
	 */
	public function testNetwork( $value, $expected ) {
		$this->assertSame( $expected, ApplePayGateway::network( $value ) );
	}

	public function provideNetworks() {
		return [
			[ 'Visa', 'visa' ],
			[ 'MasterCard', 'mastercard' ],
			[ 'AmEx', 'amex' ],
			[ 'girocard', 'girocard' ],
			[ 'Discover', null ],
			[ '', null ],
			[ null, null ],
		];
	}

	public function testDecodeSession() {
		$session = [ 'merchantSessionIdentifier' => 'abc', 'epochTimestamp' => 1 ];
		$this->assertSame( $session, ApplePayGateway::decode_session( base64_encode( json_encode( $session ) ) ) );
		$this->assertNull( ApplePayGateway::decode_session( '' ) );
		$this->assertNull( ApplePayGateway::decode_session( null ) );
		$this->assertNull( ApplePayGateway::decode_session( base64_encode( 'no json' ) ) );
	}

	public function testNormalizeDomainAssociation() {
		$this->assertSame( '7B227073704964223A22', ApplePayGateway::normalize_domain_association( " 7B227073704964223A22\n" ) );
		$this->assertNull( ApplePayGateway::normalize_domain_association( '' ) );
		$this->assertNull( ApplePayGateway::normalize_domain_association( null ) );
		$this->assertNull( ApplePayGateway::normalize_domain_association( "binary\x00file" ) );
	}
}
