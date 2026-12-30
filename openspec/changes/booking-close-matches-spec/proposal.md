# A conference round closes its booking window by itself

The spec said the round moves to `booking-closed` by itself, while the register only notified the coordinators to close it by hand. Ruben decided on 28 Dec 2026 that it closes automatically through a scheduled transition. OpenRegister now supports `firesAt` on a lifecycle transition (openregister#20745), so `close-booking` declares `firesAt: "bookingClosesAt"` and the notification fires on the transition instead of on a date filter.
