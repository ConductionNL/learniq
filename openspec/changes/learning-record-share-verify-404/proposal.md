# The share verify endpoint answers a denial as 404 with its reason

## Why

The page that checks a shared learning record becomes a public detail page (learniq#4633). A detail page shows its not-found state on a 404 and needs the reason to say why the share cannot be verified. Today the endpoint answers a refused share as 200 with `{ valid: false, reason }`, and the page URL is only a route of the signed-in app.

## What changes

- `GET /apps/learniq/api/learning-record-shares/{id}/verify` answers every denial as 404 with `{ reason }`, where reason is `expired`, `revoked`, `unreadable` (no export, no readable bundle, or a signature that does not verify) or `unknown` (no such share). A valid share still answers 200 with the bundle.
- A public page route `/apps/learniq/learning-record-shares/{id}/verify` (`#[PublicPage]`, before the SPA catch-all) loads without a session, as `/verify/{id}` does for a certificate.
- The current verify view reads the reason from the 404 so it keeps working until learniq#4633 replaces it.

## Impact

`LearningRecordShareVerifyController`, a new `LearningRecordShareVerifyPageController`, `appinfo/routes.php`, `LearningRecordShareVerifyView.vue`. The answer for a denial changes from 200 to 404: no other caller is known in the repository.
