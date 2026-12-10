=== PAYONE WooCommerce ===
Contributors: PAYONE
Tags: woocommerce, payment
Requires at least: 5.0
Tested up to: 7.1.3
Stable tag: 2.8.0
Requires PHP: 7.4.0
License: MIT
License URI: https://opensource.org/licenses/MIT

This plugin connects your WooCommerce shop to the PAYONE payment API. You can receive payments through Credit Card, Direct Debit and many more.

== Description ==

Accept the most relevant payment methods in your WooCommerce shop with one plugin and one contract: PAYONE, the leading payment provider in Germany and Austria.

= Highlights =

* Works with the WooCommerce cart and checkout blocks as well as with the classic checkout
* Express checkout buttons for PayPal and Amazon Pay directly in the cart
* Credit card form with PAYONE Hosted Tokenization, automatic card type detection and Click to Pay
* SEPA Direct Debit with the mandate shown right in the checkout
* Capture and refund payments from the WooCommerce order screen
* Seamless integration into the checkout, supports simplified PCI DSS conformity in accordance with SAQ A
* Test mode for setting up and testing your shop

= Supported payment methods =

**Cards and wallets**

* Credit Card (Visa, Mastercard, American Express) incl. Click to Pay
* PayPal and PayPal Express
* Amazon Pay and Amazon Pay Express
* Google Pay
* Apple Pay (without own Apple developer account, set up by PAYONE)

**Bank transfer and direct debit**

* SEPA Direct Debit
* Prepayment
* Wero
* iDEAL
* Bancontact
* eps
* Przelewy24

**Invoice and installments**

* Invoice
* Klarna (Invoice, Installments, Pay Now)
* Ratepay (Invoice, Direct Debit, Installments)

**International**

* Alipay

= About PAYONE =

With more than 277,000 customers and 7.65 billion transactions processed a year, PAYONE is the leading payment provider in Germany and Austria. In stationary shops, mobile or online - PAYONE helps merchants and service providers address the challenges of cashless payment. As a full-service payment provider, PAYONE ensures quick, easy and reliable digital payment processes. Even beyond payment, PAYONE develops customised solutions for all industries and company sizes. PAYONE is a joint venture of Worldline and the DSV Group (Deutscher Sparkassenverlag).

For more information visit https://www.payone.com

*To use this extension, a separate account with PAYONE is required. Additional costs incur. To create the account, please contact us through https://www.payone.com/en/contact/request-a-quote/.*

You are very welcome to contribute to this plugin on GitHub: https://github.com/PAYONE-GmbH/woocommerce-3

== Installation ==

1. Upload the plugin files to the `/wp-content/plugins/payone-woocommerce` directory, or install the plugin through the WordPress plugins screen directly.
2. Activate the plugin through the 'Plugins' screen in WordPress
3. Configure using the "PAYONE" Link in the left navigation tab

To successfully configure this plugin, you will need API credentials from PAYONE. Contact us through https://www.payone.com/en/contact/request-a-quote/ to get you set up.

All configuration steps are explained in our documentation that can be found at https://github.com/PAYONE-GmbH/docs.

== Frequently Asked Questions ==

= I need further assistance! =

Our customer service team is there to help. Just call them or drop them a line, you should have received the contact details with your account/test account.

= I have found a bug, what can I do? =

Please report all bugs on our Github repository at https://github.com/PAYONE-GmbH/woocommerce-3.

= I have found a really, really bad bug that shouldn't be publicly disclosed! =

If you have found anything security related, please contact our technical support team, or integrations@payone.com. Please bear in mind that support requests cannot be handled through that email address. We appreciate your cooperation.

== Screenshots ==

1. Credit card form with PAYONE Hosted Tokenization in the checkout block
2. SEPA Direct Debit: the mandate is shown right after entering the IBAN
3. PayPal Express buttons in the cart
4. Payment method settings in the WooCommerce admin

== Changelog ==

= 2.13.0 =

New Features

