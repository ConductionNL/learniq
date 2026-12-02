# Example accounts declare their email address

## Why

Ruben (2 Dec 2026, WORKSPACE TYPES part 2): the workspace-demo `education` setup (Zuiddrecht College) comes with mail. The demo's mailbox seeder (workspace-demo base/mail/seed-mailboxes.sh) gives a Mail account to the Nextcloud user whose email address matches a mailbox folder. The accounts learniq's example sets create had no address, so no school account could get a mailbox.

## What changes

- `ExampleAccountProvisioner` writes a declared `email` on an account that has none; an address of its own is kept.
- The vo declaration (Zuiddrecht College) gives its 18 accounts fictitious addresses: staff and pupils on `zuiddrechtcollege.example`, the parent on `mail.example`.
