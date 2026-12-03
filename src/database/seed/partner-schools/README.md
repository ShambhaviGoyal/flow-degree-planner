# Partner curricula captured November 13, 2026

These are production-source import bundles, not the old design fixtures. They create drafts through `scripts/partner-parity/import-curriculum.php`; they do not replace a program or overwrite an existing course. The JSON schema is the one consumed by `features/school-runtime/curriculum.php`.

| School | Edition | Course records | Directly required | Editable course-choice groups | Placements | Unresolved records |
| --- | --- | ---: | ---: | ---: | ---: | ---: |
| Buffalo State | 2026–2027 | 31 | 9 | 4 | 13 | 0 |
| Stony Brook | Spring 2027, academic year 2026–2027 | 91 | 24 | 11 | 35 | 0 |
| Binghamton | 2026–2027 guide, supplemented by official department listings | 67 | 5 | 5 | 10 | 32 |

Buffalo State includes all 26 courses named in the Mathematics BA required/elective lists plus five separately labeled prerequisite-support courses. Stony Brook includes the linked alternative sequences, technical electives, and course substitutions. Binghamton includes the captured core chemistry courses and numeric-credit biology listings; missing-credit research courses, statistics alternatives and additional math/science options are retained under `unresolvedCourses`, with no invented credit values.

Each course carries its source URL. Buffalo State and Stony Brook course descriptions use short attributed excerpts with links to the full official text. Biology descriptions are concise subject summaries. These are not scraped semester section schedules: no instructor, room or meeting time has been invented.

Variable-credit records retain the documented lower bound, the full range and a visible instruction to obtain advisor approval for selected credits. The lower bound is not a recommended enrollment value. Prerequisite statuses remain `unverified`; the captured source references must not be represented as proof that a course has no prerequisites.

Course-choice groups use the existing UB builder. Whole-sequence alternatives, aggregate credit limits, minimum grades, laboratory requirements, residency, general education and overlap rules remain explicit descriptions/policy metadata; the current builder does not automatically certify all of them. Policy-only obligations are included with the first editable requirement rather than represented by fabricated courses. Placements distinguish official Stony Brook sample-core placements from editable suggestions. Buffalo State and Binghamton placements are suggestions.

## Sources

- [Buffalo State Mathematics BA](https://undergraduate.catalog.buffalostate.edu/programs/BA-AS-MAT), official 2026–2027 full-catalog PDF page 167 and linked individual course pages.
- [Stony Brook Civil Engineering BE](https://catalog.stonybrook.edu/preview_program.php?catoid=14&poid=1974), Spring 2027, and individual linked course pages. [Current department offerings](https://www.stonybrook.edu/civileng/academics/undergraduate/courses-offered.html) identify Fall 2026/Spring 2027 availability, but an offering is not an individual section schedule.
- [Binghamton Biological Sciences BS](https://catalog.binghamton.edu/preview_program.php?catoid=7&poid=2007), current-guide evidence captured before its access challenge; [department course descriptions](https://www.binghamton.edu/biology/courses.html), [department requirements](https://www.binghamton.edu/biology/undergraduate/major-requirements.html), and [Harpur degree rules](https://www.binghamton.edu/harpur/advising/requirements-policies/degree-requirements.html), updated October 22, 2026. In particular, the latter lists **63 liberal-arts credits for current BS cohorts**, not the older 94-credit BA/all-student wording.

## Checks

The source-bundle MySQL test checks each persisted title, credit value, description, review flag, requirement count and placement count. Both dry-run and apply are tested. The dry run rolls back its rows; MySQL may still advance auto-increment counters. Run only in an initialized disposable MySQL 8 database; no live credentials or changes are required for this test. The 32 incomplete Binghamton records remain visible as editable course drafts with blank unknown values. They do not block the saved curriculum. Advisors complete them in the same Courses form used for all other catalog records; no missing credits or prerequisites are guessed.
