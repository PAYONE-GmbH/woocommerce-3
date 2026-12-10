<?php

namespace Payone\Gateway;

use Payone\Payone\Api\TransactionStatus;
use Payone\Plugin;

/**
 * Apple Pay without own Apple developer account ("mass enablement"), as in the PAYONE plugin for
 * Shopware 6: PAYONE is registered with Apple for the merchant, so neither Apple merchant ID nor
 * merchant identity certificate is needed. The Apple Pay payment session comes from PAYONE
 * (genericpayment, add_paydata[action]=init_applepay_session); the token from Apple is authorized
 * as wallet payment (clearingtype wlt, wallettype APL).
 */
class ApplePay extends RedirectGatewayBase {
	const GATEWAY_ID = 'payone_applepay';

	const SESSION_NONCE_ACTION = 'payone_applepay_session';

	const DOMAIN_ASSOCIATION_PATH = '/.well-known/apple-developer-merchantid-domain-association';

	const SDK_URL = 'https://applepay.cdn-apple.com/jsapi/1.latest/apple-pay-sdk.js';

	/**
	 * Card networks: value for Apple (supportedNetworks) => label.
	 */
	const NETWORKS = [
		'visa'       => 'Visa',
		'masterCard' => 'Mastercard',
		'amex'       => 'American Express',
		'girocard'   => 'girocard',
	];

	const DEFAULT_NETWORKS = [ 'visa', 'masterCard' ];

	/**
	 * Card type for PAYONE per Apple network (first letter, as in the Shopware 6 plugin).
	 */
	const CARD_TYPES = [
		'visa'       => 'V',
		'mastercard' => 'M',
		'amex'       => 'A',
		'girocard'   => 'G',
	];

	const TOKEN_MAX_LENGTH = 32768;

	const DOMAIN_ASSOCIATION_MAX_LENGTH = 65536;

	/** Merchant sessions per visitor IP and minute. */
	const SESSIONS_PER_MINUTE = 10;

	public function __construct() {
		parent::__construct( self::GATEWAY_ID );

		// No own icon: Apple only allows its official Apple Pay mark (to be added from Apple's marketing guidelines).
		$this->icon               = '';
		$this->method_title       = 'PAYONE ' . __( 'Apple Pay', 'payone-woocommerce-3' );
		$this->method_description = __( 'Apple Pay without own Apple developer account (mass enablement): PAYONE creates the Apple Pay session for you. Requires onboarding by PAYONE Merchant Services and the domain verification file provided by PAYONE.', 'payone-woocommerce-3' );
	}

	/**
	 * Hooks that are needed independent of the gateway instance (domain verification file).
	 */
	public static function register_hooks() {
		add_action( 'init', [ self::class, 'serve_domain_association' ], 0 );
	}

	public function init_form_fields() {
		$this->init_common_form_fields( 'PAYONE ' . __( 'Apple Pay', 'payone-woocommerce-3' ) );
		$this->form_fields['countries']['default'] = [ 'DE', 'AT' ];

		$this->form_fields['applepay_display_name'] = [
			'title'       => __( 'Merchant name', 'payone-woocommerce-3' ),
			'type'        => 'text',
			'default'     => '',
			'placeholder' => get_bloginfo( 'name' ),
			'description' => __( 'Shown to the customer in the Apple Pay window. Empty: name of the site.', 'payone-woocommerce-3' ),
			'desc_tip'    => true,
		];
		$this->form_fields['applepay_supported_networks'] = [
			'title'       => __( 'Card networks', 'payone-woocommerce-3' ),
			'type'        => 'multiselect',
			'class'       => 'wc-enhanced-select',
			'options'     => self::NETWORKS,
			'default'     => self::DEFAULT_NETWORKS,
			'description' => __( 'Cards the customer can pay with in Apple Pay. Only select card types that are activated for your PAYONE account. Without card networks Apple Pay is not offered.', 'payone-woocommerce-3' ),
			'desc_tip'    => true,
		];
		$this->form_fields['applepay_domain_association'] = [
			'title'       => __( 'Domain verification file', 'payone-woocommerce-3' ),
			'type'        => 'textarea',
			'default'     => '',
			'css'         => 'width: 400px; height: 6em; font-family: monospace;',
			'description' => sprintf(
			/* translators: %s: URL of the domain verification file */
				__( 'Paste the content of the domain verification file provided by PAYONE. The shop serves it at %s so that Apple can verify the domain (needs pretty permalinks).', 'payone-woocommerce-3' ),
				home_url( self::DOMAIN_ASSOCIATION_PATH )
			),
		];
	}

