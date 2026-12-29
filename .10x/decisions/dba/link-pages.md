# Link pages: data

- `avl_pages` one row for each page; unique name. New in version 2: `connect`, `moving`, key on `reports`.
- `avl_numbers` one row for page + link + day; older than 400 days is deleted daily.
- `avl_names` new in version 2: used names, see ADR-001.
- Upgrade only adds columns, a key and a table, by `dbDelta`, on the first visit after the update. Version 0.1.0 ignores them, so going back is safe.
- Fixed: every wp-admin page read up to 200 whole pages only to count reports; now one COUNT. A profile read the same pages three times; now once.
