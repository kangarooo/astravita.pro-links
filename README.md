# AstraVita Links

Link pages for members, like Linktree, at **`astravita.pro/@name`**. One WordPress plugin with everything: the pages, the editor and the BuddyPress part. BuddyPress and [AstraVita ID](https://github.com/kangarooo/astravita-id) are optional.

- **`/links/`** (made on activation): explains link pages to visitors; members make and change theirs. Shortcode `[astravita_links]`.
- **For anyone:** person, group, project, party, NGO, business, event. One member can have several pages (5 by default).
- **What can be on a page:** links, social networks, headings, text, and players for YouTube, Vimeo and Spotify. Links can have a small text, stand out, and show only between two dates.
- **Editor:** live preview, drag or arrows to move, paste many links at once, 6 looks with living backgrounds, own colour, picture, QR code. On a phone the preview opens over the form.
- **Numbers:** views and opened links for 30 days. Only daily totals; nothing about the visitor is stored.
- **Contacts:** a page with a phone or email offers "Save contact to phone" (`/@name/contact.vcf`).
- **Leaving is easy:** members download their links at any time, and can fill in a page from that file.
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
- **Dangerous websites are refused.** Cloudflare's free protective DNS is asked when a page is saved, and saved links are checked again by the daily task (200 pages a day). A link that turned bad is hidden and moderators are told. Only the website's name is sent.
- Short links such as bit.ly are refused, because they hide where they lead. Both can be changed in **Link page settings**.
- **Printed QR codes stay safe.** After a rename the last 3 old addresses lead to the page. After deleting, the name is kept for its owner for 90 days.
- Two open windows cannot overwrite each other.
- One name has one owner, and the database enforces it. Usernames of other members, names of other members' sites, Latvian cities, authorities, banks and big brands cannot be taken. Editors can give them out.
- Kids accounts, and members limited by AstraVita ID, cannot make pages. Same rule as in AstraVita Vote.
- Everyone can report a page. Editors check it in **wp-admin → AstraVita → Link pages**.
- Nothing is loaded from other websites until a visitor starts a player.

**Limits:** the check knows whole websites, not one bad page on a good website, and links are allowed when Cloudflare does not answer. Someone can inflate the numbers on purpose, so do not pay by them. On a multisite, activate it on the main site only.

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

## 0.3.0: astravita.pro/username
Profiles stand right after the domain: `/anna/` in place of `/members/anna/`, also `/anna/friends/` and every other part. Old addresses still work and lead to the short ones. Pages, posts and every other address of the site come first: a member with such a name keeps `/members/name/`, and nobody can register a name like that any more. `/@name` is still the link page. Off: `add_filter( 'avl_short_names', '__return_false' )`. Test: `tests/short.py`.
