---
name: Edit block editor (Gutenberg) content
description: Changing text, images or layout on pages built with the block editor.
---
1. Read the page with `get-post` (include meta) and look at the block comments (`<!-- wp:... -->`) before changing anything.
2. Change only the blocks you were asked to change. Keep every block comment, attribute and wrapper exactly as it is; third-party blocks break if their markup changes.
3. Never convert blocks to Classic or plain HTML.
4. Images: use media from the library (`import-media` first if needed) and always set alt text.
5. Save with `upsert-post`. New pages stay drafts unless the user asked to publish.
6. Tell the user what you changed, in one or two sentences, and that it can be undone in Change history.
