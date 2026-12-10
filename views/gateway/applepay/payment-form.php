<?php
/** @var \Payone\Gateway\ApplePay $this */
/** @var array $config */
?>
<p>
	<?php echo nl2br( esc_html( $this->get_option( 'description' ) ) ); ?>
</p>
<input type="hidden" id="payone_applepay_token" name="payone_applepay_token" value="">
<div id="payone-applepay-error" class="woocommerce-error" role="alert" style="display:none;"></div>
<div id="payone-applepay-button-container" style="display:none;">
	<apple-pay-button buttonstyle="black" type="buy" locale="<?php echo esc_attr( str_replace( '_', '-', get_locale() ) ); ?>"
		role="button" aria-label="<?php echo esc_attr( $config['i18n']['button'] ); ?>"
		style="--apple-pay-button-width: 100%; --apple-pay-button-height: 48px; --apple-pay-button-border-radius: 4px; display: block; width: 100%;"></apple-pay-button>
</div>
<script>
(function() {
    const config = <?php echo wp_json_encode( $config ); ?>;
    const gatewayId = '<?php echo esc_js( \Payone\Gateway\ApplePay::GATEWAY_ID ); ?>';

    window.payone_apple_pay_finished = false;

    function available() {
        try {
            return Boolean(window.ApplePaySession && window.ApplePaySession.canMakePayments());
        } catch (e) {
            return false;
        }
    }

    function showError(message) {
        jQuery('#payone-applepay-error').text(message).show();
    }

    function toggleButtons() {
        const isApplePay = jQuery('input[name=payment_method]:checked').val() === gatewayId;
        const container = jQuery('#payone-applepay-button-container');
        const placeOrderButton = jQuery('#place_order');
        const usable = isApplePay && available();

        if (isApplePay && !available()) {
            showError(config.i18n.unavailable);
        }
        if (usable && container.length && placeOrderButton.length) {
            placeOrderButton.after(container);
        }

        placeOrderButton.toggle(!usable);
        container.toggle(usable);
    }

    // PAYONE requests the merchant session from Apple (mass enablement), so the validation URL is not needed.
    function merchantSession() {
        return jQuery.post(config.sessionUrl, {nonce: config.nonce})
            .then(function (result) {
                if (!result || !result.success) {
                    throw new Error('Apple Pay merchant validation failed');
                }
                return result.data;
            });
    }

    /**
     * Opens the Apple Pay window. Must run directly in the click (user gesture), so the amount
     * comes from the hidden field rendered with the payment fields instead of an AJAX request.
     */
    function onButtonClicked() {
        jQuery('#payone-applepay-error').hide();
        if (!available()) {
            showError(config.i18n.unavailable);
            return;
        }

        const total = jQuery('#payone-applepay-total');
        let session;
        try {
            session = new window.ApplePaySession(3, {
                countryCode: config.countryCode,
                currencyCode: total.data('currency'),
                supportedNetworks: config.networks,
                merchantCapabilities: ['supports3DS'],
                total: {label: config.displayName, amount: String(total.data('amount'))}
            });
        } catch (e) {
            showError(config.i18n.cancelled);
            return;
        }

        session.onvalidatemerchant = function (event) {
            merchantSession()
                .then(function (merchant) {
                    session.completeMerchantValidation(merchant);
                })
                .catch(function () {
                    try { session.abort(); } catch (e) {}
                    showError(config.i18n.cancelled);
                });
        };
        session.onpaymentauthorized = function (event) {
            const token = event.payment.token;
            document.getElementById('payone_applepay_token').value = btoa(JSON.stringify({
                paymentData: token.paymentData,
                paymentMethod: {network: (token.paymentMethod && token.paymentMethod.network) || ''}
            }));
            session.completePayment(window.ApplePaySession.STATUS_SUCCESS);
            window.payone_apple_pay_finished = true;
            jQuery('#place_order').parents('form').submit();
        };
        session.oncancel = function () {
            window.payone_apple_pay_finished = false;
            showError(config.i18n.cancelled);
        };
        session.begin();
    }

    /**
     * Like canMakePayment in the block checkout: once the SDK is loaded, browsers without Apple Pay
     * do not see the payment method at all.
     */
    function hideIfUnavailable() {
        if (!window.payone_applepay_sdk_settled || available()) {
            return;
        }
        const item = jQuery('li.payment_method_' + gatewayId);
        const input = item.find('input[name=payment_method]');
        item.hide();
        if (input.is(':checked')) {
            const other = jQuery('input[name=payment_method]').not(input).first();
            if (other.length) {
                other.prop('checked', true).trigger('click');
            }
        }
    }

    function bindButton() {
        jQuery('#payone-applepay-button-container apple-pay-button').off('click.payone').on('click.payone', onButtonClicked);
        hideIfUnavailable();
        toggleButtons();
    }

    function sdkSettled() {
        window.payone_applepay_sdk_settled = true;
        bindButton();
    }

    if (typeof window.ApplePaySession !== 'undefined') {
        window.payone_applepay_sdk_settled = true;
    } else if (!document.querySelector('script[src="' + config.sdkUrl + '"]')) {
        const script = document.createElement('script');
        script.src = config.sdkUrl;
        script.crossOrigin = 'anonymous';
        // Without the SDK available() is false, so a failed load also settles.
        script.onload = sdkSettled;
        script.onerror = sdkSettled;
        document.head.appendChild(script);
    }
    bindButton();

    // Fallback for checkout_place_order handler in checkout.js.php
    window[`payone_checkout_clicked_${gatewayId}`] = function() {
        if (window.payone_apple_pay_finished === true) {
            return true;
        }
        onButtonClicked();
        return false;
    };

    jQuery('body').off('payment_method_selected.payone_applepay')
        .on('payment_method_selected.payone_applepay', toggleButtons);
    jQuery('body').off('checkout_error.payone_applepay')
        .on('checkout_error.payone_applepay', function () {
            window.payone_apple_pay_finished = false;
            document.getElementById('payone_applepay_token').value = '';
        });
})();
</script>
<?php
// Amount for the Apple Pay window (payment_fields() is rendered again on every checkout update).
$payone_applepay_total = WC()->cart ? (float) WC()->cart->get_total( 'edit' ) : 0.0;
?>
<span id="payone-applepay-total" hidden data-amount="<?php echo esc_attr( number_format( $payone_applepay_total, 2, '.', '' ) ); ?>" data-currency="<?php echo esc_attr( get_woocommerce_currency() ); ?>"></span>
