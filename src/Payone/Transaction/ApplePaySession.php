<?php

namespace Payone\Transaction;

/**
 * Apple Pay mass enablement: PAYONE creates the Apple Pay payment session for the merchant
 * (genericpayment, add_paydata[action]=init_applepay_session). The response contains the session
 * Base64-encoded in add_paydata[applepay_payment_session].
 */
class ApplePaySession extends Base {
	const ACTION = 'init_applepay_session';

	/**
	 * @param \Payone\Gateway\GatewayBase $gateway
	 */
	public function __construct( $gateway ) {
		parent::__construct( 'genericpayment' );
		$this->set_data_from_gateway( $gateway );

		$this->set( 'clearingtype', 'wlt' );
		$this->set( 'wallettype', 'APL' );
		$this->set( 'add_paydata[action]', self::ACTION );
	}

	/**
	 * @param string $currency
	 * @param string $display_name Shown to the customer in the Apple Pay window
	 * @param string $domain_name Host of the shop
	 *
	 * @return \Payone\Payone\Api\Response
	 */
	public function execute( $currency, $display_name, $domain_name ) {
		$this->set( 'currency', strtoupper( $currency ) );
		$this->set( 'add_paydata[display_name]', $display_name );
		$this->set( 'add_paydata[domain_name]', $domain_name );

		return $this->submit();
	}
}
