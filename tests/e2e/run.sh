#!/usr/bin/env bash
# End to end, on a real WordPress with the real WooCommerce (wp-env, Docker). Fronti's API is
# stood in for by tests/e2e/fake-fronti.php. Run from the repository: tests/e2e/run.sh
set -uo pipefail
cd "$(dirname "$0")/../.."

URL=http://localhost:8888
KEY_GOOD="frsk_good$(printf 'k%.0s' {1..40})"
JAR=$(mktemp -d)
failures=0

wp() { npx -y @wordpress/env run cli wp "$@" 2>/dev/null; }
pass() { echo "  ok   $1"; }
fail() { echo "  FAIL $1"; failures=$((failures + 1)); }
contains() { if grep -qF -- "$2" <<<"$1"; then pass "$3"; else fail "$3 (expected to find: $2)"; fi; }
lacks() { if grep -qF -- "$2" <<<"$1"; then fail "$3 (did not expect: $2)"; else pass "$3"; fi; }
page() { curl -sL -b "$JAR/${2:-shopper}" -c "$JAR/${2:-shopper}" "$1"; }

echo "Setting up the store"
wp rewrite structure '/%postname%/' --hard >/dev/null
wp option update woocommerce_coming_soon no >/dev/null
wp option update woocommerce_store_pages_only no >/dev/null
PRODUCT=$(wp eval '$p = new WC_Product_Simple(); $p->set_name( "E2E Tee" ); $p->set_regular_price( "25" ); $p->set_status( "publish" ); echo "id:" . $p->save();' | grep -Eo 'id:[0-9]+' | cut -d: -f2)
PRODUCT_URL=$(wp post url "$PRODUCT" | tr -d '\r')
BASENAME=$(wp eval 'echo plugin_basename( FRONTI_TRACKING_FILE );' | tr -d '\r')
echo "  product $PRODUCT at $PRODUCT_URL; plugin $BASENAME"

echo "Not connected yet"
home=$(page "$URL/")
lacks "$home" "f.js" "no tracker before connecting"

echo "Connecting"
out=$(wp eval '$r = Fronti_Tracking_Connection::connect( "1001", "frsk_bad" ); echo is_wp_error( $r ) ? "error: " . $r->get_error_message() : "connected";')
contains "$out" "error: The store ID or store key" "wrong key is refused with Fronti's message"
out=$(wp eval '$r = Fronti_Tracking_Connection::connect( "1001", "'"$KEY_GOOD"'" ); echo is_wp_error( $r ) ? "error: " . $r->get_error_message() : "connected";')
contains "$out" "connected" "right details connect"
sent=$(wp option get fronti_e2e_last_request --format=json)
contains "$sent" '"site_url":"http:\/\/localhost:8888\/"' "sends the store's address"
contains "$sent" '"plugin_version":"1.0.0"' "sends the plugin's version"
cron=$(wp cron event list --fields=hook --format=csv)
contains "$cron" "fronti_tracking_daily_check" "daily check scheduled"

echo "Pages"
home=$(page "$URL/")
contains "$home" 'src="https://collect.fronti.test/f.js" data-key="fr_e2etestsitekey123456"' "tracker on the home page"
contains "$home" '"cart_events":"server"' "tells the tracker adds come from the server"
product=$(page "$PRODUCT_URL")
contains "$product" '"type":"product","product_id":"'"$PRODUCT"'"' "product page described"

echo "Add to cart from the product page form"
added_now=$(curl -sL -b "$JAR/form" -c "$JAR/form" --data "add-to-cart=$PRODUCT&quantity=2" "$PRODUCT_URL")
added_next=$(page "$URL/" form)
both="$added_now$added_next"
count=$(grep -o '"added":\[' <<<"$both" | wc -l)
[ "$count" -eq 1 ] && pass "form add listed once" || fail "form add listed $count times"
contains "$both" '"product_id":"'"$PRODUCT"'","variant_id":"","quantity":2,"value":"50.00"' "form add has the product, quantity and value"
lacks "$(page "$URL/" form)" '"added":' "not listed again"

