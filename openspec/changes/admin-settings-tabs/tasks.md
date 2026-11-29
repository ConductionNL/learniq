# Tasks: admin-settings-tabs

## 1. Admin page

- [x] 1.1 `AdminRoot.vue`: General first (version card, `LearniqSettings`, `CertificateSettingsSection`), Menu holds the menu structure, Action authorization last (`action-rights`); `tabsVariant="underline"`, `tabInFragment`, `lazyTabs`; `@conduction/nextcloud-vue` `^2.259.0`.
- [x] 1.2 `adminTabAddress.js`: an old `?tab=<id>` or `#section-<id>` address becomes `#<id>` before the shell reads it; `created()` opens that tab.
- [x] 1.3 `lib/Settings/connections.json` settings links point at `#<id>`; `ConnectionsDeclarationTest` checks the tab and its `section-<id>` anchor.
- [x] 1.4 node test `tests/unit-js/adminSettingsTabs.test.mjs` on the tab list, the panels, the shell props, the path and the address rewrite.

## 2. Verification

- [x] 2.1 Playwright `tests/e2e/admin-settings-tabs.spec.ts` on `#menu` (open, reload, back to General), the old `?tab=` link, axe (WCAG 2.1 A/AA) on the page: 3/3 green live on a sandbox Nextcloud 34 (29 Nov 2026); `action-authorization.spec.ts` on `#action-rights` 2/2 green.
- [ ] 2.2 Pixel pass against LqInstellingen / LqBeheerRechten and the settings-floor speed check on the reference stack.
