# AstraVita Links

Link pages for members, like Linktree, at **`astravita.pro/@name`**. One WordPress plugin with everything: the pages, the editor and the BuddyPress part. BuddyPress and [AstraVita ID](https://github.com/kangarooo/astravita-id) are optional.

- **`/links/`** (made on activation): explains link pages to visitors; members make and change theirs. Shortcode `[astravita_links]`.
- **For anyone:** person, group, project, party, NGO, business, event. One member can have several pages (5 by default).
- **What can be on a page:** links, social networks, headings, text, and players for YouTube, Vimeo and Spotify. Links can have a small text, stand out, and show only between two dates.
- **Editor:** live preview, drag or arrows to move, paste many links at once, 6 looks, own colour, picture, QR code.
- **Numbers:** views and opened links for 30 days. Only daily totals; nothing about the visitor is stored.
- **Leaving is easy:** members download their links at any time.
- **Languages:** English and Latvian.

## BuddyPress

Used only when BuddyPress is on.

- Profile tab **Links**: every page of the member with all its links. The short addresses also stand under the member's name.
- Group tab **Links**: pages a group administrator connected to the group.
- A page can be told about in the feed. It leaves the feed when it is hidden or deleted.
- A member can keep a page off the profile.

## Safety

- The page always shows which website a link leads to. There is no redirect in between.
- Only web addresses, emails and phone numbers. Script links, IP addresses, local addresses and `name@otherwebsite` tricks are refused.
- One name has one owner, and the database enforces it. Usernames of other members, names of other members' sites, Latvian cities, authorities, banks and big brands cannot be taken. Editors can give them out.
- Kids accounts, and members limited by AstraVita ID, cannot make pages. Same rule as in AstraVita Vote.
- Everyone can report a page. Editors check it in **wp-admin → AstraVita → Link pages**.
- Nothing is loaded from other websites until a visitor starts a player.

**Limits:** links are not checked against lists of dangerous websites; the filter `avl_check_url` is there for it. Someone can inflate the numbers on purpose, so do not pay by them. On a multisite, activate it on the main site only.

## For other plugins

```php
add_filter( 'avl_check_url', fn( $ok, $url, $host ) => $ok, 10, 3 ); // Return a WP_Error to refuse.
add_filter( 'avl_may_write', fn( $ok, $user_id ) => $ok, 10, 2 );
add_filter( 'avl_reserved_names', fn( $names ) => $names );
add_action( 'avl_page_saved', fn( $page ) => null );
add_action( 'avl_page_deleted', fn( $page ) => null );
```

## Tests

```bash
tests/e2e.sh "wp --path=/path/to/wordpress" http://127.0.0.1:8897
```

Run only on a test site: it deletes all link pages first.

Market research: [docs/COMPETITORS.md](docs/COMPETITORS.md)

Includes [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) (MIT) and the fonts Unbounded and Manrope (SIL Open Font License).
