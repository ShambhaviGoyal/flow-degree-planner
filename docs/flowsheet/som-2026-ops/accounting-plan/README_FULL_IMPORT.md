# Accounting BS 2026 shared database import — review required

**Purpose:** Add missing named Accounting catalog courses, link them to the validated Accounting BS 2026 program ID, place them in the eight-term recommended layout, and persist non-course requirement descriptions for the team. **Do not** claim the Flowsheet UI already displays every generic requirement: its API and frontend will need a separate change to read `degree_program_requirement_slots`.

## IMPORTANT: target program identity correction

The shared database currently has **Program ID 10 = Accounting / Bachelor of Arts / 2027**, with 1 linked student and 10 linked courses. **Do not rename or overwrite Program 10.** The importer now selects the Accounting / Bachelor of Science / 2026 program by its three identifying fields, not by ID 10. If this program has not been created, dry run aborts safely. Creating it and reviewing any student/old course-link migrations require team approval, a backup, and a separate operation. The `program_id=10` column in the existing CSV is treated as historical metadata only. No team member should copy `10` into new database writes as the target.

## What is included and what is not

The already-merged CSVs in this directory are the source of truth for this import:

- `01_accounting_catalog_courses.csv`: 29 named course rows (87 credits in the **sample** schedule). Existing course records are reused; titles are NOT overwritten. `ENG 105` is a sample Fall choice, not an unconditional second course.
- `02_non_course_requirements_NOT_IMPORTED.csv`: 13 requirement slots (including multiple Pathway slots in the same semester), seminar, electives, science/lab, and OR-choice guidance. The filename is historical; the new script stores these in **a separate requirement-slots table**, NOT in `courses`.
- `03_semester_preview.md`: human-readable preview, not imported.

**Never treat 87 or the number of requirements as earned credit.** The 120-credit graduation requirement, electives/Pathway substitutions, and any actual completions are separate business logic. This importer does not edit student schedules, grades, comments, or degree completion.

## Team review is required before changing database schema

The current `courses` table requires non-null `professor`, `meeting_time` and `location`. Those values **do not exist** in the Accounting catalog CSV. The importer refuses to insert missing courses unless a **team-reviewed** schema migration makes these three optional. Its examples are:

1. `schema/REVIEW_nullable_course_offerings.sql` — proposal only. Coordinate the migration number and check all existing course UI and PHP handlers for NULL tolerance.
2. `schema/REVIEW_degree_program_requirement_slots.sql` — proposal only. Create a table for categories that are not individual courses. Review schema naming with teammates first.

**Neither SQL file is automatically executed.** Do not run either against shared production data until it has been approved, tested, and backed up.

## Local CSV validation (no database needed)

```bash
php accounting_full_import.php --validate-csv
```

This verifies all 29 catalog rows and 13 requirement slots without connecting to MySQL or modifying any data.

## Dry run on Aptitude (read-only)

Place `accounting_full_import.php` beside the two existing CSV files on the runtime server. Use your team's existing secure PHP database-config path (the file must return an array with `host`, `database`, `username`, `password`). Do not commit the config or paste passwords into GitHub.

```bash
php accounting_full_import.php --config=/PATH/TO/PRIVATE/database_config.php
```

Dry run validates exactly 29 named + 13 generic rows, resolves Accounting BS Catalog 2026 by program name, degree type and catalog year, reports existing/missing named courses, differences in credits or semesters, title review warnings, missing schema prerequisites, and anticipated inserts. **It executes no writes.** Exit code `2` indicates blockers found and is expected before schema review.

## Apply ONLY after approving schema + verifying backup

```bash
php accounting_full_import.php --config=/PATH/TO/PRIVATE/database_config.php \
  --apply --confirm=ACCOUNTING-2026-FULL --ack-backup
```

Apply performs additive operations only, inside a database transaction. It does not update existing course titles, credits, offerings, student schedules, grades or comments. Existing conflicting credit/layout/requirement data stops the import rather than overwriting it. Repeat a dry run after applying: it should report zero pending inserts. Coordinate deployments and DB changes with the team: committing to GitHub does not deploy to Aptitude.

## Post-import SQL audit (read only)

```sql
SELECT COUNT(*) AS accounting_named_courses
FROM degree_program_courses
WHERE program_id = (SELECT program_id FROM degree_programs WHERE program_name='Accounting' AND degree_type='Bachelor of Science' AND catalog_year=2026);

SELECT l.year_number,l.semester,COUNT(*) AS placed
FROM degree_program_course_layout AS l
WHERE l.program_id = (SELECT program_id FROM degree_programs WHERE program_name='Accounting' AND degree_type='Bachelor of Science' AND catalog_year=2026)
GROUP BY l.year_number,l.semester
ORDER BY l.year_number,FIELD(l.semester,'Fall','Spring');

SELECT COUNT(*) AS accounting_generic_requirements
FROM degree_program_requirement_slots
WHERE program_id = (SELECT program_id FROM degree_programs WHERE program_name='Accounting' AND degree_type='Bachelor of Science' AND catalog_year=2026);

SELECT c.course_code, c.title, c.credits, l.year_number, l.semester
FROM degree_program_course_layout AS l
JOIN courses AS c ON c.course_id = l.course_id
WHERE l.program_id = (SELECT program_id FROM degree_programs WHERE program_name='Accounting' AND degree_type='Bachelor of Science' AND catalog_year=2026)
ORDER BY l.year_number,FIELD(l.semester,'Fall','Spring'),c.course_code;
```

Expected on an otherwise consistent database after import: **29 named Accounting links, 29 placed courses, 13 generic requirement slots**. Another unrelated course already linked to Accounting could increase the link total; inspect differences rather than deleting extras. The new generic requirements will not render in the existing Flowsheet until API/UI work consumes the new table.

## GitHub flow

Create PR against `dev` from `data/accounting-2026-db-import`. Do not include any credentials, backups, or live DB data. Attach dry-run output (redacting connection details) and the new database Task Card in the PR description. Validate all modified PHP with `php -l`.
