import {__} from '@wordpress/i18n';
import {createElement, useEffect, useRef, useState} from '@wordpress/element';
import {dispatch, select} from '@wordpress/data';
import getPaymentMethodConfig from '../../services/getPaymentMethodConfig';

let sdkPromise = null;

/** Loads Apple's SDK once (ApplePaySession also in Chrome and Firefox). Safari has it built in. */
function loadSdk(url) {
    if (!sdkPromise) {
        sdkPromise = typeof window.ApplePaySession !== 'undefined'
            ? Promise.resolve()
            : new Promise((resolve) => {
                const script = document.createElement('script');
                script.src = url;
                script.crossOrigin = 'anonymous';
                // Without the SDK applePayAvailable() is false, so a failed load also resolves.
                script.onload = resolve;
                script.onerror = resolve;
                document.body.appendChild(script);
            });
    }
    return sdkPromise;
}

const PLACE_ORDER_BUTTON_SELECTOR = '.wc-block-components-checkout-place-order-button';

function applePayAvailable() {
    try {
        return Boolean(window.ApplePaySession && window.ApplePaySession.canMakePayments());
    } catch (e) {
        return false;
    }
}

/** PAYONE requests the merchant session from Apple (mass enablement), so the validation URL is not needed. */
function merchantSession(config) {
    return fetch(config.sessionUrl, {
        method: 'POST',
        credentials: 'same-origin',
        body: new URLSearchParams({nonce: config.nonce}),
    })
        .then((response) => response.json())
        .then((result) => {
            if (!result || !result.success) {
                throw new Error('Apple Pay merchant validation failed');
            }
            return result.data;
        });
}

/**
 * Apple Pay (mass enablement): the Apple Pay button replaces the place order button. The click
 * opens the Apple Pay window directly (Apple requires a user gesture); PAYONE creates the merchant
 * session. After the customer confirmed, the token goes to the order as paymentMethodData.
 */
const PayoneApplePay = ({
    eventRegistration,
    emitResponse,
    onSubmit,
}) => {
    const {applePayConfig: config} = wc.wcSettings.getSetting('payone_data');
    const {onPaymentSetup} = eventRegistration;
    const {responseTypes} = emitResponse;

    const [available, setAvailable] = useState(false);
    const [errorMessage, setErrorMessage] = useState(null);
    const [token, setToken] = useState(null);
    const tokenRef = useRef(null);

    const togglePlaceOrderButton = (show) => {
        const placeOrderButton = document.querySelector(PLACE_ORDER_BUTTON_SELECTOR);
        if (placeOrderButton) {
            placeOrderButton.style.display = show ? '' : 'none';
        }
    };

    useEffect(() => {
        loadSdk(config.sdkUrl).then(() => {
            const usable = applePayAvailable();
            setAvailable(usable);
            if (!usable) {
                setErrorMessage(config.i18n.unavailable);
            }
            togglePlaceOrderButton(!usable);
        });

        return () => togglePlaceOrderButton(true);
    }, []);

    const handleClick = () => {
        setErrorMessage(null);

        // Do not open the Apple Pay window while the checkout form shows errors.
        const validation = select('wc/store/validation');
        if (validation && validation.hasValidationErrors && validation.hasValidationErrors()) {
            dispatch('wc/store/validation').showAllValidationErrors();
            return;
        }

        const {CART_STORE_KEY} = wc.wcBlocksData;
        const cartTotals = select(CART_STORE_KEY).getCartTotals();
        const minorUnit = cartTotals.currency_minor_unit !== undefined ? cartTotals.currency_minor_unit : 2;
        const amount = (parseInt(cartTotals.total_price, 10) / Math.pow(10, minorUnit)).toFixed(minorUnit);

        let session;
        try {
            session = new window.ApplePaySession(3, {
                countryCode: config.countryCode,
                currencyCode: cartTotals.currency_code,
                supportedNetworks: config.networks,
                merchantCapabilities: ['supports3DS'],
                total: {label: config.displayName, amount},
            });
        } catch (e) {
            setErrorMessage(config.i18n.cancelled);
            return;
        }

        session.onvalidatemerchant = (event) => {
            merchantSession(config)
                .then((merchant) => session.completeMerchantValidation(merchant))
                .catch(() => {
                    try {
                        session.abort();
                    } catch (e) {
                        // already closed
                    }
                    setErrorMessage(config.i18n.cancelled);
                });
        };
        session.onpaymentauthorized = (event) => {
            const paymentToken = event.payment.token;
            const encoded = btoa(JSON.stringify({
                paymentData: paymentToken.paymentData,
                paymentMethod: {network: (paymentToken.paymentMethod && paymentToken.paymentMethod.network) || ''},
            }));
            session.completePayment(window.ApplePaySession.STATUS_SUCCESS);
            tokenRef.current = encoded;
            setToken(encoded);
        };
        session.oncancel = () => setErrorMessage(config.i18n.cancelled);
        session.begin();
    };

    // Provide the token on payment setup and submit once Apple Pay is done.
    useEffect(() => {
        const unsubscribe = onPaymentSetup(() => {
            const current = tokenRef.current;
            tokenRef.current = null;
            if (!current) {
                return {
                    type: responseTypes.ERROR,
                    message: config.i18n.cancelled,
                };
            }

            return {
                type: responseTypes.SUCCESS,
                meta: {
                    paymentMethodData: {
                        payone_applepay_token: current,
                    },
                },
            };
        });

        if (token) {
            setToken(null);
            onSubmit();
        }

        return unsubscribe;
    }, [onPaymentSetup, token]);

    return (
        <div>
            {errorMessage ? <div className="wc-block-components-notice-banner is-error" role="alert">{errorMessage}</div> : null}
            {available ? createElement('apple-pay-button', {
                buttonstyle: 'black',
                type: 'buy',
                locale: document.documentElement.lang || 'en-US',
                role: 'button',
                'aria-label': config.i18n.button,
                onClick: handleClick,
                style: {
                    '--apple-pay-button-width': '100%',
                    '--apple-pay-button-height': '48px',
                    '--apple-pay-button-border-radius': '4px',
                    display: 'block',
                    width: '100%',
                },
            }) : null}
        </div>
    );
};

export default getPaymentMethodConfig(
    'payone_applepay',
    __('PAYONE Apple Pay', 'payone-woocommerce-3'),
    null,
    <PayoneApplePay />,
    {
        // Only offer Apple Pay where the browser supports it (Safari, or Chrome/Firefox with Apple's SDK).
        canMakePayment: () => {
            const {applePayConfig} = wc.wcSettings.getSetting('payone_data');
            if (!applePayConfig) {
                return false;
            }
            return loadSdk(applePayConfig.sdkUrl).then(applePayAvailable).catch(() => false);
        },
    },
);
