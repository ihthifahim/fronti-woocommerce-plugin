# Fronti for WooCommerce

The WordPress plugin that connects a WooCommerce store to [Fronti](https://fronti.io) Insights: visits, product views, carts, checkouts and purchases, with no names, emails or addresses.

**Download:** [fronti-tracking.zip](https://github.com/ihthifahim/fronti-woocommerce-plugin/releases/latest/download/fronti-tracking.zip) (always the latest release).

## Installing

1. In Fronti: **Insights → Storefront tracking**. Set up the store, copy the **store ID** and make a **store key** (shown once).
2. In WordPress: **Plugins → Add New Plugin → Upload Plugin**, upload the zip, then **Activate**.
3. **WooCommerce → Settings → Integration → Fronti**: paste both and choose **Connect**.

The plugin checks the details with Fronti before it records anything, then once a day. Updates appear in WordPress like any other plugin's, from this repository's releases.

## How it works

- `includes/class-fronti-tracking-connection.php`: connects (`POST /api/woocommerce/connect`) and disconnects with the store ID and key, keeps what Fronti answers (the public site key and the tracker's address), and checks again daily. If Fronti refuses the details, tracking stops with a notice; if Fronti can't be reached, tracking carries on.
- `includes/class-fronti-tracking-frontend.php`: on each page, `window.frontiPage` (the kind of page, ids and amounts) and Fronti's script from the tracker. Adds to cart that don't go through WooCommerce's Ajax (product page forms, the cart and checkout blocks) are recorded on the server and listed on the next page, each once. Logged-in shop staff are left out unless the setting is on.
- `includes/class-fronti-tracking-integration.php`: the settings page.
- `includes/class-fronti-tracking-updater.php`: updates from GitHub releases, through the plugin's `Update URI` header.

To test against another Fronti, set `define( 'FRONTI_API_URL', 'http://localhost:4000/api' );` in `wp-config.php`.

## Releasing

1. Bump the version in three places: the `Version:` header and `FRONTI_TRACKING_VERSION` in `fronti-tracking.php`, and `Stable tag` in `readme.txt` (plus a changelog entry).
2. On GitHub: **Actions → Release → Run workflow** (on `main`). Or push a tag: `git tag v1.0.1 && git push origin v1.0.1`.

The release workflow checks the code, builds `fronti-tracking.zip` (`bin/build-zip.sh`) and publishes it as a GitHub release. Stores pick it up within 12 hours.

## Checks

`composer install && composer lint` runs PHP's syntax check and WordPress's coding standards. CI runs both on every push and pull request, on PHP 7.4 and 8.3.

## Licence

GPL-2.0-or-later, like WordPress.
