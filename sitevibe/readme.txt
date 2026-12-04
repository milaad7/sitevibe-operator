=== SiteVibe Operator ===
Tags: mcp, automation, workflow, elementor, woocommerce
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 0.6.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Run an MCP endpoint on your own site. Review AI proposals for content, store operations and Elementor pages in the dashboard.

== Description ==

SiteVibe Operator serves JSON-RPC over HTTPS from your WordPress installation. Use a header-capable MCP client such as Gemini CLI or Claude Code, or use a ChatGPT, Claude web or Gemini web OAuth client with PKCE. The site owner explicitly enables access under the SiteVibe menu.

Content, media, taxonomy, theme CSS, block templates, selected settings and inert snippet drafts are supported. WooCommerce and Elementor tools appear when their plugins are loaded. Writes are reviewed by default. The owner can explicitly grant direct execution. Each proposal has a stable retry key. The history records the execution status.

== Installation ==

1. Upload the plugin ZIP in Plugins > Add New and activate it on the individual site.
2. Open SiteVibe on HTTPS and follow the Connection guide for your client. Choose the ChatGPT setup button or Enable site access.
3. For ChatGPT, Claude web or Gemini web use OAuth with automatic registration. For manual registration, copy the redirect URI into SiteVibe and enter the generated credentials in the assistant. For Claude Code or Gemini CLI create a named key and use the per-site configuration shown in the guide.
4. Ask for site_info, then propose a draft page. Review the proposal in the SiteVibe menu.
5. Read README.md and DEVELOPMENT.md for client setup, limits, data retention and extension examples.

== Frequently Asked Questions ==

= Which external services receive my data? =

This plugin makes no requests to an AI provider or SiteVibe service. The MCP client you authorize can request site data and send it to its own provider according to that provider's terms. Changes executed through other plugins can invoke those plugins' own integrations.

= Is an external server subscription required? =

The WordPress host serves MCP. Hosting and client-provider limits apply. There is no SiteVibe subscription or usage meter.

= What happens on deletion? =

Deleting the plugin removes its connection, proposal history and private snippet drafts. Content, orders and other changes already applied remain part of the site.

== Changelog ==

= 0.6.1 =
* Discover native editorial post types without REST routes, create and edit project drafts, assign taxonomy terms and verify the saved record.

= 0.6.0 =
* Discover external WordPress abilities and custom post types. Verify draft content, audit initial HTML and edit supported Elementor queries, WooCommerce categories and Yoast metadata.

= 0.5.1 =
* Gemini web OAuth redirects, client secret registration and manual pairing.

= 0.5.0 =
* Edit Elementor Pro theme layouts and display rules; inspect sanitized integration error references.

= 0.4.0 =
* Add multilingual connection guides and per-site configuration for Claude Code and Gemini CLI. Require the exact site for all writes and restrict access to snippet drafts.

= 0.3.1 =
* Give each installation a distinct MCP identity and tool catalog. Verify a site_info call in the site dashboard.

= 0.2.0 =
* Standalone menu, independent OAuth registration per site, renewable sessions, SKU search and optional direct execution.

= 0.1.0 =
* First self-hosted release with site-local authorization, reviewed changes, WooCommerce and Elementor adapters.

