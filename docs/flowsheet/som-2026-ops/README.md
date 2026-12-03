# Flow — SOM 2026 degree plans (data/operations)

## Scope and provenance

This folder archives the PHP/CSV assets used to create the 2026 BS program rows and to populate **existing** course-to-program mappings and some Accounting course placements on the UB CSE442 shared Aptitude database. The Accounting curricular-plan CSV was transcribed from the **2026 8-term Accounting BS plan supplied by the project contributor** (UB Catalog program `catoid=21&poid=7893`). Finance and ITM still require catalog verification and course/term data.

**This Git commit does NOT apply SQL migrations, alter the shared database, deploy a frontend build, or prove a complete 120-credit flowsheet.** All tools require a manually supplied database config on Aptitude and run in dry-run/read-only mode unless explicitly opted in. Do not commit `database_information.php`, passwords, student data or logs.

## Verified live state from contributor's CLI results

- Accounting BS 2026: program **10**; Chris Wang's registered major resolves. At the last complete audit before the most recent Accounting apply, 2 courses were mapped and 0 placed; contributor later confirmed Accounting flowsheet is running after apply, but **a post-apply count was not supplied**.
- Business Administration BS 2026: existing program **9**, 10 mapped / 10 placed. Do not overwrite.
- Finance BS 2026: program **11**, 2 mapped / 0 placed as of the last audit.
- Information Technology and Management BS 2026: program **12**, 0 mapped / 0 placed as of last audit.
- Economics BA 2026: existing program **6**, 4 mapped / 4 placed. Do not modify.
- The Accounting course catalog import dry-run indicated 19 catalog courses missing and 18 possible link/layout changes. The contributor reported subsequent Accounting apply works; the final precise counts remain to be verified.
- The Stage 2 `layout-review/` CSV has intentionally UNAPPROVED placements. **Do not blindly apply them**; the Accounting plan has since supplied verified terms for its own courses, but Finance terms remain unverified.

## File map

- `program-setup/`: approved degree-program bootstrap script and source CSV (idempotent if current DB matches).
- `course-links/`: initial four Accounting/Finance existing-course mappings and pending course review.
- `layout-review/`: *unapproved* provisional term placements; retained only for audit trail.
- `accounting-plan/`: Accounting 2026 course plan, non-course requirements not imported, PHP that **only** links and places courses already existing in `courses` with matching credits.
- `audit/`: read-only DB audit scripts.
- `TASK_CARDS_AND_TESTS.md`: exact reproducible Task Descriptions and Task Tests with completed vs pending work clearly separated.

## Known model limitations

The existing `courses` table requires `professor`, `meeting_time`, and `location`. These attributes describe **specific offerings**, but the official degree catalog does not specify them. Do not fabricate offering information. Create a reviewed schema design to separate catalog courses from sections (or allow these offering fields to be null as appropriate) before importing missing courses. `degree_program_courses` / `degree_program_course_layout` cannot by themselves represent "ENG 105 OR Pathway", generic Pathways, a 400-level Finance elective choice, or the full 120-credit program.

## GitHub process

Copy this folder into the repository, create a feature branch from updated `dev`, commit, push, and open a PR into `dev`. **Do not** copy all of `/data/web/...` or personal Aptitude home files. PR #63 only contained earlier SOM degree-program CSV staging files; this package contains subsequent audit/ops/accounting assets.

## Safe verification (on Aptitude only)

```bash
php ~/flowsheet_multi_major_audit.php --config=/data/web/CSE442/2026-Fall/cse-442d/backend/config/database_information.php
```

Reference deployment: https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442d/app/#/flowsheet
