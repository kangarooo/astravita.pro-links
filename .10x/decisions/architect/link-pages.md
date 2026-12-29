# Link pages: structure

- One plugin. `AVL_BuddyPress` is the only place that knows BuddyPress; everything else works without it.
- The public page is its own document, without the theme: fast, cacheable, no cookies. Counting is a separate request, so the page can stay in LiteSpeed's cache.
- Rows of a page are one JSON field. They are always read and written together, so a table of rows would only add queries.
- `moving.js` is decoration only. The page is complete without it, and it does not run with "reduce motion".
