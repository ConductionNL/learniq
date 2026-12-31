## ADDED Requirements

### Requirement: The regulation detail page is a declared detail page found by its slug

The page `RegulationDetail` on `/compliance/regulations/:slug` MUST be a manifest `type: "detail"` page on the
`Regulation` schema with `lookupField: "slug"`, so a readable link such as `/compliance/regulations/AVG` finds
the regulation whose own `slug` is `AVG` when the usual id, uuid, `@self.slug` or `@self.uri` read finds nothing.
Its widgets (the rule's data, the overview counts, the attestations, external training and mandatory courses that
cite the slug, and the related panel) and its history sidebar MUST stay as declared, and no custom component MUST
serve the route.

#### Scenario: A business-slug link opens the regulation

@e2e tests/e2e/visual/pages.visual.spec.ts

- **GIVEN** the regulation `AVG` shipped by the register
- **WHEN** a signed-in user opens `/compliance/regulations/AVG`
- **THEN** the shared detail page shows that regulation with its declared widgets, and no not-found state

#### Scenario: A link to no regulation shows the shared not-found state

@e2e exclude the not-found branch is the shared detail page's own (nextcloud-vue resolveDetailRecord, tested there); tests/unit-js/regulationDetailPage.test.mjs asserts the page declares the lookup

- **GIVEN** no regulation whose id, uuid or `slug` is `NOPE`
- **WHEN** a signed-in user opens `/compliance/regulations/NOPE`
- **THEN** the shared not-found state renders