* new payment method: Apple Pay for the classic and the block checkout, no own Apple developer account needed (PAYONE creates the merchant session; Apple Pay must be activated for your PAYONE account)
* Apple Pay: settings for merchant name, card networks (Visa, Mastercard, American Express, girocard) and the domain verification file

Bugfixes

* PHP 8.4: no more deprecation notice when creating refunds

Maintenance

* updated websocket-driver in the build tools (security alerts, shops are not affected)
* automated checks now run with PHP 7.4 to 8.4
* tested with
Wordpress version: 7.1.3
WooCommerce version: 11.2.1

= 2.12.1 =

Bugfixes

* improved validation of payment return URLs
* improved SEPA mandate handling and download
* changelog is shown on wordpress.org again

Maintenance

* tested with
Wordpress version: 7.1.3
WooCommerce version: 11.2.1

= 2.12.0 =

New Features

* new payment method: Click-to-pay
* credit card: automatic card type detection and modernized form
* SEPA Direct Debit (blocks): the mandate is shown right after entering the IBAN
* modernized admin settings and log pages

Bugfixes

* PayPal Express (v1): button was missing in the cart and checkout blocks
* credit card, SEPA and Klarna (blocks): the order is only placed after the payment check has finished
* Klarna: session start works in shops without taxes
* prepayment: API errors are handled and shown to the customer
* fixed shipping state for JP, TH, CN, MX and IN (error 1369)
* fixed rounding issues with shipping costs and refunds

Maintenance

* removed PAYONE Secured Invoice, Secured Installment and Secured Direct Debit
* tested with
Wordpress version: 7.1.3
WooCommerce version: 11.2.1

= 2.11.0 =

New Features

* new payment method: Google Pay

Maintenance

* tested with
Wordpress version: 6.9.4
WooCommerce version: 10.6.2

= 2.10.0 =

New Features

* new payment method: WERO

Maintenance

*  tested with
Wordpress version: 6.9.3
WooCommerce version: 10.6.0

= 2.9.0 =

New Features

* all payment methods for block support have been updated

Maintenance

* removed deprecated payment methods
* tested with 
Wordpress version: 6.9.1
WooCommerce version: 10.5.2

= 2.8.0 =

New Features
 
* new payment method: PayPal v2
* new payment method: PayPal Express v2

Maintenance
 
* removed iDEAL bankgroups in frontend
* tested with
Wordpress version: 6.7.1
WooCommerce version: 9.6.0
PHP version: 8.3 

= 2.7.0 =

New Features
 
* new payment method: Amazon Pay Express
* new payment method: Amazon Pay  

Maintenance

* mark failed payments
* updated the iDEAL issuer list

 
* tested with 
wordpress version: 6.6
woocommerce version: 9.1.2
php version: 8.1

= 2.6.0 =

New Features
 
* Secured Invoice (BNPL) extension for B2B customers, 
  deviant delivery address allowed

Maintenance
 
* tested with
 
Tested with wordpress version: 6.3.1
woocommerce version: 8.1.1
php version: 8.1.0 

= 2.5.2 =

New Features
 
* New layout for credit card settings
* New payment method: PAYONE Secured Direct Debit
 
Bugfixes
 
* Fix for credit card if no card is selected
* Sanitize id[n]-parameter before transmitting
* Fix for wrong PayPal redirect
* Fix release workflow

Maintenance
 
* Updated iDeal issuer list
* Using WooCommerce sessions
* Hide Klarna installments and Klarna sofort for b2b orders

*  tested with 

wordpress version: 6.2
woocommerce version: 7.6.0
php version: 8.1.0

= 2.4.1 =

Bugfixes

* Fixed problem with PAYONE Credit Card
* Fixed BNPL Token
* Fixed problem with rounding errors in checkout
 
Maintenance
 
* tested with

wordpress version: 6.1.1
woocommerce version: 7.4.0
php version: 8.1.0

= 2.4.0 =

New Features

* New payment method: PAYONE Secured Invoice
* New payment method: PAYONE Secured Installment
* Implement a API test in backend
 
Maintenance
 
* Rename global js variables and functions
* Better error handling for options

tested with

wordpress version: 6.1.1
woocommerce version: 7.4.0
php version: 8.1.0

