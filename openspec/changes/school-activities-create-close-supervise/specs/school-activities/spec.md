## ADDED Requirements

### Requirement: Staff must be able to create a draft activity

A holder of `activity.manage` MUST be able to create an activity with a title, a kind (club, sport, culture, trip, course or other), a target (the school, groups or children), the first day of the term and a capacity of at least one. The activity MUST be saved as a draft that names its author. A request without one of these MUST be refused with `invalid_activity` and save nothing. Optional fields (term end, sign-up deadline, description, location, consent statement, the switches for waiting list, payment, consent and photos, children per supervisor, supervisors and sessions) MUST be kept only when well formed.

#### Scenario: A teacher creates the chess club

- **GIVEN** a teacher with `activity.manage`
- **WHEN** they create "Schaakclub", kind club, for the school, starting 2026-09-07, capacity 20
- **THEN** the activity is saved with status `draft` and the teacher as author
- **AND** it shows on the Activities page as a draft

#### Scenario: An activity without a capacity is refused

- **GIVEN** a teacher with `activity.manage`
- **WHEN** they create an activity with capacity 0
- **THEN** the request is refused with `invalid_activity`
- **AND** nothing is saved

### Requirement: Staff must be able to close an activity for sign-up

A holder of `activity.manage` MUST be able to close an activity. A closed activity MUST stay visible and MUST take no new sign-ups. The Activities page MUST offer "Close for sign-up" on an open activity.

#### Scenario: The chess club closes

- **GIVEN** the open activity "Schaakclub"
- **WHEN** a teacher chooses "Close for sign-up"
- **THEN** the activity's status is `closed`
- **AND** it still shows on the Activities page

### Requirement: Changing the supervisors must give new places to the children who waited longest

A holder of `activity.manage` MUST be able to replace an activity's supervisors. When the new supervisors give more places, the children on the waiting list MUST be confirmed in the order they signed up until the places are full. Fewer supervisors MUST NOT take a place away from a child who has one.

#### Scenario: A third supervisor confirms the first child waiting

- **GIVEN** "Schaakclub" with capacity 20, 8 children per supervisor, 2 supervisors, 16 children confirmed and 2 waiting
- **WHEN** a teacher sets 3 supervisors
- **THEN** both waiting children are confirmed, the one who signed up first before the other
- **AND** the answer says 2 were promoted

#### Scenario: One supervisor less keeps every place

- **GIVEN** "Schaakclub" with 2 supervisors and 16 children confirmed
- **WHEN** a teacher sets 1 supervisor
- **THEN** all 16 children keep their place
- **AND** nobody is promoted

### Requirement: An activity that needs consent must not open without its consent text

An activity whose `consentRequired` is true and whose `consentStatement` is empty MUST NOT open: the answer MUST be 422 `no_consent_statement` and the activity MUST stay a draft. A guardian cannot agree to a permission slip without its text. This is the rule portaliq's admin applied before the staff side moved to learniq.

#### Scenario: A trip that needs consent has no text yet

- **GIVEN** a draft trip with `consentRequired: true` and no `consentStatement`
- **WHEN** a teacher opens it
- **THEN** the answer is 422 `no_consent_statement`
- **AND** the trip stays a draft
