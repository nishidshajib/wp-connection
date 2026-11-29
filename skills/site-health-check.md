---
name: Site health check
description: Auditing errors, speed basics, broken links and setup problems.
---
1. Run `site-info` and note versions, PHP limits, active plugins and the theme.
2. Read `read-log` for PHP errors and warnings; group them by plugin or theme.
3. Fetch the home page and two key pages with `fetch-url`; check status codes, page size and obvious broken assets.
4. Check that the site uses HTTPS, permalinks are set and search-engine visibility matches the site's purpose.
5. Report findings in three groups: fix now, fix soon, fine. Don't change anything unless the user asks.
