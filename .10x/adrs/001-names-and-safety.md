# ADR-001: Names outlive pages, and links are checked by protective DNS

**Status:** Accepted · **Date:** 2026-12-29 · **Feature:** link-pages

## Context
Addresses are printed as QR codes. In 0.1.0 a renamed or deleted page freed its name at once, so somebody else could take over printed codes. Links were checked only for form, not for danger.

## Decision
1. A small table `avl_names` remembers used names. The last 3 old names of a page redirect to it. The names of a deleted page stay reserved for their owner for 90 days.
2. Website names are checked with Cloudflare's protective DNS on saving and again by the daily task (200 pages a day). No key, no visitor data. No answer means the link is allowed.

## Alternatives considered
| Alternative | Why not |
| --- | --- |
| Never free a name | Good names would be blocked for ever |
| Google Safe Browsing | Needs a key; the free version is for non-commercial use only |
| A downloaded block list | Large, must be kept fresh on shared hosting |
| Refuse when the check has no answer | A broken connection would stop everybody from saving |

## Consequences
- Good: printed codes are safe; pages cannot link to known scams.
- Bad: DNS knows whole websites, not single pages on a good website. Reports and moderation are still needed.
- Risk: a wrong block. Members see why; the site owner can switch the check off.
