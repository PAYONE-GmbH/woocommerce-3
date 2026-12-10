<?php

namespace Payone\Transaction;

use Payone\Gateway\ApplePay as ApplePayGateway;
use Payone\Plugin;

/**
 * Authorization of an Apple Pay payment (clearingtype wlt, wallettype APL) with the token from
 * the Apple Pay window, as in the PAYONE plugin for Shopware 6.
 */
class ApplePay extends Base {
	/**
	 * @var array Apple's payment token {paymentData, paymentMethod}
	 */
	private $token;

	/**
	 * @param \Payone\Gateway\ApplePay $gateway
	 */
	public function __construct( $gateway ) {
		parent::__construct( $gateway->get_authorization_method() );
		$this->set_data_from_gateway( $gateway );

		$this->token = (array) ApplePayGateway::parse_token( ApplePayGateway::get_posted_token(), $gateway->get_supported_networks() );

		$this->set( 'clearingtype', 'wlt' );
		$this->set( 'wallettype', 'APL' );
		foreach ( self::token_parameters( $this->token ) as $key => $value ) {
			$this->set( $key, $value );
		}
	}

	/**
	 * Request parameters from Apple's payment token (checked with ApplePay::parse_token()).
	 *
	 * @param array $token
	 *
	 * @return array
	 */
	public static function token_parameters( array $token ) {
		$data    = isset( $token['paymentData'] ) && is_array( $token['paymentData'] ) ? $token['paymentData'] : [];
		$header  = isset( $data['header'] ) && is_array( $data['header'] ) ? $data['header'] : [];
		$network = ApplePayGateway::network( isset( $token['paymentMethod']['network'] ) ? $token['paymentMethod']['network'] : '' );

		return [
			'cardtype'                                           => $network !== null ? ApplePayGateway::CARD_TYPES[ $network ] : '',
			'add_paydata[paymentdata_token_version]'             => isset( $data['version'] ) ? $data['version'] : 'EC_v1',
			'add_paydata[paymentdata_token_data]'                => isset( $data['data'] ) ? $data['data'] : '',
			'add_paydata[paymentdata_token_signature]'           => isset( $data['signature'] ) ? $data['signature'] : '',
			'add_paydata[paymentdata_token_ephemeral_publickey]' => isset( $header['ephemeralPublicKey'] ) ? $header['ephemeralPublicKey'] : '',
			'add_paydata[paymentdata_token_publickey_hash]'      => isset( $header['publicKeyHash'] ) ? $header['publicKeyHash'] : '',
			'add_paydata[paymentdata_token_transaction_id]'      => isset( $header['transactionId'] ) ? $header['transactionId'] : '',
		];
	}

	/**
	 * @param \WC_Order $order
	 *
	 * @return \Payone\Payone\Api\Response
	 */
	public function execute( \WC_Order $order ) {
		if ( $this->should_submit_cart() ) {
			$this->add_article_list_to_transaction( $order );
		}
		$this->set_reference( $order );
		$this->set( 'amount', $order->get_total() * 100 );
		$this->set( 'currency', strtoupper( $order->get_currency() ) );
		$this->set_personal_data_from_order( $order );
		$this->set_shipping_data_from_order( $order );
		$this->set_customer_ip_from_order( $order );
		$this->set( 'successurl', Plugin::get_success_url( $order, [ 'type' => 'success' ] ) );
		$this->set( 'errorurl', Plugin::get_callback_url( [ 'type' => 'error', 'oid' => $order->get_id() ] ) );
		$this->set( 'backurl', Plugin::get_callback_url( [ 'type' => 'back', 'oid' => $order->get_id() ] ) );

		return $this->submit();
	}
}
