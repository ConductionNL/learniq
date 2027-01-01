# Delta for portable-learning-record

## ADDED Requirements

### Requirement: My learning record is a declared detail page

The page `MyLearningRecordView` on `/learning-records/me` SHALL be declared in the manifest as a `type: "detail"` page over `GET /api/learning-records/me` as a singleton endpoint record, with no hand-written page component of its own. Every function the previous page offered SHALL stay reachable from it with the same rights check.

#### Scenario: The page is declared, not hand-written

- **GIVEN** the page `MyLearningRecordView` on `/learning-records/me`
- **WHEN** it loads
- **THEN** the manifest declares it as a detail page with an endpoint source and aggregate widgets plus export and share panels, and `MyLearningRecordView` is no longer a routed `type: "custom"` page

#### Scenario: Every function stays reachable

- **GIVEN** any function the old page offered: the aggregate figures, generating an export with its coverage report and download link, creating a share with a mandatory expiry, listing and revoking shares
- **WHEN** the new page is live
- **THEN** each is reachable from the page, with the same rights check as before
