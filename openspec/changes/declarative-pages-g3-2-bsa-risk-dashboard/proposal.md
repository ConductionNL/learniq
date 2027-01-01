# BSA risk dashboard as a manifest index

The page `BsaRiskDashboard` on `/study-progress/risk-dashboard` stops being a custom Vue view. It is an index page over the `bsa-progress-flag` schema, opened on the open flags, with a Draft warning row action that opens the warning form for the flagged learner.

Kept from the old view: the list of open flags with learner, academic year, EC earned and EC required at the check, the flagged date, and the link that carries learner, programme, academic year and flag id into the new warning. The menu card and its visibility rules are unchanged.

One difference: the open filter is a default filter the reader can clear, where the old view always hid the other flags.
