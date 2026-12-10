<?php

namespace Payone;

use Payone\Database\Migration;
use Payone\Gateway\AmazonPay;
use Payone\Gateway\AmazonPayBase;
use Payone\Gateway\AmazonPayExpress;
use Payone\Gateway\GatewayBase;
use Payone\Gateway\KlarnaBase;
use Payone\Gateway\KlarnaInstallments;
use Payone\Gateway\KlarnaInvoice;
use Payone\Gateway\KlarnaSofort;
use Payone\Gateway\PayPalExpress;
use Payone\Gateway\PayPalV2;
use Payone\Gateway\PayPalV2Base;
use Payone\Gateway\PayPalV2Express;
use Payone\Gateway\RatepayInstallments;
use Payone\Gateway\SepaDirectDebit;
use Payone\Payone\Api\TransactionStatus;
use Payone\Transaction\Log;

class Plugin {
	// @deprecated
	const CALLBACK_SLUG = 'payone-callback';

	/**
	 * Payment methods that were removed from the plugin (PAYONE Secured / Payla).
	 * Orders paid with them still exist, so their transaction status has to be accepted.
	 */
	const REMOVED_GATEWAY_IDS = [
		'payone_secured_invoice',
		'payone_secured_installment',
		'payone_secured_direct_debit',
	];

	const PAYONE_IP_RANGES = [
		'213.178.72.196',
		'213.178.72.197',
		'217.70.200.0/24',
		'185.60.20.0/24'
	];

	/**
	 * Wird benutzt, um die Capture-Mail zu verhindern, wenn das Capture nicht erfolgreich war.
	 *
	 * @var bool
	 */
	public static $send_mail_after_capture = true;

	/**
	 * @return array
	 * @todo Evtl. Zugriff über file_get_contents('php://input') realisieren, wenn der Server file_get_contents zulässt
	 *
	 */
	public static function get_post_vars() {
		return $_POST;
	}

