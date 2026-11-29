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

The employer audience MUST declare `employerInvoices` over her own organisation's bookings that carry an invoice reference, showing the invoice number, the course, the participants line, the due date, the status in words and a link to the document in shillinq, which owns the invoice. A booking of another organisation MUST NOT be read.

#### Scenario: One open, one paid
- **GIVEN** Jansen Installatietechniek has F-2026-1184 open until 22 October and F-2026-1122 paid on 24 September
- **WHEN** Linda opens Certificaten en documenten
- **THEN** F-2026-1184 reads "Nog te betalen" and F-2026-1122 "Betaald", each with its document
- @e2e exclude spec-only proposal; depends on the shillinq contribution (design.md)

### Requirement: A course carries its price

A course MUST be able to carry a price excluding VAT, a VAT rate and a price note; the public course page and the employer's booking form MUST show it when set, and MUST show nothing in its place when not set.

#### Scenario: No price set
- **GIVEN** a course without a price
- **WHEN** a visitor opens its public page
- **THEN** no price line shows
- @e2e exclude spec-only proposal
