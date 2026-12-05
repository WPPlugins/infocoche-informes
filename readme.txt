=== Info Coche Informes – Vehicle history reports from DGT data ===
Contributors: infocoche
Tags: dgt, vehicle report, license plate, spain, stripe
Requires at least: 5.8
Tested up to: 7.1
Requires PHP: 7.2
Stable tag: 3.7.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sell Spanish vehicle history reports from DGT data on your site, with your brand: plate form, Stripe payments and PDF delivery by email.

== Description ==

Info Coche lets car dealers, garages and gestorías offer the **official full DGT report** of any vehicle registered in Spain (owners, liens and seizures, ITV inspections with mileage, deregistrations and technical data) from their own WordPress site, without dealing with DGT fees: each report uses one credit of your Info Coche account, fee included.

Info Coche is an independent company, authorised by the DGT to issue these reports. This plugin is made by Info Coche; it is not developed or endorsed by the DGT (Dirección General de Tráfico).

**For your customers**

* A form by plate (block «Informe DGT» or shortcode `[infocoche_informe]`), with your name, logo and colours.
* Card payments on **your own Stripe account**, or requests you charge yourself, or free for your registered users.
* The PDF on screen and by email, sent from your address. Info Coche appears nowhere.
* Optional fields: full name, DNI/NIE (letter checked), phone and invoice details.

**For your team**

* Request reports one by one with live progress, or many at once in the background.
* Requests with search, filters, CSV export and the full history of each one: paid, generated, emailed, downloaded, internal notes and manual status.
* Statistics, low-balance alerts and one-click top up.
* Per-role permissions for your WordPress users.

**Setup in five minutes**

A setup wizard connects your Info Coche account with one click («Connect my Info Coche account», no keys to copy), asks how you will use it, how your customers pay and your brand, and leaves a draft sales page ready to publish.

An Info Coche account with API access is needed. Request it at https://infocoche.net/plugin/request/?lang=EN (we activate a test account the same day) or read more at https://infocoche.net/en/plugin/ (in Spanish: https://infocoche.net/plugin/).

== Installation ==

1. Install and activate the plugin.
2. The setup wizard opens: press «Connect my Info Coche account» and allow access on infocoche.net.
3. Choose how you will use it and how your customers pay. For card payments, create a Stripe restricted key with «Write» on Checkout Sessions, Webhook Endpoints and (optionally) Refunds, paste it and press Connect.
4. Review the draft sales page the wizard creates and publish it, or add the «Informe DGT» block to any page.

== Frequently Asked Questions ==

= Do I need to buy DGT fees? =
No. Info Coche pays and manages the fee. You only need credits in your account.

= Where does the money go? =
To your own Stripe account. Info Coche never touches your customers' payments.

= Where are the PDFs stored? =
In a private folder with a random name inside your uploads. They are deleted after the days you choose (30 by default); the request stays.

= Can I try it without spending credits? =
Yes. Connect a test account: in test mode only the sample plates 0000BBB to 0009BBB work and nothing is charged.

= How do I get support? =
In Settings › Advanced, press «Send diagnostics to Info Coche»: it shows exactly what will be sent (settings, versions and error codes, nothing about your customers) and sends it only if you agree. Or write to info@infocoche.net.

== Screenshots ==

1. Home: alerts you act on with one button, balance, this week and the latest requests.
2. Requesting a report with step-by-step progress: DGT, PDF, email and delivery.
3. Requesting many reports at once, in the background.
4. A request's details: history, internal notes and manual status.
5. Sell on your site: payment method, price, texts, data you ask for and a live preview.
6. The form on your site, with your brand.
7. Usage statistics.
8. Per-role permissions for your team.
9. Setup wizard: connecting your Info Coche account.

== External services ==

This plugin connects to the following services. Nothing is sent until the site owner connects an account.

