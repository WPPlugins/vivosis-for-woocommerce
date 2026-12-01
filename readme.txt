=== Vivosis for WooCommerce ===
Contributors: vivosis
Tags: woocommerce, invoice, e-invoice, accounting, turkey
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turn WooCommerce orders into Vivosis sales invoices with one click and send them as Turkish e-Invoice (e-Fatura) or e-Archive (e-Arşiv).

== Description ==

Vivosis for WooCommerce connects your store to [Vivosis](https://vivosis.com), a pre-accounting and ERP application for businesses in Turkey.

On the order edit screen the plugin adds a "Vivosis Ön Muhasebe" box. With one click:

* The customer is created as an account (cari) in Vivosis, or matched by tax number / national ID / store customer number so it is never duplicated.
* The order is recorded as a sales invoice with VAT-inclusive prices. Coupon discounts are written as line discounts and shipping as a separate line.
* Products are linked to Vivosis stock cards when the product SKU matches a Vivosis stock code, so stock is decreased.
* Optionally, the invoice is sent immediately as e-Fatura or e-Arşiv (type is decided automatically from the customer's tax status), including the "internet sale" details required in Turkey (web address, payment type, carrier).
* The invoice PDF is downloaded and attached to the order. Only users who can edit orders can open it.
* The same order is never invoiced twice.

The plugin is compatible with WooCommerce High-Performance Order Storage (HPOS).

The plugin's admin screens are in Turkish, as the service is intended for businesses in Turkey.

Setup guide (Turkish): https://dev.vivosis.com/entegrasyonlar/woocommerce

== External services ==

This plugin connects to the Vivosis API, which is required for its core function (creating invoices in your Vivosis account).

* Service: Vivosis API — https://api.vivosis.com (live) and https://sandbox.vivosis.com (test mode, selected in the settings).
* When: only when an administrator clicks "Bağlantıyı Test Et" (test connection) in the settings, or "Vivosis'te Fatura Oluştur" / "e-Fatura / e-Arşiv Gönder" / "PDF'i Getir" on an order. Nothing is sent automatically or on the storefront.
* What is sent: your API credentials (Client ID and Client Secret) to obtain an access token; and, for the selected order, the customer's billing name, company, email, phone, billing address, tax number / national ID and tax office (if present), the order lines (name, quantity, price, VAT rate, discount, SKU), shipping amount, payment method and order date, and the web address and carrier information from the settings.
* What is received: invoice number and status, e-invoice number, and the invoice PDF.

Vivosis Terms of Service (distance sales agreement): https://vivosis.com/mesafeli-satis-sozlesmesi
Vivosis Privacy Notice (KVKK): https://vivosis.com/kvkk

== Installation ==

1. Plugins › Add New › Upload Plugin: choose the zip file, click Install Now, then Activate.
2. In Vivosis, open Settings › API Applications › New Application and enable the scopes: company (read), accounts (read and write), stock (read), invoices (read and write), e-invoice sending. Copy the Client ID and Client Secret.
3. In WordPress go to WooCommerce › Vivosis, paste the Client ID and Client Secret, click "Bağlantıyı Test Et", set Status to "Aktif" and save.
4. Open an order and use the "Vivosis Ön Muhasebe" box in the sidebar.

== Frequently Asked Questions ==

= Do I need a Vivosis account? =

Yes. You can start a free trial at https://vivosis.com/ucretsiz-deneme. The API and this plugin are free; e-invoice sending uses your Vivosis credits.

= Where is the customer's tax number read from? =

From the checkout field you set in the plugin settings (meta key, for example billing_vergi_no). If left empty, common field names are tried automatically.

= Can I test without creating real invoices? =

Yes. Create a test application in Vivosis and choose "Test (sandbox.vivosis.com)" as the environment. Test invoices are not official and do not use credits.

== Screenshots ==

1. Settings page (WooCommerce › Vivosis): API connection, invoice and e-Archive internet sale options.
2. Vivosis box on the order screen: create the invoice in Vivosis with one click.
3. After the invoice is created: invoice number, e-Archive number and status, and the invoice PDF.

== Changelog ==

= 1.0.1 =
* Plugin directory compliance: escaped output, enqueued scripts, WP_Filesystem, English readme, new slug.

= 1.0.0 =
* First release.