	/**
	 * Keeps the domain verification file only if it is the unchanged text file.
	 *
	 * @param string $key
	 * @param string|null $value
	 *
	 * @return string
	 */
	public function validate_applepay_domain_association_field( $key, $value ) {
		$value = trim( str_replace( "\r", '', (string) wp_unslash( $value === null ? '' : $value ) ) );
		if ( $value !== '' && self::normalize_domain_association( $value ) === null ) {
			\WC_Admin_Settings::add_error( __( 'The domain verification file must be the unchanged text file.', 'payone-woocommerce-3' ) );

			return (string) $this->get_option( $key );
		}

		return $value;
	}

	public function is_available() {
		return parent::is_available() && $this->get_supported_networks() !== [];
	}

	/**
	 * @return string[] Networks for Apple (supportedNetworks)
	 */
	public function get_supported_networks() {
		$networks = $this->get_option( 'applepay_supported_networks', self::DEFAULT_NETWORKS );

		return array_values( array_intersect( array_keys( self::NETWORKS ), is_array( $networks ) ? $networks : [] ) );
	}

	/**
	 * @return string
	 */
	public function get_display_name() {
		$name = trim( (string) $this->get_option( 'applepay_display_name' ) );

		return $name !== '' ? $name : wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * @return string Host of the shop, as registered with Apple by PAYONE
	 */
	public static function get_domain_name() {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * Configuration for the scripts (classic and block checkout).
	 *
	 * @return array
	 */
	public function get_script_config() {
		return [
			'sdkUrl'      => self::SDK_URL,
			'sessionUrl'  => Plugin::get_callback_url( [ 'type' => 'ajax-applepay-session' ] ),
			'nonce'       => wp_create_nonce( self::SESSION_NONCE_ACTION ),
			'countryCode' => WC()->countries ? WC()->countries->get_base_country() : 'DE',
			'displayName' => $this->get_display_name(),
			'networks'    => $this->get_supported_networks(),
			'i18n'        => [
				'unavailable' => __( 'Apple Pay is not available in this browser. Please choose another payment method.', 'payone-woocommerce-3' ),
				'cancelled'   => __( 'The payment with Apple Pay was not completed. Please try again or choose another payment method.', 'payone-woocommerce-3' ),
				'button'      => __( 'Pay with Apple Pay', 'payone-woocommerce-3' ),
			],
		];
	}

	public function payment_fields() {
		$config = $this->get_script_config();
		include PAYONE_VIEW_PATH . '/gateway/common/checkout-form-fields.php';
		include PAYONE_VIEW_PATH . '/gateway/applepay/payment-form.php';
	}

	public function validate_fields() {
		if ( self::parse_token( self::get_posted_token(), $this->get_supported_networks() ) === null ) {
			wc_add_notice( __( 'The payment with Apple Pay was not completed. Please try again or choose another payment method.', 'payone-woocommerce-3' ), 'error' );

			return false;
		}

		return true;
	}

	/**
	 * @param int $order_id
	 *
	 * @return array
	 * @throws \WC_Data_Exception
	 */
	public function process_payment( $order_id ) {
		return $this->process_redirect( $order_id, \Payone\Transaction\ApplePay::class );
	}

	/**
	 * @param TransactionStatus $transaction_status
	 */
	public function process_transaction_status( TransactionStatus $transaction_status ) {
		parent::process_transaction_status( $transaction_status );

		if ( $transaction_status->no_further_action_necessary() ) {
			return;
		}

		$order = $transaction_status->get_order();

		if ( $transaction_status->is_overpaid() ) {
			$order->add_order_note( __( 'Payment received. Customer overpaid!', 'payone-woocommerce-3' ) );
			$order->payment_complete();
		} elseif ( $transaction_status->is_underpaid() ) {
			$order->add_order_note( __( 'Payment received. Customer underpaid!', 'payone-woocommerce-3' ) );
		} elseif ( $transaction_status->is_paid() ) {
			$order->add_order_note( __( 'Payment received.', 'payone-woocommerce-3' ) );
			$order->payment_complete();
		}
	}

	public function order_status_changed( \WC_Order $order, $from_status, $to_status ) {
		if ( $from_status === 'on-hold' && $to_status === 'processing' ) {
			$this->capture( $order );
		}
	}

	/**
	 * Callback type "ajax-applepay-session": Apple Pay merchant session from PAYONE for
	 * onvalidatemerchant. Only with nonce, for a non-empty cart or an open order with matching
	 * order key, and throttled per IP.
	 */
	public function process_session_callback() {
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );

		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, self::SESSION_NONCE_ACTION ) ) {
			self::send_json( [ 'success' => false ], 403 );
		}