echo "Add to cart with Ajax (the browser reports it)"
curl -s -b "$JAR/ajax" -c "$JAR/ajax" -X POST --data "product_id=$PRODUCT&quantity=1" "$URL/?wc-ajax=add_to_cart" >/dev/null
lacks "$(page "$URL/" ajax)" '"added":' "Ajax add not listed by the server"

echo "Add to cart through the Store API (cart and checkout blocks)"
nonce=$(curl -s -D - -o /dev/null -b "$JAR/blocks" -c "$JAR/blocks" "$URL/wp-json/wc/store/v1/cart" | tr -d '\r' | awk -F': ' 'tolower($1)=="nonce"{print $2}')
code=$(curl -s -o /dev/null -w '%{http_code}' -b "$JAR/blocks" -c "$JAR/blocks" -H "Nonce: $nonce" -H 'content-type: application/json' \
  -X POST --data "{\"id\":$PRODUCT,\"quantity\":3}" "$URL/wp-json/wc/store/v1/cart/add-item")
[ "$code" = "201" ] && pass "Store API add accepted" || fail "Store API add answered $code"
contains "$(page "$URL/" blocks)" '"quantity":3' "Store API add listed on the next page"

echo "Shop staff"
curl -s -c "$JAR/admin" -b "$JAR/admin" "$URL/wp-login.php" >/dev/null
curl -s -c "$JAR/admin" -b "$JAR/admin" -X POST --data "log=admin&pwd=password&testcookie=1&redirect_to=$URL/wp-admin/" "$URL/wp-login.php" -o /dev/null
lacks "$(page "$URL/" admin)" "f.js" "logged-in admin not tracked"
settings=$(page "$URL/wp-admin/admin.php?page=wc-settings&tab=integration&section=fronti" admin)
contains "$settings" "Connected" "settings page shows connected"
contains "$settings" "E2E Shop" "settings page names the business"
lacks "$settings" "$KEY_GOOD" "settings page never shows the key"

echo "Daily check after a new key was made in Fronti"
wp option update fronti_e2e_refuse 1 >/dev/null
wp eval 'Fronti_Tracking_Connection::daily_check();' >/dev/null
lacks "$(page "$URL/")" "f.js" "tracking stops when Fronti refuses"
notice=$(page "$URL/wp-admin/plugins.php" admin)
contains "$notice" "Fronti stopped recording visits" "admin notice says why"
wp option delete fronti_e2e_refuse >/dev/null

echo "Disconnecting"
wp eval 'Fronti_Tracking_Connection::connect( "1001", "'"$KEY_GOOD"'" ); Fronti_Tracking_Connection::disconnect();' >/dev/null
sent=$(wp option get fronti_e2e_last_request --format=json)
contains "$sent" "woocommerce\/disconnect" "tells Fronti"
stored=$(wp option get fronti_tracking --format=json)
lacks "$stored" "$KEY_GOOD" "forgets the key"
lacks "$(page "$URL/")" "f.js" "no tracker after disconnecting"

echo "Updates from GitHub releases"
wp eval 'set_site_transient( "fronti_tracking_release", array( "version" => "9.9.9", "package" => "https://example.test/fronti-tracking.zip", "url" => "https://example.test", "notes" => "", "published" => "" ), 600 );' >/dev/null
update=$(wp eval 'echo wp_json_encode( apply_filters( "update_plugins_github.com", false, array(), "'"$BASENAME"'" ) );')
contains "$update" '"version":"9.9.9"' "offers a newer release"
contains "$update" '"package":"https:\/\/example.test\/fronti-tracking.zip"' "with its zip"

echo
if [ "$failures" -gt 0 ]; then echo "$failures failed"; exit 1; fi
echo "All passed"
