# Tasks: print the certificate as a PDF on your own template

## 1. Register

- [x] 1.1 (`certificateTemplateSlug` and the three `Credential` fields added, register 0.49.0. Retiring `certificateTemplate` per coordinator decision 29 Nov 2026, option (a): `CredentialIssuanceHandler::namesACertificateTemplate()` issues on `certificateTemplateSlug`, else the old path, so nothing stops issuing; the path is hidden from the course form (`visible: false`, `deprecated`, register 0.85.0); repair step `LogCoursesWithOnlyTemplatePath` logs every course still carrying only the path. PHPUnit `CredentialIssuanceHandlerTest`, `LogCoursesWithOnlyTemplatePathTest`.) `Course`: add `certificateTemplateSlug` (string, nullable); retire `certificateTemplate`. `Credential`: add `pdfDocumentRef`, `pdfRenderStatus` (enum `pending`, `rendered`, `failed`, `unavailable`), `pdfRenderError`. Bump the register version. Verify: `npm run check:register`.
- [x] 1.2 (6 Dec 2026: 1.1 shipped in v0.3.36 on 30 Nov and three releases followed, v0.3.37 to v0.3.39, each running `LogCoursesWithOnlyTemplatePath`. `Course.certificateTemplate` is gone from the register (0.107.0, Course 0.7.0), `namesACertificateTemplate()` reads only `certificateTemplateSlug`, the mock courses and e2e specs name a slug; `npm run check:register` passes and `CredentialIssuanceHandlerTest::testACourseWithOnlyTheRetiredPathIssuesNothing` expects no certificate. The repair step stays, so an install that skipped those releases still logs the courses that lost their certificate.) One release after 1.1 ships: remove `Course.certificateTemplate` from the register and the path fallback from `namesACertificateTemplate()`, once `LogCoursesWithOnlyTemplatePath` has had a release to name the courses. Verify: `npm run check:register`; the handler test of the path-only course then expects no certificate.

## 2. Render

- [x] 2.1 Add `lib/Service/CertificatePdfDelegationService.php`, modelled on `ReportCardPdfDelegationService`: same token key and path constant, payload per design D4, fail soft. Verify: PHPUnit for success, no filinq, HTTP error, malformed body.
- [x] 2.2 Call it from `lib/Listener/CredentialIssuanceHandler.php` after signing, and from the reissue run of `credentials-bulk-reissue`. Verify: a wiring test from the real issuance event; a reissue test that asserts a new `pdfDocumentRef`.
- [x] 2.3 Validate the payload the service writes onto `Credential` against the real schema fragment (Opis), so a value the schema refuses fails the test.

## 3. Download

- [x] 3.1 Add a route and controller method `credential#pdf` that checks holder, hr or compliance-officers, then streams the filinq document. Declare `#[NoAdminRequired]` and an explicit object check. Verify: PHPUnit for holder, officer and another learner (refused).

## 4. UI

- [x] 4.1 (the course form is schema-driven, so the field appears from `Course.certificateTemplateSlug`, titled "Certificate template" / "Certificaatsjabloon"; "Download PDF" sits on the certificate detail when `pdfRenderStatus` is `rendered`, and the Credentials list shows the PDF status; the manifest has no separate learner certificate wall page yet, the learner reaches the certificate detail) Course edit form: "Certificaatsjabloon" field. Certificate detail and the learner's certificate wall: "PDF downloaden" when rendered. Verify: `npm run check:manifest`.
- [x] 4.2 (en and nl written and marked AI-translated; other locales fall back to English, at the parity baseline) Strings in every shipped locale. Verify: `npm run check:l10n`.

## 5. Close out

- [x] 5.1 Live check with filinq's render endpoint once it exists: issue one certificate, download its PDF.
  - Live 29 Nov 2026 on a sandbox Nextcloud 34.0.6 (MariaDB) with OpenRegister main and learniq and filinq development: `tests/e2e/credential-certificate-pdf.spec.ts` passed. A course with `certificateTemplateSlug`, completed by a teacher, gets a signed certificate with `pdfRenderStatus: rendered` and a `pdfDocumentRef`; the learner downloads a real PDF and a classmate is refused. The first run found a bug: `CertificatePdfFile` looked the file up in the whole tree, where filinq's storage user's files are not mounted for the holder (404 `pdf_missing`). It now reads them through filinq's `report_render_storage_user`, as `ReportCardPdfAttacher` does; PHPUnit `CertificatePdfFileTest`.
- [x] 5.2 Set row `cred-certificate-pdf` to built and archive this change. (Row set to built 29 Nov 2026; archived 6 Dec 2026 with 1.2.)
