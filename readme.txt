=== Store Console for WooCommerce ===
Contributors: habibnoori
Tags: woocommerce, store management, frontend dashboard, inventory, orders
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A separate frontend dashboard for WooCommerce store staff, without giving them full access to the WordPress admin area.

== Description ==

Store Console for WooCommerce gives store managers a dedicated, mobile-responsive dashboard to manage daily store operations. Owners create staff accounts with a purpose-built Store Console Manager role, allowing staff to work without opening the full WordPress administration interface.

Features include:

* Dedicated staff sign-in screen and frontend store dashboard.
* Products: simple and variable products, pricing, descriptions, product images, gallery, categories, tags, attributes, variations, stock, and shipping settings.
* Orders: order details, statuses, notes, billing and shipping addresses, and full or partial refunds.
* Inventory: stock monitoring, quantities, and low-stock lists.
* Customers: registered customers, order history, display names and billing/shipping addresses. Store staff cannot change account login emails.
* Analytics: order, revenue, product, category, and refund summaries.
* Operational audit logs for authorized staff.
* Role-specific capabilities and REST API permission checks. Creating product categories or brands requires an explicit taxonomy-management capability; editing existing products does not grant either permission.
* Uses WooCommerce data and CRUD APIs; declares High-Performance Order Storage (HPOS) compatibility.
* Optional WooCommerce product-brand support when a compatible taxonomy is available.

The dashboard respects separate analytics, orders, and inventory permissions; restricted staff do not receive these data through dashboard responses or shared caches. Store data remains in WooCommerce. No theme-specific templates or third-party pricing plugin are required. Store managers do not receive the WordPress administrator role.

**Important:** Staff with the refund capability can create WooCommerce refund records. Payment-gateway refunds can move real money when the gateway supports automatic refunds. Manually changing an order status to Refunded does not itself refund money. Grant financial permissions carefully and test them with the relevant gateway.

== Installation ==

1. Back up your site and test the plugin on a staging installation first.
2. Install and activate WooCommerce 8.2 or newer.
3. In WordPress Admin, visit Plugins > Add New > Upload Plugin and upload the Store Console ZIP.
4. Activate Store Console for WooCommerce.
5. Visit Settings > Store Console to review your store display name, dashboard URLs, product-tag limit, and audit-log retention.
6. Visit Users > Add New, create a staff account, and choose the **Store Console Manager** role.
7. Sign in at the default staff login URL `/store-staff-login/` and open `/store-login/`.
8. For pretty permalink setups, if the URLs return a 404, visit Settings > Permalinks and click Save Changes. Plain permalink setups use compatible query-string routes.

The default frontend routes should not be used by other pages or plugins. Administrators can change the staff login and dashboard URL slugs separately under Settings > Store Console (for example, `team-signin` and `team-workspace`). Save the settings to apply new routes; linked navigation and redirects will use the updated URLs. Pretty permalinks are needed for the readable URLs. On plain-permalink sites, WordPress uses query-string routes.

== Frequently Asked Questions ==

= Does this plugin replace WooCommerce? =

No. WooCommerce continues to manage products, orders, customers, and inventory. Store Console provides a separate user interface.

= Do my store managers need access to wp-admin? =

No. Users assigned the Store Console Manager role are redirected away from standard WordPress administration screens. WordPress administrators keep their existing access.

= Does this work with an existing WooCommerce shop manager account? =

To grant access to the separate dashboard, assign the Store Console Manager role or a custom role with the required Store Console capabilities. The plugin does not automatically change existing WooCommerce shop manager roles.

= Can administrators change the dashboard URL? =

Yes. Visit Settings > Store Console to edit the staff login and dashboard slugs independently. The defaults are `/store-staff-login/` and `/store-login/`; avoid URLs already used by other WordPress pages or plugins. Any previously saved custom slugs are retained.

= Does it support variable products and HPOS? =

It supports standard simple and variable products. Order operations use WooCommerce CRUD APIs; the plugin declares compatibility with WooCommerce HPOS.

= Is a particular pricing or brands extension required? =

No. Native WooCommerce pricing works without extra integrations. Brand controls appear only if a compatible product-brand taxonomy is registered.

= What information does the plugin store? =

It creates a separate store-operations audit table (`{prefix}scfwc_activity_log`) recording actions and related staff identifiers. It also stores plugin settings and short-lived caches. It does not copy WooCommerce catalog, order, or customer data into a separate ecommerce database.

= How long are audit logs retained? =

Audit log records are automatically deleted after 90 days by default, using WordPress scheduled tasks. Administrators may change retention in Settings > Store Console, or choose 0 to keep records until manually deleted or uninstall.

= What happens if I deactivate or uninstall the plugin? =

Deactivation removes the Store Console Manager role definition and stops scheduled audit cleanup; user accounts, WooCommerce data, and audit records remain. Reactivation restores the role. Uninstall removes the plugin's settings, capabilities, cached values, scheduled tasks, and audit table. WooCommerce products, orders, customers, and staff user accounts are not deleted.

== Security and authentication ==

Staff accounts are created by a site administrator in the standard WordPress Users screen. Store Console does not automatically create users. Its optional staff sign-in screen authenticates through WordPress `wp_signon()`, retaining WordPress authentication hooks and supported login-security integrations. Sites using specialized login restrictions should also verify their policies on the custom staff sign-in route. Account login email changes are intentionally not offered to store staff.

== Development ==

All PHP, JavaScript and CSS source code is included unminified in this plugin package. No compilation, external build tools or remote runtime libraries are required.

== Privacy ==

Store Console logs staff activity such as changes to orders, refunds, products, and customer records. Entries can contain staff names and operational summaries. They remain on the WordPress server and are accessible to users with appropriate capabilities. Site administrators control log retention. Review your store privacy policy and local data-retention obligations.

== Changelog ==

= 1.0.0 =

* Initial public release of Store Console for WooCommerce.
* Dedicated frontend role, login, dashboard, WooCommerce operations, and audit logs.
* Customizable staff login and dashboard URL slugs (defaults: `/store-staff-login/` and `/store-login/`), display name, tags, and audit retention.
* Removed private-store branding and private regional-pricing integration.
