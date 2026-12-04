# Tasks

- [x] 1. `createSubmission`: submitLabel "Hand in", `followUp` {handIn, studentSubmissions, "Keep as draft", note}.
- [x] 2. Register: submission 0.7.0 with `learnerNote` (string, nullable, maxLength 2000); register 0.99.0.
- [x] 3. The form asks "Explanation" (optional, large); `studentSubmissions` projects it; PortalFieldWords names it.
- [x] 4. PortalLabelTranslator: `followUp` is a nested context whose `skipLabel` and `note` a reader sees.
- [x] 5. en/nl strings: "Keep as draft" -> "Bewaren als concept", the note, the field description.
- [x] 6. Unit tests: HandInFormKeepsADraftTest; the student manifest golden re-recorded.
