# BSA risk dashboard as the open flags index

The risk dashboard stops being a custom Vue view. Its menu entry and Reports card now open the existing `BsaProgressFlags` index page, which lists the open `bsa-progress-flag` records by default and offers a Draft warning row action that opens the warning form for the flagged learner.

A second index page over the same schema would be a duplicate (ADR-097 decision 5, gate 68), so the former route `/study-progress/risk-dashboard` is gone; the three places that named it point at `BsaProgressFlags`.

Kept from the old view: learner, academic year, EC earned and EC required at the check, the flagged date, and the link that carries learner, programme, academic year and flag id into the new warning.

One difference: the open filter is a default filter the reader can clear, where the old view always hid the other flags. The flags page now opens on the open flags for everybody.