* **Info Coche API** (api.infocoche.net, and pre-api.infocoche.net for test accounts). Used to check the account and its credits, to request each vehicle report (the plate is sent) and to manage low-balance alerts. Every request carries the site address (header X-IC-SITE) and the plugin version (User-Agent), so the account owner can see which sites use their key and Info Coche can tell old versions to update. Terms: https://infocoche.net/legal/ Privacy: https://infocoche.net/privacy/
* **infocoche.net** (the web account). "Conectar con mi cuenta de Info Coche" opens infocoche.net/connect/ with the site address and name; "Recargar" and "Abrir mis analíticas" open the account with a single-use link.
* **Stripe** (api.stripe.com), only if the owner connects their own Stripe account to charge customers. The plate, the customer email and the price are sent to create the payment page. Terms: https://stripe.com/legal Privacy: https://stripe.com/privacy
* **Error reports to Info Coche** (api.infocoche.net), only if the owner turns on «Report the plugin's errors to Info Coche» (off by default). Only codes the plugin itself defines: which step failed (for example «mail_failed»), its HTTP, SMTP, Stripe or Info Coche error code, the plugin, WordPress and PHP versions and the site address. No error message or other free text is sent, so nothing about customers can be included.
* **Diagnostics to Info Coche** (api.infocoche.net), only when the owner presses «Send diagnostics to Info Coche», reviews the exact content on screen and ticks that they agree. It contains the plugin settings without any key or password, the versions, the site address and the last errors as codes, as above. The log itself is never sent. Sent once per press.
* **Telegram** (api.telegram.org), only if the owner enters their own bot token and chat in Settings › Advanced. Sales, requests and errors of the site are sent to that chat. Terms: https://telegram.org/tos Privacy: https://telegram.org/privacy

== Changelog ==

= 3.7.2 =
* Error reports and diagnostics sent to Info Coche carry only error codes and versions, never messages or log lines. The log stays on your site; you can download it.

= 3.7.1 =
* Nothing is sent to Info Coche until you connect an account: before that the form shows nothing to visitors (and a reminder to administrators), and requests are refused without any call.
* Every piece of HTML the plugin prints is escaped when it is printed.
* All the plugin's names now share the prefix "infocoche" (options, hooks, scripts, classes). Existing sites keep their settings: they are moved to the new names on update. wp-config constants, if you use them, are now INFOCOCHE_SMTP_PASSWORD and INFOCOCHE_INFORMES_DEFAULT_ENV.

= 3.7.0 =
* New name: Info Coche Informes – Vehicle history reports from DGT data.
* Diagnostics: you see exactly what will be sent and agree before sending it; customers' data is replaced by labels, in diagnostics and in error reports.
* The setup wizard no longer changes WordPress' automatic updates unless you tick it.
* Emails sent through your SMTP server no longer leave that configuration on for the site's other emails.
* CSV export: values that a spreadsheet would run as a formula are exported as text.
* Internal names now use a longer prefix (ICInformes_). If you set Stripe constants in wp-config.php, they are now INFOCOCHE_STRIPE_SECRET_KEY and INFOCOCHE_STRIPE_WEBHOOK_SECRET.

= 3.6.5 =
* Connecting your account: choose «Test account» or «Real account» right next to the button. New sites start on the test account, as every new Info Coche account does.

= 3.6.4 =
* Code review fixes: stricter input sanitizing for plates and batch lines, documented nonce checks and database access.

= 3.6.3 =
* infocoche.net links open in the site's language (Spanish or English) and use the new addresses.

= 3.6.2 =
* «I don't have an account» takes you straight to the account request, with your site filled in.

= 3.6.1 =
* Error reports to Info Coche are now opt-in (off by default), asked in the setup wizard.

= 3.6.0 =
* Licensed under the GPL.
* Info Coche can ask for a newer version: notice in the dashboard and one email to the site admin.
* Option to update the plugin automatically, in the setup wizard and in Settings › Advanced.

= 3.5.1 =
* Guide to create a Stripe restricted key with only the permissions the plugin needs, and a check when connecting.

= 3.5.0 =
* Refund a card payment in Stripe from the request.

= 3.4.0 =
* Records when each customer accepted the terms of sale (and the IP), shown in the request and the CSV.
* Internal notes and manual status for each request.
* English source strings with a bundled Spanish translation.

= 3.3.0 =
* Internal notes and manual status changes.

= 3.0.0 =
* New Info Coche admin: home with actionable alerts, background requests with progress, batches, searchable requests with history, statistics, sales page with live preview, tabbed settings, setup wizard, one-click account connection, per-role permissions, Telegram alerts and error reports.

== Credits ==

Icons: Font Awesome Free 5.15.4 (https://fontawesome.com), CC BY 4.0.
