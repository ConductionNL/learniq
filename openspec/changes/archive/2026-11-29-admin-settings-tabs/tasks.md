# Tasks: admin-settings-tabs

## 1. Admin page

- [x] 1.1 `AdminRoot.vue`: General first (version card, `LearniqSettings`, `CertificateSettingsSection`), Menu holds the menu structure, Action authorization last (`action-rights`); `tabsVariant="underline"`, `tabInFragment`, `lazyTabs`; `@conduction/nextcloud-vue` `^2.259.0`.
- [x] 1.2 `adminTabAddress.js`: an old `?tab=<id>` or `#section-<id>` address becomes `#<id>` before the shell reads it; `created()` opens that tab.
- [x] 1.3 `lib/Settings/connections.json` settings links point at `#<id>`; `ConnectionsDeclarationTest` checks the tab and its `section-<id>` anchor.
- [x] 1.4 node test `tests/unit-js/adminSettingsTabs.test.mjs` on the tab list, the panels, the shell props, the path and the address rewrite.

## 2. Verification

- [x] 2.1 Playwright `tests/e2e/admin-settings-tabs.spec.ts` on `#menu` (open, reload, back to General), the old `?tab=` link, axe (WCAG 2.1 A/AA) on the page: 3/3 green live on a sandbox Nextcloud 34 (29 Nov 2026); `action-authorization.spec.ts` on `#action-rights` 2/2 green.
- [x] 2.2 Pixel pass against LqSettings / LqAdminPermissions and the settings-floor speed check on the reference stack. Sandbox reference stack (nginx, php-fpm, MariaDB, Redis), NC 34.0.6, OpenRegister main, 29 Nov 2026. Pixel: the strip drew as filled pill buttons because `templates/settings/admin.php` did not link `css/nextcloud-vue.css` (dropped from the bundle in #2846); linked now, pinned in `adminSettingsTabs.test.mjs`. With the library CSS in place axe found the version card's support mail links set apart by colour only (link-in-text-block, 1.14:1), so `AdminRoot.vue` underlines them; `admin-settings-tabs.spec.ts` 3/3 and `action-authorization.spec.ts` 2/2 green again on the reference stack. General / Menu / Action authorization then match the boards in structure and order (the boards still draw folder tabs and no General tab, the proposal's board amendment; the tab count badges and the matrix save bar of LqAdminPermissions are board items outside this change). Speed: `Admin settings` added to `tests/performance/budget.json` with the Sharing floor; three runs of five loads, all within budget: total 738/638/644 ms vs limit 809/855/803 ms, first content 412/420/408 ms vs 594/614/594 ms.
