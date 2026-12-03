# Tasks: notices-name-their-sender-and-link-their-action

- [x] **T1**: The returned bpv week names its sender and links "Uren aanpassen" (`studentHourReturns`: `senderRoleField: senderLine`, `actionField: returnAction`). Done in learniq#3000.
- [x] **T2**: The mentor-talk invitation as a pupil inbox notice: collection over `conference-invitation` (rounds with `pupilMayBook`), sender line of the mentor, `actionField` to `studentPickATime` ("Kies een tijd"); PHPUnit for the projection and the manifest golden (board vaartveld/Berichten). Done: `studentConferenceNotices`; the round carries `invitationSubject`/`invitationText`/`invitationSender`, ConferenceInvitations copies them with `noticeAt` and writes `noticeAction` (ConferenceRound 0.4.0, ConferenceInvitation 0.3.0, register 0.100.0); spec requirement 'A pupil reads her mentor-talk invitation in her messages'; checked live on the vo set.
- [ ] **T3**: The academy enrolment notices as records, if they are not records yet: text, sender, enrolment, time; PHPUnit
- [ ] **T4**: The participant inbox collection over them: `senderRoleField` ("Rob Maas, administratie"), `aboutField` (the enrolment number), `aboutLinkField` (the enrolment page); PHPUnit and manifest golden (board warmtepompacademie/Berichten)
- [ ] **T5**: Spec delta in `openspec/specs/portal-contribution/spec.md` with scenarios and `@e2e` lines; Dutch and English strings
- [ ] **T6**: Live check against the two boards
