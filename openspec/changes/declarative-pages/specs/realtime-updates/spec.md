## MODIFIED Requirements

### Requirement: Store-backed app-local detail views MUST subscribe to live object updates

App-local detail views resolving an OpenRegister object through the shared library object store MUST subscribe to `or-object-{uuid}` via `objectStore.subscribe(type, uuid)` while the object is displayed, and MUST release the subscription when another object is resolved or the view is destroyed. Events are refetch hints only — the view MUST NOT apply event payloads directly, but re-render from the store's refetched object cache. A manifest `type: "detail"` page gets this from the shared detail page, which subscribes to the record it loaded unless its config says `subscribe: false`; such a page declares nothing for it.

#### Scenario: Regulation detail refreshes when the regulation changes elsewhere

@e2e exclude the subscription is the shared detail page's own (nextcloud-vue CnPageRenderer and CnDetailPage, tested there); tests/unit-js/regulationDetailPage.test.mjs asserts the RegulationDetail page is a detail page that does not opt out

- **GIVEN** the RegulationDetail page is open on a regulation
- **WHEN** that regulation object is updated by another session
- **THEN** the shared detail page's subscription refetches it and the page re-renders from the fresh data without a manual reload

#### Scenario: Subscription is re-scoped on slug change and released on unmount

@e2e exclude subscription bookkeeping is internal state of the shared detail page, tested in nextcloud-vue

- **GIVEN** the RegulationDetail page holds a live object subscription
- **WHEN** the route slug resolves to a different regulation, resolution fails (not found), or the page is left
- **THEN** the shared detail page releases the previous subscription