		$allowed = WC()->cart && ! WC()->cart->is_empty();
		if ( ! $allowed && isset( $_POST['order_id'], $_POST['order_key'] ) ) {
			$order   = wc_get_order( absint( wp_unslash( $_POST['order_id'] ) ) );
			$key     = sanitize_text_field( wp_unslash( $_POST['order_key'] ) );
			$allowed = $order && hash_equals( $order->get_order_key(), $key ) && $order->needs_payment();
		}
		if ( ! $allowed || $this->enabled !== 'yes' || $this->get_supported_networks() === [] ) {
			self::send_json( [ 'success' => false ], 403 );
		}

		$ip       = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$throttle = 'payone_applepay_' . md5( $ip );
		$count    = (int) get_transient( $throttle );
		if ( $count >= self::SESSIONS_PER_MINUTE ) {
			self::send_json( [ 'success' => false ], 429 );
		}
		set_transient( $throttle, $count + 1, MINUTE_IN_SECONDS );

		$currency = get_woocommerce_currency();
		if ( isset( $order ) && $order ) {
			$currency = $order->get_currency();
		}

		$transaction = new \Payone\Transaction\ApplePaySession( $this );
		$response    = $transaction->execute( $currency, $this->get_display_name(), self::get_domain_name() );
		$session     = self::decode_session( $response->get( 'add_paydata[applepay_payment_session]' ) );
		if ( $session === null ) {
			error_log( 'PAYONE Apple Pay: no merchant session from PAYONE. ' . ( $response->has_error() ? $response->get_error_message() : 'Status: ' . $response->get( 'status' ) ) );
			self::send_json( [ 'success' => false ], 502 );
		}

