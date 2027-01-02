## Why

`LearningRecordShareVerifyView` was a hand-written `type: "custom"` page with its own fetch and denial labels. The verify endpoint now answers every denial as a 404 with a reason on a public route, and the detail page can show that reason, so the page becomes manifest config and shares the fleet's header and cards.

## What changes

- `LearningRecordShareVerifyView` (`/learning-record-shares/:id/verify`) is a public (`mode: "public"`) detail page over the endpoint source `GET /api/learning-record-shares/{id}/verify`. The issuer and the generation time are stat tiles, the full record is a data widget.
- `notFoundReasons` says the text for each denial reason (unknown, revoked, expired, unreadable) and a default for any other.
- The Vue view, its registry entry and its card-count test entry are deleted.
- `@conduction/nextcloud-vue` is bumped to 2.313.0-dev.108, the build that carries `notFoundReasons`.

## Spec

Capability: `navigation`. See `specs/navigation/spec.md`.
