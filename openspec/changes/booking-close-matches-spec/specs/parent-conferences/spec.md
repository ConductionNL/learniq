## MODIFIED Requirements

### Requirement: A booking window closes by itself at its time

A new booking MUST be refused once `ConferenceRound.bookingClosesAt` has passed. The round MUST also move from `booking-open` to `booking-closed` by itself at that moment, because the `close-booking` transition declares `firesAt: "bookingClosesAt"`. The `bookingAutoClosed` notification fires on that transition and tells the `coordinators` group.

#### Scenario: Booking closes automatically at the declared close time

- **GIVEN** a `ConferenceRound` in `booking-open` with `bookingClosesAt` in the past
- **WHEN** the declared time passes
- **THEN** the round moves to `booking-closed` without a coordinator
- @e2e exclude no screen: the move is made by the timer sweep; asserted by ConferenceRoundBookingCloseRegisterTest (phpunit)
