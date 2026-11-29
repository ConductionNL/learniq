# Tasks: portal-public-index

- [x] **T1**: `PortalPublicIndex` (courses with runs, programmes, school-wide days; example-set namespace)
  - PHPUnit `PortalPublicIndexTest` over the real po, vo, mbo and training seeds together
- [x] **T2**: `getPublicIndex` on the provider; Dutch words
  - PHPUnit `PortalPublicIndexTest::testTheProviderAnswersThroughTheService`; `npm run check:l10n`
- [x] **T3**: the example portals place `nlCatalogue` and the academy's home list fills itself
  - PHPUnit `ExamplePortalDeclarationsTest`
- [x] **T8**: a page per public course and programme for portaliq `public-detail-page-for-a-provider-item`: `slug` on course and programme items, `getPublicDetail` on the provider (`PortalPublicIndex::detailFor`, `PublicItemDetail`), made from the index item only
  - PHPUnit `PortalPublicIndexTest::testACourseAndAProgrammeCarryTheirPageSlug`, `testACourseHasAPageOfItsOwn`, `testAProgrammeHasAPageOfItsOwn`, `testOnlyWhatTheIndexListsHasAPage`
- [x] **T4**: live check next to the Zoeken boards on the proof instance (after portaliq `portal-public-catalogue`)
  - Live 29 Nov 2026, twice (sandbox NC 34.0.6 + PostgreSQL 16, OpenRegister main dc43417a, portaliq development, learniq development; po, vo, mbo and training sets). `GET /api/content/catalogue` per portal: Vaartveld 16 items (tests, events, news; facets "Afdeling en leerjaar", "Toetsweek"), Esdoornveen 8 (4 programmes with "Niveau" and "Leerweg", news), the Warmtepompacademie 5 (courses with date tiles, "Start in" and "Plaats"), De Wilgenboom 12 (events and news). A search from each site's header lands on its Zoeken board's page in Dutch: "toets" on Vaartveld finds the toetsweek news, "warmtepomp" on the academy 3 courses with free places, "kerst" on De Wilgenboom finds no news (its block lists news only, as declared). Two reds fixed: Esdoornveen's header search went to `/zoeken`, a news list, while its board `esdoornveen/Zoeken` is the programme search: `headerSearch` now goes to `/opleidingen` (the `nlCatalogue` of programmes; "mechatronica" finds Mechatronica, Niveau 4, BOL and BBL). And the catalogue read in whichever language first filled portaliq's cache (English facets and kinds on a Dutch site): fixed in portaliq by keying that cache by language. Seen, not fixed: in English the weekday names stay Dutch ("Dinsdag and woensdag"). Change archived, spec synced.
- [x] **T5**: the test schedule in the index (`exam-sitting` of public exam periods: day, time, subject, room, department and year; filters); register: `exam-period.public`, `exam-period.bringList` (optional, additive)
  - PHPUnit `PortalPublicIndexTest::testAPublicTestWeekIsInTheIndexWithoutNames`
- [x] **T6**: a category on every school-day item from `school-event.kind`; Dutch words
  - `school-event.kind` gains `holiday`, `day-off` and `parent-evening`; items carry `category` and `categoryLabel` (PHPUnit `PortalPublicIndexTest::testEverySchoolDayCarriesItsCategory`)
- [x] **T7**: vo example set: toetsweek 1 public, with the 4 havo sittings of the Editor board; po: the year's holidays and study days
  - po: herfst- and kerstvakantie added, the Ouderavond is a `parent-evening`; vo: toetsweek 1 (9 to 13 November) `public` with the 4 havo sittings (Nederlands, Wiskunde A, Engels, Geschiedenis), from `scripts/example-sets/vo.py`

