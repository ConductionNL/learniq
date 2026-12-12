## ADDED Requirements

### Requirement: Learniq's own conformance record shows every WCAG 2.1 A and AA criterion as passing

Learniq MUST ship a conformance record for its own screens with a result for every WCAG 2.1 level A and AA criterion. Each criterion MUST read `pass` or `not-applicable`, with the method and an evidence reference, so the published statement can say the product is fully compliant.

#### Scenario: A procurement officer reads learniq's conformance

- **GIVEN** a fresh learniq install
- **WHEN** a procurement officer opens the conformance table
- **THEN** every level A and AA criterion reads `pass` or `not-applicable` with its method, evidence reference and date
- **AND** no criterion reads `fail` or `not-tested`

### Requirement: A video material carries its captions

A Material of kind `video` MAY name a WebVTT captions file (`captionsUrl`) and its language (`captionsLanguage`, a BCP 47 tag, default `nl`). The lesson player MUST render a named captions file as a `<track kind="captions">` that is on by default, so the video meets WCAG 2.1 SC 1.2.2 (captions, prerecorded). A material without a captions file MUST render no track.

#### Scenario: A learner who cannot hear the video reads its captions

- **GIVEN** a lesson with a media block whose video material names `captionsUrl` `https://media.example.org/les1.nl.vtt` and no language
- **WHEN** the learner opens the lesson in the lesson player
- **THEN** the video carries a captions track with that source, language `nl` and the label "Captions (nl)", switched on by default

#### Scenario: A video without a captions file

- **GIVEN** a video material without `captionsUrl`
- **WHEN** the learner opens its lesson
- **THEN** the video renders without a track

### Requirement: A video material carries a transcript and a described version

A Material MAY name a transcript (`transcriptUrl`): a text version of what is said and shown. A Material of kind `video` MAY also name a version with audio description (`describedVersionUrl`). The lesson player MUST link each one it names under the material, so a learner who cannot hear or see the video reaches its content (WCAG 2.1 SC 1.2.1 and 1.2.3, media alternative, and 1.2.5, audio description). A material that names neither MUST render no link.

#### Scenario: A learner who cannot see the video opens the described version

- **GIVEN** a lesson with a media block whose video material names `transcriptUrl` `https://media.example.org/les1.html` and `describedVersionUrl` `https://media.example.org/les1.ad.mp4`
- **WHEN** the learner opens the lesson in the lesson player
- **THEN** under the video are the links "Transcript" and "Version with audio description" to those addresses, in that order

#### Scenario: A video without alternatives

- **GIVEN** a video material without `transcriptUrl` and `describedVersionUrl`
- **WHEN** the learner opens its lesson
- **THEN** no link is drawn under the video
