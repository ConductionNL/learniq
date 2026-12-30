# school-activities Specification

## Purpose
The staff side of a school's term-long activities (a club, a sport, a trip): how many places an activity has, who is coming, who may not be photographed, and who was there each week. Guardians sign up on the school's portal (portaliq); staff run the activity in learniq on board `learniq/LqActivities` (decision 286). The records stay in portaliq's register and are read and written through OpenRegister.

## Requirements

### Requirement: Staff MUST set an activity's places by capacity and supervision

A term-long activity SHALL have places equal to the lower of its `capacity` and the number of distinct supervisors times `childrenPerSupervisor`. When `childrenPerSupervisor` is 0 or absent, the places SHALL be the capacity alone. Staff SHALL see the places on the activity in learniq. Staff SHALL NOT be able to open an activity that has no place: the answer SHALL be 422 `no_places` and the activity SHALL stay a draft.

#### Scenario: Supervision caps the places

<!-- @e2e exclude covered by ActivityPlacesTest::testSupervisionCapsThePlaces (phpunit) -->

- **GIVEN** an activity with `capacity: 20`, two supervisors and `childrenPerSupervisor: 8`
- **WHEN** staff open the activity in learniq
- **THEN** the activity SHALL show 16 places

#### Scenario: An activity without enough supervision does not open
@e2e exclude {a staff refusal; asserted by a controller test when the staff page is built}

- **GIVEN** a draft activity with `childrenPerSupervisor: 8` and no supervisors
- **WHEN** staff open it
- **THEN** the answer SHALL be 422 `no_places`
- **AND** the activity SHALL stay a draft

### Requirement: Where photos are taken, the staff roster MUST show each child's photo consent

When an activity has `photosTaken: true`, every child on its staff roster SHALL carry a photo consent mark, read from the signing guardian's consent for that child (purpose `news`, the channel school photos are shared through). An absent consent SHALL read as no consent. When `photosTaken` is false, the roster SHALL show no photo consent mark.

#### Scenario: The supervisor sees who may not be photographed

<!-- @e2e exclude covered by SchoolActivityStaffTest::testTheRosterShowsPhotoConsent and ::testASignupWithoutGuardianHasNoPhotoConsent (phpunit) -->

- **GIVEN** an activity with `photosTaken: true` and two confirmed children, one with photo consent on file and one without
- **WHEN** staff open the roster in learniq
- **THEN** the first child SHALL show photo consent yes
- **AND** the second SHALL show photo consent no

### Requirement: Staff MUST be able to mark attendance per session

Staff SHALL be able to mark a child `present`, `absent` or `excused` for one of the activity's declared sessions, only for a child with a confirmed place. A second mark for the same session and child SHALL update the first. An unknown session, a child without a confirmed place and an unknown status SHALL each be refused with 422 and nothing written.

#### Scenario: A second mark corrects the first
@e2e exclude {an upsert on stored rows; asserted by a unit test when the staff page is built}

- **GIVEN** a child marked `absent` for session `week-3`
- **WHEN** staff mark the same child `present` for `week-3`
- **THEN** exactly one attendance row SHALL exist for that child and session, reading `present`

#### Scenario: A waitlisted child cannot be marked present
@e2e exclude {a staff refusal; asserted by a unit test when the staff page is built}

- **GIVEN** a waitlisted child
- **WHEN** staff mark that child present
- **THEN** the answer SHALL be 422 `not_confirmed`
- **AND** nothing SHALL be written

### Requirement: Staff must be able to create a draft activity

A holder of `activity.manage` MUST be able to create an activity with a title, a kind (club, sport, culture, trip, course or other), a target (the school, groups or children), the first day of the term and a capacity of at least one. The activity MUST be saved as a draft that names its author. A request without one of these MUST be refused with `invalid_activity` and save nothing. Optional fields (term end, sign-up deadline, description, location, consent statement, the switches for waiting list, payment, consent and photos, children per supervisor, supervisors and sessions) MUST be kept only when well formed.

