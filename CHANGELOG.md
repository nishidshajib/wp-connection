# Changelog

## 1.3.6
- OAuth sign-in also answers at the default MCP addresses (/register, /token, /authorize), which apps use when they can't read the server details.
- The Activity log records every request an app makes to a sign-in address, with the answer code.

## 1.3.5
- Staging robots.txt still blocks crawlers but now allows the sign-in discovery files, sign-in endpoints and MCP address, because some AI services obey robots.txt when connecting.

## 1.3.4
- OAuth sign-in supports Client ID Metadata Documents, so Claude's recommended "Use Claude's published identity" option works as well as "Register automatically".
- The Activity log now shows each sign-in step (discovery, sign-in page, errors, and attempts while sign-in is switched off), so a failed connection shows where it stopped.

## 1.3.3
- Connection doctor: fixed a false "Blocked before WordPress" result on sites without a persistent object cache. The test request now also counts as reaching WordPress when WP Connection itself answered it.

## 1.3.2
- OAuth sign-in works with Claude and ChatGPT out of the box: claude.ai, claude.com and chatgpt.com are allowed redirect hosts by default (an empty list also means these). Before, sign-in failed with "Couldn't reach" until the hosts were added by hand.

## 1.3.1
- Prepared for the WordPress.org directory: the WordPress.org version reads files but never writes, deletes or restores them, and installs plugins from WordPress.org only. The GitHub version keeps file writing for developers.
- Longer, unique code prefix (wpconn_). Settings, tokens, logs and history move over automatically on update; connected AI apps keep working and old emergency-stop links still work.
- The MCP Adapter is now installed from WordPress.org only.
- Admin scripts and styles are loaded the standard WordPress way; stricter input handling.
- New readme sections: External services and Data.

## 1.3.0
- Context, skills and memory: site instructions, built-in and site skills, and memory the AI keeps between sessions. AI apps read it all with the new `get-context` tool first (new tab: Context & skills).
- Change history with undo: every AI change to posts, pages, fields (including page builder and SEO data), settings and terms is saved with its previous value. Undo one change or a whole session (new tab: Change history).
- Connection doctor: checks HTTPS, permalinks, the MCP route, headers that hosts strip, caching and response time, and writes a report for your hosting support (new tab: Connection doctor).
- Read Mode: one switch makes every connection read-only.
- Emergency-stop link: a private URL that switches off all AI connections at once, even if you can't log in.
- New tools: get-context, get-skill, save-skill, remember, forget, list-changes.

## 1.2.1
- Refused connections now say why (no key sent, unknown token, expired, wrong domain, IP not allowed…) in the app's error, the activity log and on the Overview tab.
- Unauthenticated MCP requests get a standard 401 with a `WWW-Authenticate` header, so AI apps can tell sign-in is needed instead of reporting the server as unreachable.

## 1.2.0
- New SEO tools (`get-seo`, `update-seo`) for Yoast SEO, Rank Math and All in One SEO with one set of fields: title, description, focus keyword, canonical, noindex, nofollow and social title/description/image. Posts, pages, categories and tags (terms: Yoast and Rank Math).
- Yoast SEO fields written through `upsert-post` now show on the site straight away.
- Admin pages are centred on wide screens; style changes no longer stick in the browser cache.

## 1.1.0
- One-click "Install & activate MCP Adapter" dialog. WP Connection no longer refuses to activate when the MCP Adapter is missing.
- Replaces the older WP Connections plugin in one click and keeps its settings, tokens and activity log.
- Renamed to WP Connection (slug `wp-connection`, site wp-connection.com). The MCP URL is now `/wp-json/wp-connection/mcp`.
- Welcome screen to choose your AI app, with per-app setup steps (Claude, Claude Code, ChatGPT, Cursor, VS Code, Gemini CLI, other MCP apps).
- OAuth 2.1 sign-in (PKCE) for apps that can't send a custom header. `Authorization: Bearer` tokens accepted.
- Updates tab. GitHub builds update from GitHub releases; WordPress.org builds update through WordPress.org.
- Neutral wording and generic defaults (no site-specific folders or domains).
- New brand colour (#3E00C7).

## 1.0.0
- First release.
