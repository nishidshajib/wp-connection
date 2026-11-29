---
name: Build with Elementor
description: Creating or editing Elementor pages, sections and templates.
---
1. Read the page with `get-post` and meta key `_elementor_data`. It is JSON: elements with `elType` (container, widget), `settings` and nested `elements`.
2. Edit the JSON in place: change only the settings you need (for example `title`, `editor`, `image`, `link`). Keep every `id`; new elements need a new random 7-character id.
3. Use the site's global colours and fonts (`__globals__` settings) instead of hard-coded values.
4. Save `_elementor_data` as a JSON string through `upsert-post` meta. Never send it as an object or double-encode it.
5. Run `maintenance` with task `elementor_css` so the page shows the change.
6. Check the result with `fetch-url` on the page, then report what changed.