	public function init() {
		$migration = new Migration();
		$migration->run();

		if ( is_admin() ) {
			$settings = new \Payone\Admin\Settings();
			$settings->init();
			$assets = new \Payone\Admin\Assets();
			$assets->init();
		}
		add_action( 'woocommerce_api_payoneplugin', [ $this, 'handle_callback' ] );

		// @deprecated
		add_action( 'init', [ $this, 'add_callback_url' ] );

		$gateways = [
			\Payone\Gateway\CreditCard::GATEWAY_ID          => \Payone\Gateway\CreditCard::class,
			\Payone\Gateway\CreditCardHtp::GATEWAY_ID       => \Payone\Gateway\CreditCardHtp::class,
			\Payone\Gateway\SepaDirectDebit::GATEWAY_ID    => \Payone\Gateway\SepaDirectDebit::class,
			\Payone\Gateway\PrePayment::GATEWAY_ID          => \Payone\Gateway\PrePayment::class,
			\Payone\Gateway\Eps::GATEWAY_ID                 => \Payone\Gateway\Eps::class,
			\Payone\Gateway\Invoice::GATEWAY_ID             => \Payone\Gateway\Invoice::class,
			\Payone\Gateway\SafeInvoice::GATEWAY_ID         => \Payone\Gateway\SafeInvoice::class,
			\Payone\Gateway\PayPal::GATEWAY_ID              => \Payone\Gateway\PayPal::class,
			\Payone\Gateway\PayPalExpress::GATEWAY_ID       => \Payone\Gateway\PayPalExpress::class,
			\Payone\Gateway\Alipay::GATEWAY_ID              => \Payone\Gateway\Alipay::class,
			\Payone\Gateway\KlarnaInvoice::GATEWAY_ID       => \Payone\Gateway\KlarnaInvoice::class,
			\Payone\Gateway\KlarnaInstallments::GATEWAY_ID  => \Payone\Gateway\KlarnaInstallments::class,
			\Payone\Gateway\KlarnaSofort::GATEWAY_ID        => \Payone\Gateway\KlarnaSofort::class,
			\Payone\Gateway\Bancontact::GATEWAY_ID          => \Payone\Gateway\Bancontact::class,
			\Payone\Gateway\Ideal::GATEWAY_ID               => \Payone\Gateway\Ideal::class,
			\Payone\Gateway\RatepayOpenInvoice::GATEWAY_ID  => \Payone\Gateway\RatepayOpenInvoice::class,
			\Payone\Gateway\RatepayDirectDebit::GATEWAY_ID  => \Payone\Gateway\RatepayDirectDebit::class,
			\Payone\Gateway\RatepayInstallments::GATEWAY_ID => \Payone\Gateway\RatepayInstallments::class,
			\Payone\Gateway\Przelewy24::GATEWAY_ID          => \Payone\Gateway\Przelewy24::class,
			\Payone\Gateway\AmazonPayExpress::GATEWAY_ID    => \Payone\Gateway\AmazonPayExpress::class,
			\Payone\Gateway\AmazonPay::GATEWAY_ID           => \Payone\Gateway\AmazonPay::class,
			\Payone\Gateway\PayPalV2::GATEWAY_ID            => \Payone\Gateway\PayPalV2::class,
			\Payone\Gateway\PayPalV2Express::GATEWAY_ID     => \Payone\Gateway\PayPalV2Express::class,
			\Payone\Gateway\Wero::GATEWAY_ID                => \Payone\Gateway\Wero::class,
			\Payone\Gateway\GooglePay::GATEWAY_ID           => \Payone\Gateway\GooglePay::class,
			\Payone\Gateway\ApplePay::GATEWAY_ID            => \Payone\Gateway\ApplePay::class,
		];

		\Payone\Gateway\ApplePay::register_hooks();

		foreach ( $gateways as $gateway ) {
			add_filter( 'woocommerce_payment_gateways', [ $gateway, 'add' ] );
		}

		add_action( 'woocommerce_order_status_changed', [ $this, 'order_status_changed' ], 10, 3 );

		$plugin_rel_path = dirname( plugin_basename( __FILE__ ) ) . '/../../lang/';
		load_plugin_textdomain( 'payone-woocommerce-3', false, $plugin_rel_path );

		add_action( 'woocommerce_after_checkout_form', [ $this, 'add_javascript' ] );
		add_action( 'woocommerce_after_cart', [ $this, 'add_javascript' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enque_javascript' ] );
		add_action( 'woocommerce_thankyou', [ $this, 'add_content_to_thankyou_page' ] );

		add_action( 'woocommerce_order_status_processing', [ $this, 'pre_disable_capture_mail_filter' ], 10, 2 );
		add_filter( 'woocommerce_email_enabled_customer_processing_order', [ $this, 'disable_capture_mail_filter' ] );

		add_action( 'wp_head', [ $this, 'add_stylesheet' ] );

		add_action( 'woocommerce_order_details_after_order_table', [
			$this,
			'handle_woocommerce_order_details_after_order_table'
		] );

		add_action( 'woocommerce_admin_order_data_after_order_details', [
			$this,
			'handle_woocommerce_admin_order_data_after_order_details'
		] );
	}

	/**
	 * @param \WC_Order $order
	 */
	public function handle_woocommerce_order_details_after_order_table( $order ) {
		$gateway = self::get_gateway_for_order( $order );

		// Show only if PAYONE Gateway was used and there is non empty _invoiceid.
		if ( $gateway instanceof GatewayBase && $order->get_meta( '_invoiceid' ) !== '' ) {
			include PAYONE_VIEW_PATH . '/order/order-download-invoice.php';
		}
	}

	/**
	 * @param \WC_Order $order
	 */
	public function handle_woocommerce_admin_order_data_after_order_details( $order ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$gateway = self::get_gateway_for_order( $order );

		// Show only if PAYONE Gateway was used and there is non empty _invoiceid.
		if ( $gateway instanceof GatewayBase && $order->get_meta( '_invoiceid' ) !== '' ) {
			include PAYONE_VIEW_PATH . '/admin/meta-boxes/order-download-invoice.php';
		}
	}

	/**
	 * Wenn die Bestellung den Status zu "processing" ändert und es sich um eine Bestellung mit "preauthorization"
	 * handelt, wird ein Capture nur manuell erfolgen. Deshalb wird self::$send_mail_after_capture auf false
	 * gesetzt, damit innerhalb von Capture::execute() nur die manuell verschickte Mail rausgeht - und dann auch nur,
	 * wenn das Capture erfolgreich war.
	 *
	 * @param $order_id
	 * @param $order
	 */
	public function pre_disable_capture_mail_filter( $order_id, $order ) {
		if ( ! $order ) {
			$order = wc_get_order( $order_id );
		}

		$authorization_method = $order->get_meta( '_authorization_method' );
		if ( $authorization_method === 'preauthorization' ) {
			self::$send_mail_after_capture = false;
		}
	}

	/**
	 * Sorgt dafür, dass über das Setzen von self::$send_mail_after_capture getriggert werden kann, ob die
	 * processing-Mail verschickt wird, oder nicht.
	 *
	 * @param $value
	 *
	 * @return bool
	 */
	public function disable_capture_mail_filter( $value ) {
		$screen = isset( $GLOBALS['current_screen'] ) ? $GLOBALS['current_screen'] : '';
		if ( $screen && $screen->id === 'woocommerce_page_wc-settings' ) {
			return $value;
		}

		return $value && self::$send_mail_after_capture;
	}

	/**
	 * @param array $query
	 *
	 * @return string
	 */
	/**
	 * Order meta key of the secret token that is part of the success URL sent to PAYONE.
	 */
	const SUCCESS_TOKEN_META_KEY = '_payone_success_token';

	/**
	 * Builds the success URL for a redirect payment. The URL contains a random token that is only
	 * known to PAYONE, so a customer cannot mark an order as paid by calling the URL directly.
	 *
	 * @param \WC_Order $order
	 * @param array     $query
	 *
	 * @return string
	 */
	public static function get_success_url( \WC_Order $order, array $query ) {
		$token = wp_generate_password( 32, false );
		$order->update_meta_data( self::SUCCESS_TOKEN_META_KEY, $token );
		$order->save_meta_data();

		$query['oid']    = $order->get_id();
		$query['ptoken'] = $token;

		return self::get_callback_url( $query );
	}

	/**
	 * Checks the token of a success URL and invalidates it, so the URL can only be used once.
	 *
	 * @param \WC_Order $order
	 *
	 * @return bool
	 */
	public static function verify_success_token( \WC_Order $order ) {
		$expected = (string) $order->get_meta( self::SUCCESS_TOKEN_META_KEY );
		$given    = isset( $_GET['ptoken'] ) ? (string) wp_unslash( $_GET['ptoken'] ) : '';

		if ( $expected === '' || $given === '' || ! hash_equals( $expected, $given ) ) {
			return false;
		}

		$order->delete_meta_data( self::SUCCESS_TOKEN_META_KEY );
		$order->save_meta_data();

		return true;
	}

	/**
	 * Handles a success URL with a missing or invalid token: orders that are already paid lead to
	 * the thank-you page, all others back to the checkout. The order itself is not changed.
	 *
	 * @param \WC_Order        $order
	 * @param \WC_Payment_Gateway $gateway
	 */
	public static function redirect_after_invalid_success_token( \WC_Order $order, $gateway ) {
		if ( $order->is_paid() || $order->has_status( 'on-hold' ) ) {
			wp_redirect( $gateway->get_return_url( $order ) );
			exit;
		}

		wc_add_notice( __( 'Payment error: ', 'payone-woocommerce-3' ) . __( 'Payment provider returned error', 'payone-woocommerce-3' ), 'error' );
		wp_redirect( wc_get_checkout_url() );
		exit;
	}

	public static function get_callback_url( array $query ) {
		if ( get_option( 'permalink_structure' ) === '' ) {
			$url = site_url() . '/?wc-api=payoneplugin';
		} else {
			$url = site_url() . '/wc-api/payoneplugin/';
		}

		// Parse shop URL to operate on it
		$parsed_url = parse_url( $url );

		// Check if the shop URL could be parsed, return $url as fallback
		if ( ! is_array( $parsed_url ) ) {
			error_log( 'Cannot build PAYONE callback URL, parse_url() fails to parse shop URL.' );

			return $url;
		}

		$query_data = [];

		// If the shop URL contains a query string, parse it too
		if ( isset( $parsed_url['query'] ) ) {
			parse_str( $parsed_url['query'], $query_data );
		}

		// Make new query string from combined query data
		$parsed_url['query'] = http_build_query( array_merge( $query_data, $query ) );

		// Build URL from parts
		$url = self::unparse_url( $parsed_url );

		return $url;
	}

	/**
	 * Makes URL from parse_url data.
	 * @see https://www.php.net/manual/en/function.parse-url.php
	 *
	 * @param array $parsed_url Data as returned from parse_url.
	 *
	 * @return string The URL.
	 */
	private static function unparse_url( array $parsed_url ) {
		$scheme   = isset( $parsed_url['scheme'] ) ? $parsed_url['scheme'] . '://' : '';
		$host     = isset( $parsed_url['host'] ) ? $parsed_url['host'] : '';
		$port     = isset( $parsed_url['port'] ) ? ':' . $parsed_url['port'] : '';
		$user     = isset( $parsed_url['user'] ) ? $parsed_url['user'] : '';
		$pass     = isset( $parsed_url['pass'] ) ? ':' . $parsed_url['pass'] : '';
		$pass     = ( $user || $pass ) ? "$pass@" : '';
		$path     = isset( $parsed_url['path'] ) ? $parsed_url['path'] : '';
		$query    = isset( $parsed_url['query'] ) ? '?' . $parsed_url['query'] : '';
		$fragment = isset( $parsed_url['fragment'] ) ? '#' . $parsed_url['fragment'] : '';

		return "{$scheme}{$user}{$pass}{$host}{$port}{$path}{$query}{$fragment}";
	}

	/**
	 * https://gist.github.com/tott/7684443
	 *
	 * @param string $ip_address
	 * @param string $range
	 *
	 * @return bool
	 */
	public static function ip_address_is_in_range( $ip_address, $range ) {
		if ( strpos( $ip_address, '::ffff:' ) === 0 ) {
			$ip_address = substr( $ip_address, 7 );
		}

		if ( strpos( $range, '/' ) === false ) {
			$range .= '/32';
		}
		list( $range, $netmask ) = explode( '/', $range, 2 );
		$range_decimal    = ip2long( $range );
		$ip_decimal       = ip2long( $ip_address );
		$wildcard_decimal = pow( 2, ( 32 - $netmask ) ) - 1;
		$netmask_decimal  = ~$wildcard_decimal;

		return ( $ip_decimal & $netmask_decimal ) === ( $range_decimal & $netmask_decimal );
	}

	// @deprecated
	public function add_callback_url() {
		add_rewrite_rule( '^' . self::CALLBACK_SLUG . '/?$', 'index.php?' . self::CALLBACK_SLUG . '=true', 'top' );
		add_filter( 'query_vars', [ $this, 'add_rewrite_var' ] );
		add_action( 'template_redirect', [ $this, 'catch_payone_callback' ] );
	}

	// @deprecated
	public function add_rewrite_var( $vars ) {
		$vars[] = self::CALLBACK_SLUG;

		return $vars;
	}

	// @deprecated
	public function catch_payone_callback() {
		if ( get_query_var( self::CALLBACK_SLUG ) ) {
			$this->handle_callback();
		}
	}

	public function handle_callback() {
		if ( $this->is_download_invoice_request() ) {
			return $this->process_callback_download_invoice();
		}
		if ( $this->is_callback_after_redirect() ) {
			return $this->process_callback_after_redirect();
		}
		if ( $this->is_manage_mandate_callback() ) {
			return $this->process_manage_mandate_callback();
		}
		if ( $this->is_manage_mandate_getfile() ) {
			return $this->process_manage_mandate_getfile();
		}
		if ( $this->is_klarna_start_session_callback() ) {
			return $this->process_klarna_start_session_callback();
		}
		if ( $this->is_paypal_express_set_checkout_callback() ) {
			return $this->process_paypal_express_set_checkout_callback();
		}
		if ( $this->is_paypal_express_get_checkout() ) {
			return $this->process_paypal_express_get_checkout();
		}
		if ( $this->is_amazonpay() ) {
			return $this->process_amazonpay();
		}
		if ( $this->is_paypalv2() ) {
			return $this->process_paypalv2();
		}
		if ( $this->is_ratepay_calculate_callback() ) {
			return $this->process_ratepay_calculate();
		}
		if ( $this->is_api_settings_callback() ) {
			$this->process_check_api_settings_callback();
			exit;
		}
		if ( $this->is_cart_info_callback() ) {
			$this->process_cart_info_callback();
			exit;
		}
		if ( isset( $_GET['type'] ) && $_GET['type'] === 'ajax-applepay-session' ) {
			$gateway = self::find_gateway( \Payone\Gateway\ApplePay::GATEWAY_ID );
			if ( $gateway ) {
				$gateway->process_session_callback();
			}
			exit;
		}
		if ( isset( $_GET['type'] ) && $_GET['type'] === 'ajax-htp-jwt' ) {
			$gateway = self::find_gateway( \Payone\Gateway\CreditCardHtp::GATEWAY_ID );
			if ( $gateway ) {
				$gateway->process_jwt_callback();
			}
			exit;
		}

		$response = 'ERROR';
		if ( $this->request_is_from_payone() ) {
			do_action( 'payone_transaction_callback' );

			try {
				$response = $this->process_callback();
			} catch ( \Exception $e ) {
				$response .= ' (' . $e->getMessage() . ')';
			}

			if ( $response === 'TSOK' ) {
				Log::construct_from_post_vars();
			}
		}

		echo $response;
		exit();
	}

	/**
	 * @return string
	 */
	public function process_callback() {
		$transaction_status = TransactionStatus::construct_from_post_parameters();

		if ( ! $transaction_status->has_valid_order() ) {
			$removed_gateway_response = $this->process_callback_for_removed_gateway( $transaction_status );
			if ( $removed_gateway_response !== null ) {
				return $removed_gateway_response;
			}

			if ( ! apply_filters( 'payone_do_throw_error_on_invalid_order', true ) ) {
				return 'TSOK';
			}

			return 'Order for reference ' . $transaction_status->get( 'reference' ) . ' not found';
		}

		$do_process_callback = true;
		$do_process_callback = apply_filters( 'payone_do_process_callback', $do_process_callback, $transaction_status );

		if ( $do_process_callback ) {
			$gateway = $transaction_status->get_gateway();
			if ( $transaction_status->get( 'key' ) === hash( 'md5', $gateway->get_key() ) ) {
				$gateway->process_transaction_status( $transaction_status );
			} else {
				return 'ERROR: Wrong key';
			}
		}

		return 'TSOK';
	}

	/**
	 * Accepts the transaction status of an order whose payment method was removed from the plugin.
	 * Without this PAYONE would get an error and send the status again and again.
	 *
	 * @param TransactionStatus $transaction_status
	 *
	 * @return string|null Response for PAYONE, null if the order does not use a removed payment method
	 */
	private function process_callback_for_removed_gateway( TransactionStatus $transaction_status ) {
		$order_id = $transaction_status->get_order_id();
		$order    = $order_id ? wc_get_order( $order_id ) : null;
		if ( ! $order || ! in_array( $order->get_payment_method(), self::REMOVED_GATEWAY_IDS, true ) ) {
			return null;
		}

		$settings = get_option( 'woocommerce_' . $order->get_payment_method() . '_settings', [] );
		if ( ! is_array( $settings ) || ! isset( $settings['use_global_settings'] ) || $settings['use_global_settings'] ) {
			$settings = get_option( \Payone\Admin\Option\Account::OPTION_NAME, [] );
		}
		$key = is_array( $settings ) && isset( $settings['key'] ) ? $settings['key'] : '';
		if ( $key === '' || $transaction_status->get( 'key' ) !== hash( 'md5', $key ) ) {
			return 'ERROR: Wrong key';
		}

		$order->add_order_note( sprintf(
		/* translators: %s: PAYONE txaction, e.g. paid */
			__( 'PAYONE transaction status "%s" received. This payment method is no longer supported by the plugin, please check the payment in the PAYONE Merchant Interface.', 'payone-woocommerce-3' ),
			$transaction_status->get_action()
		) );

		return 'TSOK';
	}

	public function order_status_changed( $id, $from_status, $to_status ) {
		$order   = new \WC_Order( $id );
		$gateway = self::get_gateway_for_order( $order );

		if ( $gateway && method_exists( $gateway, 'order_status_changed' ) ) {
			$gateway->order_status_changed( $order, $from_status, $to_status );
		}
	}

	/**
	 * @return bool
	 */
	private function request_is_from_payone() {
		$ip_address = $_SERVER['REMOTE_ADDR'];

		$result = false;

		foreach ( self::PAYONE_IP_RANGES as $range ) {
			if ( self::ip_address_is_in_range( $ip_address, $range ) ) {
				$result = true;
				break;
			}
		}

		return apply_filters( 'payone_request_is_from_payone', $result );
	}

	private function is_api_settings_callback() {
		if ( isset( $_GET['type'] ) && $_GET['type'] === 'ajax-test-api-settings' ) {
			return true;
		}

		return false;
	}

	private function process_check_api_settings_callback() {
		$result = false;

		$gateway_id = $_POST['gateway_id'];

		$gateway = self::find_gateway( $gateway_id );
		if ( $gateway ) {
			$result = $gateway->payone_api_settings_are_valid();
		}

		$message = $result ? __( 'successful', 'payone-woocommerce-3' ) : __( 'failed', 'payone-woocommerce-3' );

		echo json_encode( [
			'gateway_id' => $gateway_id,
			'message'    => $message,
			'result'     => $result,
		] );
		exit;
	}

	private function is_cart_info_callback() {
		if ( isset( $_GET['type'] ) && $_GET['type'] === 'ajax-cart-info' ) {
			return true;
		}

		return false;
	}

	private function process_cart_info_callback() {
		$cart = WC()->cart;
		$info = [
			'currency' => get_woocommerce_currency(),
			'country'  => '',
			'amount'   => '0.0',
		];
		if ( $cart ) {
			$info['country'] = WC()->cart->get_customer()->get_billing_country( 'edit' );
			$info['amount'] = (string)WC()->cart->get_total( 'edit' );
		}
		echo json_encode( $info );
		exit;
	}

	/**
	 * @return bool
	 */
	private function is_download_invoice_request() {
		return isset( $_GET['type'], $_GET['oid'] ) && $_GET['type'] === 'download-invoice' && ! empty( $_GET['oid'] );
	}

	/**
	 * @return bool
	 */
	private function is_callback_after_redirect() {
		$allowed_redirect_types = [ 'success', 'error', 'back' ];
		if ( isset( $_GET['type'] ) && in_array( $_GET['type'], $allowed_redirect_types, true )
		     && isset( $_GET['oid'] ) && (int) $_GET['oid']
		) {
			return true;
		}

		return false;
	}

	/**
	 * @return array
	 */
	private function process_callback_after_redirect() {
		$order_id = (int) $_GET['oid'];

		$order   = new \WC_Order( $order_id );
		$gateway = self::get_gateway_for_order( $order );

		$logged_in_user_id = wp_get_current_user()->ID;
		$session_order_key = null;
		if ( WC()->session ) {
			$session_order_key = WC()->session->get( 'order_key' );
		}

		$redirect_allowed = false;
		if ( $logged_in_user_id ) {
			$order_user = $order->get_user();
			if ( $order_user && $order->get_user()->ID === $logged_in_user_id ) {
				$redirect_allowed = true;
			}
		} elseif ( $session_order_key && $session_order_key === $order->get_order_key() ) {
			$redirect_allowed = true;
		}

		if ( $redirect_allowed ) {
			return $gateway->process_payment( $order_id );
		}

		wp_redirect( wc_get_checkout_url() );
		exit;
	}

	/**
	 * @return array{status:string,message:string}
	 */
	private function process_callback_download_invoice() {
		$order_id = (int) ( isset( $_GET['oid'] ) ? $_GET['oid'] : 0 );

		if ( $order_id < 1 ) {
			return [
				'status'  => 'error',
				'message' => __( 'Could not find order.', 'payone-woocommerce-3' ),
			];
		}

		/** @var \WP_User|null $logged_in_user */
		$logged_in_user = wp_get_current_user();

		// User must be logged in.
		if ( ! $logged_in_user instanceof \WP_User ) {
			return [
				'status'  => 'error',
				'message' => __( 'User is not logged in.', 'payone-woocommerce-3' ),
			];
		}

		$order = new \WC_Order( $order_id );
		/** @var \WP_User|false $order_user */
		$order_user = $order->get_user();

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			// Unless this was requested by a user that has 'manage_woocommerce' capability, check if this order
			// actually belongs to logged in user. Behave like order could not be found. Do not give out any info.
			if ( ! $order_user instanceof \WP_User || (int) $order_user->get( 'id' ) !== (int) $logged_in_user->get( 'id' ) ) {
				return [
					'status'  => 'error',
					'message' => __( 'Could not find order.', 'payone-woocommerce-3' ),
				];
			}
		}

		$gateway = self::get_gateway_for_order( $order );

		if ( ! $gateway instanceof GatewayBase ) {
			return [
				'status'  => 'error',
				'message' => __( 'Could not get payment method for order.', 'payone-woocommerce-3' ),
			];
		}

		$splFileInfo = $gateway->get_invoice_for_order( $order );

		if ( ! $splFileInfo instanceof \SplFileInfo ) {
			return [
				'status'  => 'error',
				'message' => __( 'Could not get invoice from PAYONE gateway.', 'payone-woocommerce-3' ),
			];
		}

		$filePath = (string) $splFileInfo->getRealPath();

		if ( ! file_exists( $filePath ) ) {
			return [
				'status'  => 'error',
				'message' => __( 'Could not find a file on server.', 'payone-woocommerce-3' ),
			];
		}

		if ( ! is_readable( $filePath ) ) {
			return [
				'status'  => 'error',
				'message' => __( 'Could not read a file from server.', 'payone-woocommerce-3' ),
			];
		}

		$finfo = finfo_open( FILEINFO_MIME_TYPE );
		header( sprintf( 'Content-Type: %s', (string) finfo_file( $finfo, $filePath ) ) );
		finfo_close( $finfo );

		header( sprintf( 'Content-Disposition: attachment; filename=%s', (string) basename( $filePath ) ) );
		header( 'Expires: 0' );
		header( 'Cache-Control: must-revalidate' );
		header( 'Pragma: public' );
		header( sprintf( 'Content-Length: %s', (string) filesize( $filePath ) ) );

		ob_clean();
		flush();

		readfile( $filePath );
		exit;
	}

	/**
	 * @return bool
	 */
	private function is_manage_mandate_callback() {
		if ( isset( $_GET['type'] ) && $_GET['type'] === 'ajax-manage-mandate' ) {
			return true;
		}

		return false;
	}

	/**
	 * @return array
	 */
	private function process_manage_mandate_callback() {
		$gateway = self::find_gateway( SepaDirectDebit::GATEWAY_ID );

		return $gateway->process_manage_mandate( $_POST );
	}

	/**
	 * @return bool
	 */
	private function is_manage_mandate_getfile() {
		if ( isset( $_GET['type'] ) && $_GET['type'] === 'manage-mandate-getfile' ) {
			return true;
		}

		return false;
	}

	/**
	 * @return array
	 */
	private function process_manage_mandate_getfile() {
		$gateway = self::find_gateway( SepaDirectDebit::GATEWAY_ID );

		return $gateway->process_manage_mandate_getfile( $_GET );
	}

	/**
	 * @return bool
	 */
	private function is_klarna_start_session_callback() {
		if ( isset( $_GET['type'] ) && $_GET['type'] === 'ajax-klarna-start-session' ) {
			return true;
		}

		return false;
	}

	/**
	 * @return array
	 */
	private function process_klarna_start_session_callback() {
		$payment_category = isset( $_POST['category'] ) ? $_POST['category'] : null;
		unset( $_POST['category'] );

		$gateway_id = null;
		if ( $payment_category === 'pay_later' ) {
			$gateway_id = KlarnaInvoice::GATEWAY_ID;
		} elseif ( $payment_category === 'pay_over_time' ) {
			$gateway_id = KlarnaInstallments::GATEWAY_ID;
		} elseif ( $payment_category === 'direct_debit' ) {
			$gateway_id = KlarnaSofort::GATEWAY_ID;
		}

		if ( $gateway_id ) {
			$gateway = self::find_gateway( $gateway_id );
			if ( $gateway ) {
				self::set_session_value( KlarnaBase::SESSION_KEY_SESSION_STARTED, true );

				return $gateway->process_start_session( $_POST );
			}
		}

		return null;
	}

	/**
	 * @return bool
	 */
	private function is_paypal_express_set_checkout_callback() {
		if ( isset( $_GET['type'] ) && $_GET['type'] === 'ajax-paypal-express-set-checkout' ) {
			return true;
		}

		return false;
	}

	/**
	 * @return array
	 */
	private function process_paypal_express_set_checkout_callback() {
		$gateway = self::find_gateway( PayPalExpress::GATEWAY_ID );
		if ( $gateway ) {
			return $gateway->process_set_checkout();
		}

		return null;
	}

	/**
	 * @return bool
	 */
	private function is_paypal_express_get_checkout() {
		if ( isset( $_GET['type'] ) && $_GET['type'] === 'paypal-express-get-checkout' ) {
			return true;
		}

		return false;
	}

	/**
	 * @return array
	 */
	private function process_paypal_express_get_checkout() {
		$gateway = self::find_gateway( PayPalExpress::GATEWAY_ID );
		if ( $gateway ) {
			$workorderid = self::get_session_value( PayPalExpress::SESSION_KEY_WORKORDERID );

			$gateway->process_get_checkout( $workorderid );
			exit;
		}

		return null;
	}

	/**
	 * @return bool
	 */
	private function is_amazonpay() {
		if ( isset( $_GET['type'] ) && $_GET['type'] === 'amazonpay' ) {
			return true;
		}

		return false;
	}

	/**
	 * @return array
	 */
	private function process_amazonpay() {
		$action = isset( $_GET['a'] ) ? $_GET['a'] : '';
		if ( stripos( $action, 'express' ) !== false ) {
			$gateway = self::find_gateway( AmazonPayExpress::GATEWAY_ID );
		} else {
			$gateway = self::find_gateway( AmazonPay::GATEWAY_ID );
		}
		if ( $gateway ) {
			switch ( $action ) {
				case 'blocks-create-session':
					header( 'Content-Type: application/json' );
					echo json_encode( $gateway->process_blocks_create_session() );
					exit;
				case 'blocks-express-create-session':
					header( 'Content-Type: application/json' );
					echo json_encode( $gateway->process_blocks_express_create_session() );
					exit;
				case 'blocks-success':
					// Handle successful return from Amazon for Blocks checkout
					$workorderid = self::get_session_value( AmazonPayBase::SESSION_KEY_WORKORDERID );
					$gateway->process_blocks_get_checkout( $workorderid );
					exit;
				case 'blocks-back':
				case 'blocks-error':
					// Handle cancellation or error from Amazon for Blocks checkout
					wp_redirect( wc_get_checkout_url() );
					exit;
				case 'express-get-checkout':
					$workorderid = self::get_session_value( AmazonPayBase::SESSION_KEY_WORKORDERID );
					$gateway->process_get_checkout( $workorderid );
					exit;
				case 'express-back':
				case 'express-error':
					wp_redirect( wc_get_cart_url() );
					exit;
				case 'button':
					$order_id = self::get_session_value( AmazonPayBase::SESSION_KEY_ORDER_ID );
					self::delete_session_value( AmazonPayBase::SESSION_KEY_ORDER_ID );
					$gateway->process_button( $order_id );
					exit;
				case 'success':
					self::delete_session_value( AmazonPayBase::SESSION_KEY_ORDER_ID );

					$order_id = (int) $_GET['oid'];
					$order    = new \WC_Order( $order_id );
					if ( ! self::verify_success_token( $order ) ) {
						self::redirect_after_invalid_success_token( $order, $gateway );
					}
					if ( $order->get_status() === 'pending' ) {
						$gateway->process_success( $order_id );
					}

					wp_redirect( wc_get_checkout_url() );
					exit;
				case 'back':
				case 'error':
					wp_redirect( wc_get_checkout_url() );
					exit;
			}

		}

		return null;
	}

	/**
	 * @return bool
	 */
	private function is_paypalv2() {
		if ( isset( $_GET['type'] ) && $_GET['type'] === 'paypalv2' ) {
			return true;
		}

		return false;
	}

	/**
	 * @return array
	 */
	private function process_paypalv2() {
		$action = isset( $_GET['a'] ) ? $_GET['a'] : '';
		if ( stripos( $action, 'express' ) === 0 ) {
			$gateway = self::find_gateway( PayPalV2Express::GATEWAY_ID );
		} else {
			$gateway = self::find_gateway( PayPalV2::GATEWAY_ID );
		}
		if ( $gateway ) {
			switch ( $action ) {
				case 'express-back':
				case 'express-error':
					wp_redirect( wc_get_cart_url() );
					exit;
				case 'express-set-checkout':
					$gateway->process_set_checkout_session();
					exit;
				case 'express-get-checkout':
					$workorderid = self::get_session_value( PayPalV2Base::SESSION_KEY_WORKORDERID );
					$gateway->process_get_checkout( $workorderid );
					exit;
				case 'express-success':
					$order_id = (int) $_GET['oid'];
					$order    = new \WC_Order( $order_id );
					if ( ! self::verify_success_token( $order ) ) {
						self::redirect_after_invalid_success_token( $order, $gateway );
					}
					if ( $order->get_status() === 'pending' ) {
						$gateway->process_success( $order_id );
					}
					// Always redirect to thank-you page, even if order was already
					// processed by PAYONE callback (race condition)
					wp_redirect( $gateway->get_return_url( $order ) );
					exit;
				case 'success':
					self::delete_session_value( PayPalV2Base::SESSION_KEY_ORDER_ID );

					$order_id = (int) $_GET['oid'];
					$order    = new \WC_Order( $order_id );
					if ( ! self::verify_success_token( $order ) ) {
						self::redirect_after_invalid_success_token( $order, $gateway );
					}
					if ( $order->get_status() === 'pending' ) {
						$gateway->process_success( $order_id );
					}

					wp_redirect( $gateway->get_return_url( $order ) );
					exit;
				case 'back':
				case 'error':
					wp_redirect( wc_get_checkout_url() );
					exit;
			}

		}

		return null;
	}

	/**
	 * @return bool
	 */
	private function is_ratepay_calculate_callback() {
		if ( isset( $_GET['type'] ) && $_GET['type'] === 'ajax-ratepay-calculate' ) {
			return true;
		}

		return false;
	}

	/**
	 * @return array
	 */
	private function process_ratepay_calculate() {
		$gateway = self::find_gateway( RatepayInstallments::GATEWAY_ID );
		if ( $gateway ) {
			return $gateway->process_calculate( $_POST );
		}

		return null;
	}

	/**
	 * @param \WC_Order $order
	 *
	 * @return null|GatewayBase
	 */
	public static function get_gateway_for_order( \WC_Order $order ) {
		// @todo Was tun, wenn es das Gateway nicht gibt?
		return self::find_gateway( $order->get_payment_method() );
	}

	public static function get_session_value( $key, $default = null ) {
		$session = WC()->session;

		if ( $session ) {
			return $session->get( $key, $default );
		}

		return $default;
	}

	public static function set_session_value( $key, $value ) {
		$session = WC()->session;

		if ( $session ) {
			$session->set( $key, $value );
		}
	}

	public static function delete_session_value( $key ) {
		self::set_session_value( $key, null );
	}

	public function add_javascript() {
		if ( is_checkout() ) {
			include PAYONE_VIEW_PATH . '/gateway/common/checkout.js.php';
		} elseif ( is_cart() ) {
			include PAYONE_VIEW_PATH . '/gateway/common/cart.js.php';
		}
	}

	public function enque_javascript() {
		if ( is_checkout() ) {
			wp_enqueue_script( 'payone_hosted', 'https://secure.pay1.de/client-api/js/v1/payone_hosted_min.js' );
		}
	}

	public function add_stylesheet() {
		if ( is_checkout() ) {
			echo "\n<style>\n";
			include PAYONE_VIEW_PATH . '/gateway/common/checkout.css';
			echo "\n</style>\n";
		}
	}

	public function add_content_to_thankyou_page( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( $order ) {
			$gateway = self::get_gateway_for_order( $order );
			if ( $gateway instanceof GatewayBase ) {
				$gateway->add_content_to_thankyou_page( $order );
			}
		}
	}

	/**
	 * @param array $item_data
	 *
	 * @return float
	 */
	public static function get_tax_rate_for_item_data( $item_data ) {
		return self::get_tax_rate_for_total( $item_data['total'], $item_data['total_tax'] );
	}

	public static function get_tax_rate_for_total( $total, $tax ) {
		if ( $tax == 0 ) {
			return 0.0;
		}

		$all_tax_classes   = \WC_Tax::get_tax_classes();
		$all_tax_classes[] = '';
		$all_tax_rates     = [];
		foreach ( $all_tax_classes as $tax_class ) {
			$all_tax_rates[] = \WC_Tax::get_rates_for_tax_class( $tax_class );
		}

		$calculated_tax_rate = ( int ) ( 100 * round( 100 * $tax / $total, 0 ) );

		foreach ( $all_tax_rates as $tax_rates ) {
			foreach ( $tax_rates as $tax_rate ) {
				$the_tax_rate = ( int ) round( 100 * $tax_rate->tax_rate, 0 );
				if ( $the_tax_rate === $calculated_tax_rate ) {
					return $tax_rate->tax_rate;
				}
			}
		}

		return 0.0;
	}

	public static function sanitize_reference( $reference ) {
		$sanitized = preg_replace( '/[^A-Za-z0-9-\.\/_\-]+/', '-', $reference );
		$sanitized = preg_replace( '~-+~', '-', $sanitized );
		$sanitized = trim( $sanitized, '-' );

		return $sanitized;
	}

	/**
	 * @param string $gateway_id
	 *
	 * @return null|GatewayBase
	 */
	public static function find_gateway( $gateway_id ) {
		$payment_gateways = WC()->payment_gateways->payment_gateways();
		foreach ( $payment_gateways as $payment_gateway_id => $payment_gateway ) {
			if ( $gateway_id === $payment_gateway_id ) {
				return $payment_gateway;
			}
		}

		return null;
	}
}
