# Link pages: security

**Who could misuse it:** scammers who want a trusted astravita.pro address; members who want another's name; visitors who flood reports or numbers.

| Risk | Level | Answer |
| --- | --- | --- |
| Page used for phishing | High | Protective DNS, short links refused, real address always shown, reserved names, reports, moderation |
| Taking over a printed address after rename or delete | High | Fixed in 0.2.0, ADR-001 |
| Script in links or texts | High | Only http, https, mailto, tel; everything escaped; tested |
| Changing another member's page | High | Owner check on every request, WordPress nonce; tested |
| Former group administrator still speaks for the group | Medium | Fixed in 0.2.0: checked when shown |
| Page of an account that became a kids account stays public | Medium | Fixed in 0.2.0: hidden |
| Silent overwriting from an old window | Low | Fixed in 0.2.0 |
| Inflated numbers | Low | Accepted: numbers are informative only |
| A bad page on a good website | Medium | Accepted: reports and moderation |