= 2.3.0 =

New Features

* New payment method: Przelewy24
* New payment method: Trustly
* Removed field for BIC for PAYONE Direct Debit

Bugfixes

* Fixed article list for refunds
* Fixed translations

Maintenance

* Applying wordpress coding styleguide
* Removed subscription (wcs) support
* Removed checkbox for PAYONE Invoice module

tested with
wordpress version: 6.0.2
woocommerce version: 6.9.4
php version: 8.1

= 2.2.0 =

New Features

* New payment method: Ratepay Open Invoice
* New payment method: Ratepay Direct Debit
* New payment method: Ratepay Installments

Bugfixes

* Parameter shipping_state is now transmitted for paydirekt orders
* Fixed custom parameters for credit card settings

Maintenance

* Payment methods no longer enabled by default
* Include landing page in backend

tested with
wordpress version: 6.0.1
woocommerce version: 6.8.0
php version: 8.1.0

= 2.1.0 =

New Features
 
* New payment method: PayPal Express
* New payment method: Bancontact
* New payment method: iDEAL
* Using WC_API for callbacks
  The Transactionstatus URL has to be changed to <SHOPURL>/wc-api/payoneplugin/. 
  The old Transactionstatus URL is temporarily still reachable.
 
Bugfixes
 
* Better generating of unique reference numbers
* TX-Log corrections
 
tested with
wordpress version: 5.9.2
woocommerce version: 6.4.0

= 2.0.3 =

Bugfixes

* payment method logos are now shown correctly in checkout

= 2.0.0 =

New Features

* New payment method: Klarna (pay later, direct debit, slice it)
* New payment method: Alipay
* Payment Logos for every payment method in checkout
* Cardholder field for creditcard
* Experimental Support for WC subscribtions

Bugfixes

* fixed translations
* fixed txstatus handling
* fixed error message handling
* fixed broken plugin header
* fixed credit card settings

Maintenance

* Update names of the payment methods
* Update readme.txt
* PHP8 compatibility
* Rework PAYONE callback URL
* Rework creditcard fields
* Change activation hooks

Tested with:
wordpress version: 5.9.2
woocommerce version: 6.3.1

= 1.7.1 =

Bugfixes

* fixed a bug where not all files of the plugin were uploaded to the wordpress store

= 1.7.0 =

New Features

* New Payment Method: EPS
* B2B Mode for PAYONE safe Invoice

Bugfixes

* way better handling of appointed messages should improve customer feedback after redirect payments
* better rendering of credit card iFrames
* fixed some log errors

Maintenance

* tested with wordpress 5.5 and woocommerce 4.3.2

= 1.6.1 =

Maintenance

* fixed minor bug in CI Pipeline, no alterations to actual plugin code

= 1.6.2 =

Bugfixes

* fixed a bug where creditcard checkouts could break when using Germaized Plugin

Maintenance

* tested with woocommerce 4.0.0 and Wordpress 5.3.2

= 1.6.0 =

New Features

* Use SKU in cart items where possible

Bugfixes

* Credit Card iFrames are now stylable (not just their spans)
* fixed a conflict with the third party amazon pay plugin
* use correct it[n] Parameters
* state and shipping_state only get sent when needed

Maintenance

* tested with Wordpress 5.3.2 and Woocommerce 3.8
* first Release which automatically syncs Github and Wordpress Store Releases

= 1.5.0 =

New Features

* more compatibility when querying order numbers
* New translations for German (informal) and Swiss
* Submit Customer IP and Shipping Data with every payment method

Bugfixes

* Discounts are now calculated correctly

Maintenance

* tested with Woocommerce 3.7
* tested with Wordpress 5.2

## A Word on PSD2

You can configure the plugin for optimized conversion when using Credit Cards and 3-D Secure 2.0. For more info see our Remark on docs.payone.com: https://docs.payone.com/display/public/INT/WooCommerce+Plugin#WooCommercePlugin-EnsuringMaximumConversionWith3DSecure2.0

= 1.4.0 =
* Initial plugin store release
