---
name: Update SEO fields
description: SEO titles, meta descriptions, focus keywords, canonical and noindex.
---
1. Call `get-seo` without an id first to see which SEO plugin is active.
2. Read the current fields with `get-seo` for the post, page or term.
3. Titles: about 50–60 characters, main keyword near the start, brand at the end if the site does that. Descriptions: about 140–160 characters, a clear benefit and a call to action.
4. Write with `update-seo`, sending only the fields you change. Never write SEO meta keys yourself.
5. Don't set noindex on a page unless the user asks.
6. List the old and new values in your reply.
