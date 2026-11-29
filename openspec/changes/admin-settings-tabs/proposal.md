# Proposal: admin-settings-tabs

## Why

The fleet admin page pattern (hydra change `admin-settings-tabs`, hydra#797, ADR-004 Settings amended 29 Nov 2026) makes every app's admin page one `CnAdminSettingsShell` with tabs: the board look, the underline strip, the open tab in the address fragment, only the open tab mounted, the version card first. Learniq's page already draws a strip (board LqInstellingen) but as folder tabs with every panel mounted, the open tab in `?tab=`, and no General tab: the version card and the app settings of LqAppInstellingen sat on the Menu tab, and the action matrix that LqBeheerRechten draws as its own Actierechten tab sat there too. Row 6 of the hydra adoption table.

## What changes

- The strip opens on **General** (`general`): the version card and the app settings (OpenRegister, AI features, Credential signing, Processing activity register, Privacy governance, certificate signing), as LqAppInstellingen draws them.
- **Menu** (`menu`) holds only the menu structure; the ten existing tabs keep their ids; **Action authorization** (`action-rights`, Actierechten) is the strip's last tab, as LqBeheerRechten draws it.
- The shell gets `tabsVariant="underline"`, `tabInFragment` and `lazyTabs`; `@conduction/nextcloud-vue` is raised to `^2.259.0`, the first release with `tabInFragment`.
- Old links (`?tab=<id>`, `#section-<id>`) are rewritten once to `#<id>`, so a bookmarked link opens its tab. The settings links in `lib/Settings/connections.json` become `/settings/admin/learniq#<id>`.

## Not in this change

- The board amendment of LqAppInstellingen (it draws its sections as a page of their own, without the strip); the code follows the hydra table and the LqInstellingen strip.
