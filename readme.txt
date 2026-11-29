=== WP Connection ===
Contributors: nishid
Tags: mcp, ai, staging, connector, abilities
Requires at least: 6.9
Tested up to: 6.9
Requires PHP: 8.0
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect a staging WordPress site to an AI assistant (Claude, ChatGPT, Cursor, VS Code, Gemini CLI or any MCP client) through the WordPress MCP Adapter.

== Description ==

WP Connection turns a staging site into a safe MCP server for AI assistants.

* Welcome screen: pick the AI app you use and get its exact setup steps.
* Access by API key (x-api-key or Authorization: Bearer) or by OAuth sign-in for apps that only offer a sign-in button. Named tokens, expiry, read-only preset, rate limit, optional IP allowlist, bound to the site domain.
* Per-tool on/off switches (site, plugins & themes, content, files).
* Sandboxed file access: only the folders you allow. PHP is syntax-checked before saving; overwritten files are backed up and can be restored.
* Staging protection: X-Robots-Tag noindex header, robots.txt Disallow, "Discourage search engines" locked on, outgoing email redirected to a test address.
* Production guard: refuses to work on the domains in the block list.
* Activity log with filters, CSV export and one-click restore.

MCP server URL: https://YOUR-STAGING-DOMAIN/wp-json/wp-connection/mcp

Learn more at [wp-connection.com](https://wp-connection.com). Made by [Nishid Shajib](https://nishidshajib.com).

== Installation ==

1. Install and activate WP Connection. If the MCP Adapter plugin isn't active yet, a dialog offers to install and activate it in one click.
2. Go to Tools → WP Connection and pick your AI app on the Welcome screen.
3. Follow the steps shown for that app, then click Test connection.

== Frequently Asked Questions ==

= I have the older WP Connections plugin. How do I upgrade? =
Upload and activate WP Connection. It switches over by itself and keeps your settings, tokens and activity log, then offers to remove the old files. Don't use Delete on the Plugins page for the old copy: its uninstaller erases that data.

= Which AI apps work? =
Any MCP client that supports remote (Streamable HTTP) servers. Apps that let you add a request header use an API key; apps that only offer sign-in use OAuth (switch it on under Access → Sign-in methods).

= Is it safe to leave on a live site? =
No. It is a staging tool. Add your live domains to Safety → Production guard, and delete the plugin before launch.

== Data ==

Tables: {prefix}wpc_activity_log, {prefix}wpc_file_backups
Options: wpc_settings, wpc_tokens, wpc_oauth_clients, wpc_db_version
Transients: wpc_*

Deactivate → choose "Deactivate temporarily" (keeps everything) or "Deactivate and delete this plugin's tables" (removes only the items above). Deleting the plugin also removes only the items above. Nothing belonging to other plugins or WordPress core is touched.

== Changelog ==

= 1.3.0 =
* Context, skills and memory: site instructions, built-in and site skills, and memory the AI keeps between sessions. AI apps read it all with the new `get-context` tool first (new tab: Context & skills).
* Change history with undo: every AI change to posts, pages, fields (including page builder and SEO data), settings and terms is saved with its previous value. Undo one change or a whole session (new tab: Change history).
* Connection doctor: checks HTTPS, permalinks, the MCP route, headers that hosts strip, caching and response time, and writes a report for your hosting support (new tab: Connection doctor).
* Read Mode: one switch makes every connection read-only.
* Emergency-stop link: a private URL that switches off all AI connections at once, even if you can't log in.
* New tools: get-context, get-skill, save-skill, remember, forget, list-changes.

= 1.2.1 =
* Refused connections now say why (no key sent, unknown token, expired, wrong domain, IP not allowed…) in the app's error, the activity log and on the Overview tab.
* Unauthenticated MCP requests get a standard 401 with a WWW-Authenticate header, so AI apps can tell sign-in is needed instead of reporting the server as unreachable.

= 1.2.0 =
* New SEO tools (get-seo, update-seo) for Yoast SEO, Rank Math and All in One SEO with one set of fields: title, description, focus keyword, canonical, noindex, nofollow and social title/description/image. Posts, pages, categories and tags (terms: Yoast and Rank Math).
* Yoast SEO fields written through upsert-post now show on the site straight away.
* Admin pages are centred on wide screens; style changes no longer stick in the browser cache.

= 1.1.0 =
* One-click "Install & activate MCP Adapter" dialog. WP Connection no longer refuses to activate when the MCP Adapter is missing.
* Replaces the older WP Connections plugin in one click and keeps its settings, tokens and activity log.
* Renamed to WP Connection (slug wp-connection). The MCP URL is now /wp-json/wp-connection/mcp.
* New Welcome screen to choose your AI app, with per-app setup steps (Claude, Claude Code, ChatGPT, Cursor, VS Code, Gemini CLI, other MCP apps).
* OAuth sign-in for apps that can't send a custom header. Bearer tokens accepted.
* Updates tab. GitHub builds update from GitHub releases; WordPress.org builds update through WordPress.org.
* Neutral wording and generic defaults (no site-specific folders or domains).
* New brand colour.

= 1.0.0 =
* First release.
