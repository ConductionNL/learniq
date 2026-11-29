# Tasks: board-checks-follow-the-live-week

- [x] **T1**: wilgenboom MijnOverzicht and MijnLijst checks
- [x] **T2**: warmtepompacademie Home (block order, course days from the live index), Detail (record route), Tom's and Linda's overviews read the F-gassen day
  - e2e run against :8092: Home, MijnLijst and Detail, MobielHome pass on desktop and phone
- [x] **T3**: every booking field labelled
  - PHPUnit `EmployerSitePagesTest::testAnOpenedBookingNamesEveryField`
- [x] **T4**: live: proof run 4
  - Live 29 Nov 2026 (sandbox Nextcloud 34.0.6 on MariaDB, php -S; OpenRegister main a55c0826, portaliq development 342628a, thematiq development, learniq development 3c8e557a; po, vo, mbo and training sets loaded with thematiq enabled and `default_language` nl, portals bound to `default-organisation`, stub DigiD and eHerkenning brokers): `tests/e2e/portal-design/wilgenboom.spec.ts` 16 passed / 2 skipped / 0 failed and `warmtepompacademie.spec.ts` 17 passed / 3 skipped / 0 failed, desktop and phone. Every check this change rewrote passes: wilgenboom MijnOverzicht (one task per child, Sami's and none for Vera) and MijnLijst (Afwezigheid), warmtepompacademie Home (board order, course days from the live index), MijnLijst and Detail (the booking opened by its record route, its fields in words), Tom's and Linda's overviews. The skips are by design (the phone repeats of one-time flows, and "Collega in zijn plaats" when the instance has no open course date with two employees).