		self::send_json( [ 'success' => true, 'data' => $session ] );
	}

	/**
	 * @param array $data
	 * @param int $status
	 */
	private static function send_json( array $data, $status = 200 ) {
		status_header( $status );
		echo wp_json_encode( $data );
		exit;
	}

	/**
	 * Merchant session from the PAYONE response (Base64 JSON).
	 *
	 * @param mixed $encoded
	 *
	 * @return array|null
	 */
	public static function decode_session( $encoded ) {
		if ( ! is_string( $encoded ) || $encoded === '' ) {
			return null;
		}
		$json    = base64_decode( $encoded, true );
		$session = is_string( $json ) ? json_decode( $json, true ) : null;

		return is_array( $session ) ? $session : null;
	}

	/**
	 * @return string Token as posted: Base64 of the JSON of Apple's payment token
	 */
	public static function get_posted_token() {
		return isset( $_POST['payone_applepay_token'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['payone_applepay_token'] ) ) ) : '';
	}

	/**
	 * Apple's payment token ({paymentData, paymentMethod}) from Base64, if complete and with an
	 * enabled network; otherwise null.
	 *
	 * @param string $base64
	 * @param string[] $networks Enabled networks (values of self::NETWORKS)
	 *
	 * @return array|null
	 */
	public static function parse_token( $base64, array $networks ) {
		if ( ! is_string( $base64 ) || $base64 === '' || strlen( $base64 ) > self::TOKEN_MAX_LENGTH ) {
			return null;
		}
		$json  = base64_decode( $base64, true );
		$token = is_string( $json ) ? json_decode( $json, true, 12 ) : null;
		if ( ! is_array( $token ) || ! isset( $token['paymentData'] ) || ! is_array( $token['paymentData'] ) ) {
			return null;
		}

		$data   = $token['paymentData'];
		$header = isset( $data['header'] ) && is_array( $data['header'] ) ? $data['header'] : [];
		if ( ! isset( $data['version'] ) || $data['version'] !== 'EC_v1' ) {
			return null;
		}
		foreach ( [ 'data' => $data, 'signature' => $data, 'ephemeralPublicKey' => $header, 'publicKeyHash' => $header ] as $field => $source ) {
			if ( ! isset( $source[ $field ] ) || ! is_string( $source[ $field ] ) || $source[ $field ] === '' || base64_decode( $source[ $field ], true ) === false ) {
				return null;
			}
		}
		if ( ! isset( $header['transactionId'] ) || ! is_string( $header['transactionId'] ) || ! preg_match( '/^[a-f0-9]{64}\z/i', $header['transactionId'] ) ) {
			return null;
		}

		$network = self::network( isset( $token['paymentMethod']['network'] ) ? $token['paymentMethod']['network'] : '' );
		if ( $network === null || ! in_array( $network, array_map( 'strtolower', $networks ), true ) ) {
			return null;
		}

		return $token;
	}

	/**
	 * @param mixed $value Network from Apple, e.g. "Visa", "MasterCard", "AmEx"
	 *
	 * @return string|null Lower case network, if known
	 */
	public static function network( $value ) {
		$network = strtolower( (string) preg_replace( '/[^a-z]/i', '', is_string( $value ) ? $value : '' ) );

		return isset( self::CARD_TYPES[ $network ] ) ? $network : null;
	}

	/**
	 * @param string|null $value
	 *
	 * @return string|null The file content, or null if nothing usable is configured
	 */
	public static function normalize_domain_association( $value ) {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( $value );
		if ( $value === '' || strlen( $value ) > self::DOMAIN_ASSOCIATION_MAX_LENGTH || preg_match( '/[^\x20-\x7E\r\n\t]/', $value ) ) {
			return null;
		}

		return $value;
	}

	/**
	 * Serves the domain verification file at /.well-known/apple-developer-merchantid-domain-association
	 * (also with .txt). A physical file at that path is still served by the web server first.
	 */
	public static function serve_domain_association() {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
		$base = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( $uri !== $base . self::DOMAIN_ASSOCIATION_PATH && $uri !== $base . self::DOMAIN_ASSOCIATION_PATH . '.txt' ) {
			return;
		}
		$settings = get_option( 'woocommerce_' . self::GATEWAY_ID . '_settings', [] );
		$content  = self::normalize_domain_association( is_array( $settings ) && isset( $settings['applepay_domain_association'] ) ? $settings['applepay_domain_association'] : null );
		if ( $content === null ) {
			return;
		}

		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: no-store' );
		echo $content; // Text file, checked for printable ASCII when saved, sent as text/plain.
		exit;
	}
}
