---
kind: code
---

# An administrator gives a user a timetable feed address from the command line

## Why

The education demo (Zuiddrecht College, workspace-demo part 2) subscribes each person's Nextcloud calendar "Lesrooster" to their learniq timetable feed. Today the only way to get a feed address is the user's own `POST /api/timetable/feed`, so the seed has to sign in as each user and call REST. Every other education seed step is a single `occ` call.

## What changes

- New command `occ learniq:timetable:feed-address <uid> [--base-url=URL] [--webcal]`: issues a new token through the existing `TimetableFeedTokenService` (same replace-on-issue rule as the user's reset) and prints the address on one line.
- No change to the feed, the token storage or the controller.
