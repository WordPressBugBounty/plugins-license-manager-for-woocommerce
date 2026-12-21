# Deferred for next release

Mobile App (Android/iOS pairing UI + REST) and WooCommerce **License Manager → Notifications** settings are parked here until the next version ships.

## Contents

| Path | Original location |
|------|-------------------|
| `includes/Api/V2/MobileApp.php` | `includes/Api/V2/MobileApp.php` |
| `includes/Settings/Notifications.php` | `includes/Settings/Notifications.php` |
| `templates/page-mobile-app.php` | `templates/page-mobile-app.php` |
| `src/admin/pages/MobileApp.js` | `src/admin/pages/MobileApp.js` |

## Restore checklist

1. Copy (or move) each file above back to its **Original location** column.
2. Re-enable wiring (search the repo for `deferred-release` / `LMFWC_ENABLE_MOBILE_APP` / comments `DEFERRED:`):
   - `includes/Api/Setup.php` — register `MobileApp` controller
   - `includes/AdminMenus.php` — mobile app submenu, `getPluginPageIDs`, optional `MOBILE_APP_PAGE` callback
   - `includes/Settings.php` — `new Settings\Notifications()`
   - `includes/AdminMenus.php` — `notifications` in `$tabWhitelist`
   - `templates/page-settings.php` — Notifications sub-tab + section
   - `src/admin/App.js` — import, route `/mobile-app`
   - `src/admin/components/Layout/AdminLayout.js` — restore Android/Apple header icons, settings **Mobile App** item, and `/mobile-app` route (use git history or Pro branch reference)
   - `src/admin/components/Sidebar/ProSidebarCards.js` — optional **Mobile App** Pro carousel line
   - `license-manager-for-woocommerce.php` — set `LMFWC_ENABLE_MOBILE_APP` and `LMFWC_ENABLE_LICENSE_NOTIFICATIONS` to `true`
   - Run `composer dump-autoload` after restoring `Notifications.php` (classmap path)
3. Refresh wp-admin; confirm `npm run start` rebuilt admin assets.