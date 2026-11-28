# Tasks: example-portal-declares-its-site

- [x] **T1**: `ExamplePortalDeclarations` reads `lib/Settings/portals/<set>.json`; declarations for po, vo, mbo, training from the boards
  - PHPUnit `ExamplePortalDeclarationsTest`, `ExamplePortalProvisionerTest::testEveryDesignedSchoolDeclaresItsSite`
- [x] **T2**: `ExamplePortalProvisioner` writes portal, menus, pages and news once; fills empty portal fields; leaves an older set's portal alone
  - PHPUnit `ExamplePortalProvisionerTest`
- [x] **T3**: `ExampleThemeResolver`: designed theme when thematiq ships it, else the fallback
  - PHPUnit `ExamplePortalProvisionerTest`
- [x] **T4**: `ExampleAccountProvisioner` and `occ learniq:example-set:load <set> [--no-accounts]`
  - PHPUnit `ExampleAccountProvisionerTest`
- [x] **T5**: live: load a set on a second portal slug on the shared instance, and the four sets on the fresh spin-up
  - Run 28 Nov 2026 on a fresh sandbox (Nextcloud 34, MariaDB, Redis, OpenRegister main, portaliq and learniq development) that already held portaliq's Zuiddrecht example site and the `demo` portal: `occ learniq:example-set:load` po, vo, mbo and training each created their own portal next to them (wilgenboom 16 pages / 8 news, vaartveld 15 / 1 event / 6, esdoornveen 16 / 4, warmtepompacademie 11; 5, 17, 6 and 6 accounts), with the fallback themes (thematiq not installed). Signed out, each site renders its own header and menu in Chromium; the Zuiddrecht portal is unchanged. Loading po again: portal unchanged, every menu, page, news item and account kept, nothing created.
  - Portal accounts for vo (1), mbo (3) and training (1) wait for the portal's organisation on a fresh instance, as the command says ("set it, then load the set again"); po names none.
