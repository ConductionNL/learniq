## ADDED Requirements

### Requirement: A confirmed booking asks shillinq for its invoice

When a company's course booking becomes confirmed and carries no invoice yet, learniq MUST ask shillinq, which owns the invoice, for one invoice through shillinq's contribution raise: the chargeable is the booking, the amount is the places booked times the course price excluding VAT, the course's VAT rate goes with it, and the company is the debtor through its contact person's e-mail address. learniq MUST store only shillinq's answer on the booking: the invoice id as `invoiceRef` and `invoiceStatus` `open`. A booking whose course has no price, whose company has no e-mail address, or whose school has no shillinq administration MUST ask nothing and stay without an invoice; a refused raise MUST be logged and MUST NOT stop the booking from being re-derived, so a later re-derivation asks again. A booking that carries an `invoiceRef` MUST NOT ask again.

#### Scenario: Three places on F-gassen
- **GIVEN** Jansen Installatietechniek booked 3 places on F-gassen, priced 450 excluding 21% VAT
- **WHEN** the planner confirms the places
- **THEN** shillinq is asked once for an invoice of 3 x 450 with VAT rate 21, addressed to Jansen Installatietechniek at Linda's e-mail address
- **AND** the booking carries the invoice's id as `invoiceRef` and `invoiceStatus` `open`
- @e2e exclude server-side hand-off to shillinq, no screen in this task; covered by `BookingInvoiceRequestTest::testAConfirmedBookingAsksForOneInvoiceAndKeepsItsReference` and `EmployerBookingRestampJobTest::testAStoredBookingIsHandedToTheInvoiceRequest`

#### Scenario: No price, no invoice
- **GIVEN** a confirmed booking on a course without a price
- **WHEN** the booking is re-derived
- **THEN** shillinq is not asked and the booking stays without `invoiceRef`
- @e2e exclude server-side; covered by `BookingInvoiceRequestTest::testNothingIsAskedWithoutAPriceADebtorOrAnAdministration`

### Requirement: An employer reads the invoices of her bookings

The employer MUST read the invoices of her own company's bookings on the portal, with the invoice number, the line (participants times the course), the due date, the status in words and the document, and MUST be able to pay them. Shillinq, which owns the invoice, serves them to the `employer` audience in its own contribution ("Facturen"), scoped by the company the eHerkenning session signs in for (`session.kvk` against the customer's `kvkNumber`; decision 29 Nov 2026, b-learniq 03:55:45Z option (b), shillinq `portal-employer-invoices`). learniq MUST therefore name the company's KvK number on the debtor of every booking invoice it raises, when the company has a valid eight-digit one, so the invoice lands on the customer registered under that number. learniq declares no invoice collection of its own. An invoice of another company MUST NOT be read.

#### Scenario: The raise names the company's KvK number
- **GIVEN** Jansen Installatietechniek is registered with KvK number 12345678
- **WHEN** its confirmed booking asks shillinq for an invoice
- **THEN** the debtor carries `kvkNumber` 12345678 beside the company's name and Linda's e-mail address
- **AND** a company without a valid KvK number is still invoiced, by name and e-mail address only
- @e2e exclude server-side hand-off to shillinq; covered by `BookingInvoiceRequestTest::testTheDebtorCarriesTheCompanysKvkNumber`

#### Scenario: One open, one paid
- **GIVEN** Jansen Installatietechniek has F-2026-1184 open until 22 October and F-2026-1122 paid on 24 September
- **WHEN** Linda signs in for KvK 12345678 and opens Facturen
- **THEN** F-2026-1184 reads "Nog te betalen" and F-2026-1122 "Betaald", each with its document
- @e2e exclude served by shillinq's employer contribution; the walk is shillinq `portal-employer-invoices` task 2 (live) with the T4 example set

### Requirement: A paid invoice reads paid on its booking

When shillinq first marks the payment request of a booking's invoice settled (`settledAt` set where it was empty), learniq MUST set that booking's `invoiceStatus` to `paid`, and MUST change nothing else on the booking. A settled request whose subject is not one of learniq's course bookings, an update that is not the settled edge, or a booking that already reads `paid` MUST change nothing. A failure MUST be logged and MUST NOT fail shillinq's save.

#### Scenario: F-2026-1122 is paid
- **GIVEN** the booking of Waterzijdig inregelen carries `invoiceRef` F-2026-1122 and `invoiceStatus` `open`
- **WHEN** shillinq stamps `settledAt` on its payment request
- **THEN** the booking reads `invoiceStatus` `paid`
- @e2e exclude server-side listener on shillinq's write; covered by `BookingInvoiceRequestTest::testASettledInvoiceMarksItsBookingPaid` and `BookingInvoiceSettledListenerTest::testTheSettledEdgeOfABookingInvoiceMarksItPaid`

#### Scenario: A school contribution is not a booking
- **GIVEN** a settled payment request for a learner's fee item
- **WHEN** the listener sees it
- **THEN** no booking changes
- @e2e exclude server-side; covered by `BookingInvoiceRequestTest::testOnlyALearniqCourseBookingIsMarkedPaid`

### Requirement: The administration sees the invoices that need attention

The administration MUST find, in one list ("Facturen die aandacht vragen", board warmtepompacademie/LqRoleC), every company booking past confirmation (`confirmed` or `completed`) whose invoice does not exist yet (no `invoiceRef`: no price, no company e-mail address, no shillinq administration, or a refused raise) or is `overdue`. The booking MUST carry this as the materialised calculation `invoiceAttention`, so the list is one filtered read. The list MUST be read only and MUST show the booking number, the course, the course day, the places, the confirmation date and the invoice status; the invoice itself stays in shillinq. A received or cancelled booking, and a booking whose invoice is open or paid, MUST NOT be listed.

#### Scenario: A booking without a price
- **GIVEN** a confirmed booking on a course without a price, so no invoice was asked
- **WHEN** the administration opens Invoices needing attention
- **THEN** the booking is listed without an invoice status
- @e2e exclude written as a register and manifest test; the browser walk belongs to the live lane; covered by `CourseBookingInvoiceAttentionRegisterTest::testABookingPastConfirmationWithoutAnInvoiceOrOverdueNeedsAttention` and `testTheAdministrationsPageListsThoseBookings`

#### Scenario: Open and paid invoices stay off the list
- **GIVEN** F-2026-1184 is open and F-2026-1122 paid
- **WHEN** the administration opens Invoices needing attention
- **THEN** neither booking is listed, and an overdue invoice is
- @e2e exclude register test; covered by `CourseBookingInvoiceAttentionRegisterTest::testABookingPastConfirmationWithoutAnInvoiceOrOverdueNeedsAttention`

### Requirement: A course carries its price

A course MUST be able to carry a price excluding VAT, a VAT rate and a price note; the public course page and the employer's booking form MUST show it when set, and MUST show nothing in its place when not set.

#### Scenario: No price set
- **GIVEN** a course without a price
- **WHEN** a visitor opens its public page
- **THEN** no price line shows
- @e2e exclude spec-only proposal
