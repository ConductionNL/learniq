# Tasks: wilgenboom-story-data

- [x] **T1**: groep 7's gym lesson on the story's day (po.py `add_story`)
- [x] **T2**: the photographer's short line
  - PHPUnit `WilgenboomStoryDataTest`; `python3 scripts/example-sets/po.py --check` exit 0
- [ ] **T3**: lane FIX-L declares the child card's "today" line and the child page's strip on this lesson
  BLOCKED 2026-12-05 (app lane learniq): the boards moved the line. Detail now reads "Vera is vandaag op school. Om 13:15 uur heeft ze gym." in the child's status line, and MyOverview lists "Gym groep 7" in the agenda. The guardian has no collection over lessons, and portaliq's child status (`childStatus`: label/otherLabel) has no field for the next lesson; declaring it needs that portaliq capability first (portaliq, not learniq).
