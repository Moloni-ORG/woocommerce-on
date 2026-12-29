=== Moloni ON ===
Contributors: molonidevteam
Requires Plugins: woocommerce
Tags: invoicing, orders
Stable tag: 4.0.20
Tested up to: 7.0
WC tested up to: 10.7.0
Requires PHP: 7.2
Requires at least: 5.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
GitHub: https://github.com/Moloni-ORG/woocommerce-on

Moloni ON is a 100% online management and billing software, modular and scalable, designed to adapt to the pace of each business.

== Description ==

Moloni ON is a 100% online management and billing software, modular and scalable, designed to adapt to the pace of each business.
With an intuitive interface, it allows you to issue documents, manage customers, and automate processes in a personalized way, subscribing only to the tools you need.

Certified under no. 3075 by the Tax Authority, it ensures full legal compliance and maximum security in the cloud.

== With our integration, your business benefits from:  ==
* **Full synchronization**: Products and stock always up to date across both platforms.
* **Smart invoicing**: Automatic issuance and sending of various types of documents to customers.
* **Centralised management**: Access to documents and warehouse control without leaving WordPress.
* **Data automation**: Automatic creation of customers and products.
* **Specialised support**: Support provided directly by Moloni’s Customer Support team.

== Frequently Asked Questions ==

= Is there a paid version of the plugin? =
No. The plugin was developed and is made available completely free.

= How much will I have to pay for support? =
Like the Moloni software, all support is completely free and provided entirely by our Moloni Customer Support team.

= Documents are being issued without a taxpayer number =
By default, WooCommerce does not have a taxpayer/VAT field. Usually, you add another plugin that provides a taxpayer/VAT number field for the customer.

These plugins create a `custom_field` associated with the customer's billing address, such as `_billing_vat`.

Once you have such a plugin installed, select in the Moloni On plugin settings which `custom_field` corresponds to the customer's taxpayer/VAT number.

== Installation ==

This plugin can be installed via FTP or using the WordPress plugin installer.

== Screenshots ==

1. Main page where you can issue your pending order documents
2. Plugin settings page
3. Plugin automations page
4. Synchronization and query tools

== Upgrade Notice ==
= 4.0.00 =
Released plugin version 4.0.00.

== Changelog ==
= 4.0.20 =
* Fix document failures that left no error in the plugin logs: critical errors are now logged with the order number, and large error details no longer prevent the log from being saved.
* Fix a critical error when the order has a deleted variation, when there is no exchange rate for the order's currency, or when a fee has tax but no amount.
* The tax rate of order fees is now calculated from the fee total, so fees edited in the order get the correct rate.
* Fix the warning email for automatic documents, which was never sent. Stores with an alert email now also receive one on critical errors.

= 4.0.19 =
* Fix documents and products failing for variable products whose attribute values have no latin characters (such as Arabic, Russian or Chinese).
* Attribute values created by hand in Moloni ON are now also matched by name.

= 4.0.18 =
* Fix a critical error in the WordPress admin when the Moloni ON API is unavailable or returns an invalid response. The plugin now reports it as a regular API error.

= 4.0.17 =
* Name the payment method in Moloni ON after the WooCommerce payment gateway, so gateways that add details to the order's payment title (such as PayPal with the buyer's email) no longer create a new payment method for every buyer.
* New filter added: moloni_on_after_order_payment_setName.
* Fix duplicate payment methods being created in Moloni ON when several orders were completed at once (bulk status change), which could fill the account up to its payment method limit.

= 4.0.16 =
* Fix the Bill of Lading for orders with services, shipping or fees: it now only carries the goods, so it is no longer rejected and the main document is issued again. Orders with only services skip the Bill of Lading.
* Fix the Bill of Lading for orders in a foreign currency, which stayed as a draft and blocked the main document.

= 4.0.15 =
* Connect the store to Moloni ON by logging in, without creating an API client or copying keys. Stores already connected stay connected. New connections require HTTPS.
* Fix automatic documents failing for shops whose Invoice-Receipt setting was saved by versions 3.0.23 to 4.0.04. When the document type is unknown, the log now names it instead of showing an unrelated request.

= 4.0.14 =
* Install a single Moloni ON Product webhook instead of one per operation, so the plugin uses fewer webhooks from the plan's quota. Existing shops switch to it the next time they save the automation settings or reinstall the webhooks.

= 4.0.13 =
* Create the shipping and fee products with a fixed name, so they no longer keep the first order's shipping method or fee name forever.

= 4.0.12 =
* Skip product creation when the Moloni ON plan's product limit is reached, instead of failing the sync.

= 4.0.11 =
* Fix product sync failing for products that already have documents associated.

= 4.0.09 =
* Use company fiscal zone for document.

= 4.0.08 =
* Fix 0% tax issue.

= 4.0.07 =
* Remove PSR/log dependency.

= 4.0.06 =
* Fixed a bug when creating a new tax, where the correct tax ID was not being fetched.

= 4.0.05 =
* Tested compatibility with WooCommerce 10.7.0 and WordPress 7.0.
* New filter added to allow changing the document type when issuing documents from the order page.

= 4.0.04 =
* New filter added.
* Fix in customer search.

= 4.0.03 =
* Fix price decimal length issue.

= 4.0.00 =
* Public release of the plugin.
