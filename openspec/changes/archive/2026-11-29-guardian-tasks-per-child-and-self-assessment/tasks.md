# Tasks: guardian-tasks-per-child-and-self-assessment

- [x] **T1**: `conference-invitation` schema, `ConferenceInvitations`, `ConferenceInvitationSync` (wired in `ConferenceListenerRegistrar`), `BackfillConferenceInvitations` (info.xml)
  - PHPUnit `ConferenceInvitationsTest`, `ConferenceInvitationSyncTest`
- [x] **T2**: po seeds through the generator, in step with the service
  - PHPUnit `ConferenceInvitationsTest::testTheSeededInvitationsAreWhatTheServiceWrites`
- [x] **T3**: `parentConferenceInvitations`, the overview task with `childName` and `titleTemplate`, the `parentPickATime` page, `titleTemplate` translated
  - PHPUnit `GuardianTasksAndSelfAssessmentTest`, `GuardianSitePagesTest`, `PortalLabelTranslatorTest`, `ParentRecordPageTest`
- [x] **T4**: `fillInSelfAssessment` on `studentWorkProcesses`
  - PHPUnit `GuardianTasksAndSelfAssessmentTest::testSheFillsInOnlyHerOwnEstimate`, `PortalRowActionConditionsTest`
- [x] **T5**: `studentSelfAssessment` and the "Volgende stap" button
  - PHPUnit `GuardianTasksAndSelfAssessmentTest::testTheNextStepOpensHerSelfAssessment`
- [x] **T6**: the warning in `NotificationRecipientGroupsAreDeclaredTest`
- [x] **T7**: live: proof run 3
  - Live 29 Nov 2026 (sandbox NC 34.0.6 + PostgreSQL 16, OpenRegister main, portaliq and learniq development; po and mbo sets). De Wilgenboom: Fatima Hulstkamp's overview (signed in through a stub DigiD broker) reads the task "Kies een tijd voor het oudergesprek van Sami, uiterlijk 4 december", with the child named. Esdoornveen: on Milan de Groot's placement the "Volgende stap" card (Tussenbeoordeling op dinsdag 1 december) carries "Zelfbeoordeling afmaken", which opens his self-assessment of the placement; there every work process has its hours and "Nu invullen", and saving "Goed" for B1-K1-W2 turns its estimate from Voldoende into Goed. Change archived, specs synced.
