## ADDED Requirements

### Requirement: An administrator gives a user a feed address from the command line

The system MUST offer `occ learniq:timetable:feed-address <uid>`, which issues a new feed address for that user exactly as the user's own reset does (any earlier address answers 404 at once) and prints it on one line, so a seed or an administrator can subscribe the user's calendar with `occ dav:create-subscription`. `--base-url` MUST build the address on a given base instead of `overwrite.cli.url`, and `--webcal` MUST print the `webcal://` form. An unknown user MUST be refused without issuing anything.

#### Scenario: A seed subscribes a pupil's calendar to her timetable

- **GIVEN** the vo example set is loaded and pupil vo-leerling-121 exists
- **WHEN** the seed runs `occ learniq:timetable:feed-address vo-leerling-121 --base-url=http://localhost` and passes the printed address to `occ dav:create-subscription vo-leerling-121 Lesrooster <address>`
- **THEN** her calendar Lesrooster carries her lessons after the subscription refreshes, and no REST call was needed

#### Scenario: An unknown user is refused

- **WHEN** an administrator runs the command for a user id that does not exist
- **THEN** the command fails with "No such user" and no token is stored