#### Scenario: A teacher creates the chess club

<!-- @e2e exclude covered by SchoolActivityPlanningTest::testCreateSavesADraft (draft, authored by the teacher), ActivityDraftTest::testAFullBodyIsADraft (Schaakclub, club, 2026-09-07, capacity 20) and SchoolActivityPlanningControllerTest::testCreateIsAuthoredByTheSessionUser (phpunit) -->

- **GIVEN** a teacher with `activity.manage`
- **WHEN** they create "Schaakclub", kind club, for the school, starting 2026-09-07, capacity 20
- **THEN** the activity is saved with status `draft` and the teacher as author
- **AND** it shows on the Activities page as a draft

#### Scenario: An activity without a capacity is refused

<!-- @e2e exclude covered by SchoolActivityPlanningTest::testAnInvalidDraftSavesNothing, ActivityDraftTest::testABrokenBodyIsRefused with capacity zero and SchoolActivityPlanningControllerTest::testAnInvalidDraftIs400 (phpunit) -->

- **GIVEN** a teacher with `activity.manage`
- **WHEN** they create an activity with capacity 0
- **THEN** the request is refused with `invalid_activity`
- **AND** nothing is saved

### Requirement: Staff must be able to close an activity for sign-up

A holder of `activity.manage` MUST be able to close an activity. A closed activity MUST stay visible and MUST take no new sign-ups. The Activities page MUST offer "Close for sign-up" on an open activity.

#### Scenario: The chess club closes

<!-- @e2e exclude covered by SchoolActivityPlanningTest::testCloseWritesClosed and SchoolActivityPlanningControllerTest::testCloseAnswers (phpunit) -->

- **GIVEN** the open activity "Schaakclub"
- **WHEN** a teacher chooses "Close for sign-up"
- **THEN** the activity's status is `closed`
- **AND** it still shows on the Activities page

### Requirement: Changing the supervisors must give new places to the children who waited longest

A holder of `activity.manage` MUST be able to replace an activity's supervisors. When the new supervisors give more places, the children on the waiting list MUST be confirmed in the order they signed up until the places are full. Fewer supervisors MUST NOT take a place away from a child who has one.

#### Scenario: A third supervisor confirms the first child waiting

<!-- @e2e exclude covered by SchoolActivityPlanningTest::testAThirdSupervisorConfirmsTheChildrenWhoWaitedLongest (phpunit) -->

- **GIVEN** "Schaakclub" with capacity 20, 8 children per supervisor, 2 supervisors, 16 children confirmed and 2 waiting
- **WHEN** a teacher sets 3 supervisors
- **THEN** both waiting children are confirmed, the one who signed up first before the other
- **AND** the answer says 2 were promoted

#### Scenario: One supervisor less keeps every place

<!-- @e2e exclude covered by SchoolActivityPlanningTest::testOneSupervisorLessKeepsEveryPlace (phpunit) -->

- **GIVEN** "Schaakclub" with 2 supervisors and 16 children confirmed
- **WHEN** a teacher sets 1 supervisor
- **THEN** all 16 children keep their place
- **AND** nobody is promoted

### Requirement: An activity that needs consent must not open without its consent text

An activity whose `consentRequired` is true and whose `consentStatement` is empty MUST NOT open: the answer MUST be 422 `no_consent_statement` and the activity MUST stay a draft. A guardian cannot agree to a permission slip without its text. This is the rule portaliq's admin applied before the staff side moved to learniq.

#### Scenario: A trip that needs consent has no text yet

<!-- @e2e exclude covered by SchoolActivityStaffTest::testAnActivityNeedingConsentDoesNotOpenWithoutItsText (phpunit: no_consent_statement, the trip stays a draft) -->

- **GIVEN** a draft trip with `consentRequired: true` and no `consentStatement`
- **WHEN** a teacher opens it
- **THEN** the answer is 422 `no_consent_statement`
- **AND** the trip stays a draft
