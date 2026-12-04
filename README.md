# SiteVibe Operator

Run an MCP server on your own WordPress site. Connect your assistant, ask it to read the site identity, then manage content and review changes from the WordPress dashboard. Each installation has its own endpoint, tool names and credentials. SiteVibe has no hosted relay, usage meter or model API key requirement.

## Install and connect

1. Download the installable `sitevibe-0.6.1.zip` asset from a release. In **Plugins → Add New → Upload Plugin**, upload it and activate SiteVibe on the individual site. Requires HTTPS, WordPress 6.6+ and PHP 8.1+.
2. As an administrator, open **SiteVibe → Connection guide**. Copy the exact URL shown. Use **Set up and open ChatGPT** for ChatGPT or **Enable site access** for the other clients. Existing installations already have access enabled.
3. Follow the steps for your client below. Ask the assistant to call the site identity tool shown in the dashboard and return the URL. Repeat for each domain using a distinct connection name in the same AI account.
4. Ask for a draft. With the default review policy, open its entry under **Requests and change history** and approve or reject it. Each named key has its own permission level. The owner can revoke individual keys or disconnect all clients.

| Client | Connection |
| --- | --- |
| ChatGPT | Create a custom MCP app with the site URL. Select OAuth with automatic client registration, approve on the site and select the app in chat. [Client documentation](https://help.openai.com/en/articles/12584461-connecting-custom-mcp-servers-in-chatgpt) |
| Claude web | Add a custom web connector. Choose OAuth with automatic registration and approve in WordPress. Availability depends on plan and organization settings. [Client documentation](https://support.claude.com/en/articles/11175166-get-started-with-custom-connectors-using-remote-mcp) |
| Claude Code | Create a named key. Copy the server entry from the dashboard into your project’s `.mcp.json`, set the indicated environment variable locally and restart Claude Code. [Client documentation](https://code.claude.com/docs/en/mcp) |
| Gemini web | In Connected Apps, enter the site endpoint. If registration fails, copy the redirect URI into **SiteVibe → Manual OAuth client**. Paste the generated ID and secret into Gemini’s Additional settings, approve in WordPress and select this app with @. [Google setup](https://support.google.com/gemini/answer/17209137) · [Google OAuth guide](https://developers.google.com/connected-apps/mcp/oauth) |
| Gemini CLI | Create a named key. Merge the generated entry into `~/.gemini/settings.json`, set the variable on the machine running Gemini CLI and restart. [Client documentation](https://geminicli.com/docs/tools/mcp-server/) |

The command-line clients support `/mcp` to inspect discovery. For example, in PowerShell 7 you can set the variable for this session using `$env:VARIABLE_FROM_DASHBOARD = Read-Host -MaskInput` (substitute the variable name), then start the client in that shell. Each site and client combination has its own variable. Gemini web uses OAuth. Gemini CLI uses the key from its own dashboard configuration. Account availability, provider billing and workspace policy are controlled by each provider.

## What you can do

On WordPress 6.9+ an assistant can search `abilities_list`, inspect a provider’s contract with `ability_describe`, then use `ability_read` or `ability_run`. The provider checks permissions and the site's review policy governs writes. `content_types` discovers public REST-enabled types with the standard posts controller and editor support. Plugins with only private or custom interfaces need an adapter.

After an applied content write, call the tool and arguments in `outcome.readback`. Follow `next_offset` to read long bodies. Use `html_audit` for the anonymous HTML of a published post or page. For an Elementor listing use `elementor_queries_read` and change only fields returned for the target widget.

- Create and revise posts, pages and block templates, manage taxonomy terms, update CSS and upload images.
- Work with WooCommerce products, order status and measurement units, and build or edit supported Elementor widgets when those plugins are active.
- With Elementor Pro active, find Theme Builder documents, inspect and edit layout trees, insert supported dynamic widgets, set display conditions and publish drafts. Use the dashboard error reference when a tool reports an integration failure.
- Prepare a private snippet draft, or an inactive WPCode snippet for manual review. Manage supported Rank Math fields and explicitly registered settings.
- Use the live tool list to see what your role, integrations and access policy permit. Results from your site are sent to the client you authorize. Store operations may trigger other plugins or customer notifications.

## Development

The admin interface and its guide use your WordPress locale. English, Persian, Spanish (Spain) and German (Germany) are included. Protocol identifiers are stable across languages. Translation sources and compiled catalogs are under `sitevibe/languages/`. After editing a PO file, regenerate its matching MO file with GNU `msgfmt`.

Run `python tools/package.py` (Python 3.9+). The reproducible install ZIP contains a single `sitevibe/` directory. The source ZIP includes the development and test files. For the PHP, WordPress, OAuth and official MCP SDK test procedures, see [development notes](sitevibe/DEVELOPMENT.md). Run integration tests only against a disposable site.

[راهنمای فارسی](sitevibe/README.md) · [راهنمای انتشار در GitHub](PUBLISH.fa.md) · [Security policy](SECURITY.md) · [GPL-2.0-or-later](LICENSE)

### Project records in 0.6.1

Use content_types to find a portfolio's registered type and its exact MCP create tool. UI-visible editorial types can now use core WordPress persistence when they have no ordinary editable REST route. Each successful project write links to independent content readback. The discovery regression suite creates nine project drafts on disposable WordPress, verifies the type and body, repeats each request with the same key, and exercises taxonomy and registered metadata updates.
