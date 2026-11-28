## ADDED Requirements

### Requirement: An example set's papers carry a readable file

An example set MAY list files for the rows it loads under its descriptor key `x-example-files`: per file the row's `uuid` and `schema`, a `fileName`, and the `title` and `lines` of the page. After the import, loading the set MUST attach to each listed row that exists a one-page PDF of that title and those lines under that name, tagged `example-set`, and MUST NOT hand the list to OpenRegister's import. A row that already holds a file of that name MUST keep it, so a second load adds no file. A row the import left out MUST be counted as waiting, and a file that cannot be kept MUST be logged and counted while the set stays loaded. `occ learniq:example-set:load` MUST report the files added and kept. The po set MUST carry De Wilgenboom's "Schoolgids 2026-2027" and "Jaarkalender 2026-2027" as `school-document` records published for guardians, each with its PDF, a draft newsletter without one, and a PDF on each of Vera's and Sami Hulstkamp's report cards in `published-to-parents`.

#### Scenario: A load attaches the report PDFs and the school guide
- GIVEN the po set is loaded on an instance where none of its rows hold a file
- WHEN the load attaches the declared files
- THEN Vera's report card "Rapport 1" holds "Rapport 1, februari 2026.pdf", a PDF with her grades and her teacher's words
- AND De Wilgenboom's published "Schoolgids 2026-2027" holds "Schoolgids 2026-2027.pdf"
- AND the draft newsletter holds no file
- @e2e exclude the attach step and the data are covered by PHPUnit `ExampleSetFilesTest`, `ExamplePdfTest`, `SeedProfileServiceTest` and `PrimarySchoolExampleSetTest`; what a guardian then reads is the documents page of the portal-contribution requirement

#### Scenario: A second load adds no file
- GIVEN the po set was loaded and its rows hold their files
- WHEN the set is loaded again
- THEN no file is added and each declared file is reported as kept
- @e2e exclude covered by PHPUnit `ExampleSetFilesTest::testASecondLoadKeepsTheFile`
