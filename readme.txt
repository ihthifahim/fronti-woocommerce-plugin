=== Fronti for WooCommerce ===
Contributors: fronti
Tags: woocommerce, analytics, insights, ecommerce, conversion
Requires at least: 6.5
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

See how shoppers find and move through your WooCommerce store, in Fronti Insights.

== Description ==

Fronti for WooCommerce sends your store's visits to Fronti Insights: page views, product and category views, searches, carts, checkouts and purchases. In Fronti you see who's on your store right now, where visits come from, and which products and campaigns lead to sales.

* Connects with the store ID and store key from Fronti. Nothing is recorded until it connects.
* No names, emails or addresses are sent: only product ids, amounts and the pages visited.
* Follows the WP Consent API: with a cookie banner that supports it, tracking waits for shoppers to accept statistics cookies.
* Leaves out your own visits: logged-in shop managers and admins aren't recorded, unless you choose to.
* Works with the cart and checkout blocks and with WooCommerce's order tables (HPOS).

= External service =

This plugin sends data to Fronti, a service run by Fronti:

* When you connect, and once a day after, it sends the store ID, store key, your store's address and the plugin's version to `https://admin.fronti.io/api`, to check the details and to learn where to send visits.
* On your store's pages it loads Fronti's tracking script from `https://collect.fronti.io/f.js`, which sends each shopper's page views and cart and checkout steps there, with a random visitor id kept in their browser. It sends no names, emails or addresses.
* To check for updates it asks GitHub for the plugin's latest release (`api.github.com`).

You need a Fronti account with Insights to use it. See https://fronti.io for Fronti's terms and privacy policy.

== Installation ==

1. In Fronti, go to Insights, then Storefront tracking, and set up your store. Copy the store ID, and make a store key.
2. In WordPress, go to Plugins, then Add New Plugin, then Upload Plugin, and upload `fronti-tracking.zip`. Install and activate it.
3. Go to WooCommerce, then Settings, then Integration, then Fronti. Paste the store ID and store key, and choose Connect.

Visits show in Fronti within a minute.

== Frequently Asked Questions ==

= I lost my store key =

Fronti only shows a store key once. Make a new one in Fronti (Insights, then Storefront tracking), then paste it into the plugin and choose Save changes. The old key stops working straight away.

= Why don't I see my own visits? =

Logged-in shop managers and admins aren't recorded, so your own testing stays out of your reports. Turn on "Shop staff" in the plugin's settings to include them, or test in a private window.

= What happens if Fronti can't be reached? =

Your store works as normal. The plugin checks its details with Fronti once a day; if Fronti can't be reached, tracking carries on. If the key no longer works (a new one was made, or the store was removed in Fronti), tracking stops and a notice in WordPress says why.

== Changelog ==

= 1.0.0 =
* First release: connect with a store ID and store key, page and cart tracking, add-to-cart recorded on the server for forms and the cart and checkout blocks, WP Consent API support, updates from GitHub releases.
