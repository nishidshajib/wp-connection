=== WP Connection ===
Contributors: nishid
Tags: mcp, ai, staging, connector, abilities
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.3.6
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect a staging WordPress site to AI apps (Claude, ChatGPT, Cursor, VS Code or any MCP client) through the WordPress MCP Adapter.

== Description ==

WP Connection turns a staging WordPress site into a safe MCP server, so AI apps such as Claude, ChatGPT, Cursor or VS Code can read and edit the site for you, with every change logged and undoable.

* Welcome screen: pick the AI app you use and get its exact setup steps.
* Access by API key (x-api-key or Authorization: Bearer) or by OAuth sign-in for apps that only offer a sign-in button. Named tokens, expiry, read-only preset, rate limit, optional IP allowlist, bound to the site domain. Only a hash of each token is stored.
* Per-tool on/off switches: site info and settings, plugins and themes (installs from WordPress.org only), posts and pages, terms, media, SEO fields and read-only file access.
* SEO tools for Yoast SEO, Rank Math and All in One SEO with one set of fields.
* Context, skills and memory: site instructions and step-by-step playbooks the AI reads before it changes anything.
* Change history with undo: every AI change to posts, pages, fields, settings and terms is saved with its previous value. Undo one change or a whole session.
* Read Mode and an emergency-stop link that switches off every AI connection at once.
* Connection doctor: finds why an AI app can't connect (HTTPS, permalinks, headers removed by the host, caching) and writes a report for your hosting support.
* Staging protection: X-Robots-Tag noindex header, robots.txt Disallow, "Discourage search engines" locked on, outgoing email redirected to a test address.
* Production guard: refuses to work on the domains in the block list.
* Activity log with filters and CSV export.

WP Connection never writes or edits code files on your site: the AI can read theme and plugin files to understand them, but it can't change them. Plugins can only be installed from WordPress.org.

MCP server URL: https://YOUR-STAGING-DOMAIN/wp-json/wp-connection/mcp

Learn more at [wp-connection.com](https://wp-connection.com). Made by [Nishid Shajib](https://nishidshajib.com).

== Installation ==

1. Install and activate WP Connection. If the MCP Adapter plugin (from the WordPress team, on WordPress.org) isn't active yet, a dialog offers to install and activate it in one click.
2. Go to Tools → WP Connection and pick your AI app on the Welcome screen.
3. Follow the steps shown for that app, then click Test connection.

== Frequently Asked Questions ==

= Which AI apps work? =
Any MCP client that supports remote (Streamable HTTP) servers. Apps that let you add a request header use an API key; apps that only offer sign-in use OAuth (switch it on under Access → Sign-in methods).

= Is it safe to leave on a live site? =
No. It is a staging tool. Add your live domains to Safety → Production guard, and delete the plugin before launch.

= Can the AI break my site? =
Every change is logged and can be undone from Change history. Destructive tools (permanent delete, plugin delete) are off by default, Read Mode makes every connection read-only, and protected settings (site URL, admin email, roles, security keys) can't be changed.

== External services ==

WP Connection does not send data to any server by itself and has no tracking.

* AI apps you connect (for example Claude, ChatGPT or Cursor) send requests to your site's MCP URL using the token or sign-in you create. What they read or change is decided by you and the tool switches. Each app's own terms and privacy policy apply to the data it receives, for example [Anthropic](https://www.anthropic.com/legal/privacy) and [OpenAI](https://openai.com/policies/privacy-policy/).
* WordPress.org: when you (or a connected AI app with the "Install from wordpress.org" tool switched on) install a plugin, it is downloaded from WordPress.org through WordPress core. The MCP Adapter install dialog uses the same route. [WordPress.org privacy policy](https://wordpress.org/about/privacy/).
* Fetch URL and Import media: only when those tools are switched on and an AI app asks, your server requests a page or file from your own site or from hosts you list under Files & network. Nothing is sent except a normal GET request.
* The Connection doctor only sends requests to your own site.

== Data ==

Tables: {prefix}wpconn_activity_log, {prefix}wpconn_change_history, {prefix}wpconn_file_backups
Options: wpconn_settings, wpconn_tokens, wpconn_oauth_clients, wpconn_skills, wpconn_memory, wpconn_db_version
Transients: wpconn_*

Deactivate → choose "Deactivate temporarily" (keeps everything) or "Deactivate and delete this plugin's tables" (removes only the items above). Deleting the plugin also removes only the items above. Nothing belonging to other plugins or WordPress core is touched.

== Changelog ==

= 1.3.6 =
* OAuth sign-in also answers at the default MCP addresses (/register, /token, /authorize), which apps use when they can't read the server details.
* The Activity log records every request an app makes to a sign-in address, with the answer code.

= 1.3.5 =
* Staging robots.txt still blocks crawlers but now allows the sign-in discovery files, sign-in endpoints and MCP address, because some AI services obey robots.txt when connecting.

= 1.3.4 =
* OAuth sign-in supports Client ID Metadata Documents, so Claude's recommended "Use Claude's published identity" option works as well as "Register automatically".
* The Activity log now shows each sign-in step (discovery, sign-in page, errors, and attempts while sign-in is switched off), so a failed connection shows where it stopped.

= 1.3.3 =
* Connection doctor: fixed a false "Blocked before WordPress" result on sites without a persistent object cache. The test request now also counts as reaching WordPress when WP Connection itself answered it.

= 1.3.2 =
* OAuth sign-in works with Claude and ChatGPT out of the box: claude.ai, claude.com and chatgpt.com are allowed redirect hosts by default (an empty list also means these). Before, sign-in failed with "Couldn't reach" until the hosts were added by hand.

= 1.3.1 =
* Prepared for the WordPress.org directory: the WordPress.org version reads files but never writes, deletes or restores them, and installs plugins from WordPress.org only. The GitHub version keeps file writing for developers.
* Longer, unique code prefix (wpconn_). Settings, tokens, logs and history move over automatically on update; connected AI apps keep working and old emergency-stop links still work.
* The MCP Adapter is now installed from WordPress.org only.
* Admin scripts and styles are loaded the standard WordPress way; stricter input handling.
* New readme sections: External services and Data.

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
