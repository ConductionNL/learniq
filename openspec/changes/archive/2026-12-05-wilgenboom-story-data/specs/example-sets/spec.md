## ADDED Requirements

### Requirement: The po set holds what the guardian boards show

The po example set MUST hold a gym lesson for groep 7 on the story's day at 13.15 uur, in the gym, on the gym course, so a child card and the child page can say "Gym om 13.15 uur". The photographer's event MUST read "In de ochtend, voor het uitje.", as the Detail board.

#### Scenario: Vera's group has gym on the story's day
- **GIVEN** the po set is loaded in the week of its story
- **WHEN** the guardian's child page reads groep 7's sessions of today
- **THEN** one of them is "Gym" from 13.15 to 14.00 uur in the Gymzaal
- @e2e exclude seed data, covered by PHPUnit `WilgenboomStoryDataTest`; the rendered line waits on the card declaration (lane FIX-L)

### Requirement: The child page says where the child is today and what comes next

The guardian's child page MUST open, under its two buttons, with a line from the child card's own status and the first lesson of the child's groups that starts later today: "Vera is vandaag op school. Om 13:15 uur heeft Vera Gym." A lesson MUST carry the pupils of its group (`learnerRefs`, stamped by the server as on an assignment, never projected), so the guardian reads only her own children's lessons.

#### Scenario: Thursday morning
- **GIVEN** the po set is loaded and no absence report covers Vera today
- **WHEN** Fatima opens Vera's page at 10:00 on the story's day
- **THEN** it reads "Vera is vandaag op school. Om 13:15 uur heeft Vera Gym."
- @e2e exclude live-checked (NC34 + PostgreSQL 16, DigiD stub); PHPUnit `ParentRecordPageTest`, `AssignmentLearnerRefsStampTest`, portaliq `tests/site-today-line.spec.mjs`
