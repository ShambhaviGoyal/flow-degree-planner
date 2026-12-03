# CSE442 Flow — Updated Task Cards and Task Tests (19 Oct 2026)

> Suggested **new** GitHub task cards; numbers are **not assigned yet**. Existing #114 Student Flowsheet Frontend and #115 Student Flowsheet Backend should retain their original scope/history; reference these new tasks in comments or follow-up cards. Use only verified behavior as a pass criterion. Tests do not request, expose or alter personal student records.

## Card A — Completed: Register School of Management 2026 BS Degree Programs

**Task Name:** Backend/Data: Add 2026 School of Management Degree Programs

**Task Description:** As a student enrolled in an undergraduate School of Management major, I want Flow to recognize my registered 2026 degree program so I can open the correct flowsheet instead of seeing a missing-degree error. Seed Accounting BS, Finance BS and Information Technology and Management BS; retain existing Business Administration BS. Use a dry-run-first, idempotent, database-safe import. This task creates program records only; it does not imply complete course requirements.

**Acceptance Criteria:** Accounting program 10, Business Administration 9, Finance 11, ITM 12 exist for catalog 2026; reruns do not duplicate programs; Accounting student registration resolves to program 10; unrelated Economics BA program 6 is unchanged.

**Task Test 1 — 2026 SOM Program Registration (Database)**
1. SSH into Aptitude using an authorized project account.
2. Run `php ~/flowsheet_multi_major_audit.php --config=/data/web/CSE442/2026-Fall/cse-442d/backend/config/database_information.php`.
3. Confirm Accounting | Bachelor of Science | 2026 has ID 10.
4. Confirm Business Administration | Bachelor of Science | 2026 has ID 9.
5. Confirm Finance | Bachelor of Science | 2026 has ID 11.
6. Confirm Information Technology and Management | Bachelor of Science | 2026 has ID 12.
7. Confirm `Accounting | 1 student(s) | MATCH => program ID 10` for the known test account, or that the test student's Accounting program is resolved correctly (count may change).
8. Confirm Economics | Bachelor of Arts | 2026 remains program ID 6; no course/student records were edited by the program seed.

**Task Test 2 — Accounting Student Sees Matched Major (Browser)**
1. Navigate to `https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442d/app/` in a desktop browser.
2. Sign in using the authorized Accounting student test account (Chris Wang); do not expose the password in the test card.
3. Click **Flowsheet** in the navigation, or visit `#/flowsheet` after login.
4. Confirm the page identifies the Accounting Bachelor of Science degree and catalog 2026.
5. Confirm the error `No matching degree program was found` is absent.
6. Refresh the browser and confirm the Accounting program remains selected.

**Status:** Confirmed completed on Aptitude; GitHub archival PR still needed for later scripts and CSVs.

---

## Card B — Completed: Link Existing 2026 SOM Courses

**Task Name:** Backend/Data: Link Existing Courses to Accounting and Finance 2026

**Task Description:** As a School of Management student, I want real courses from the shared catalog to be associated with my own major, rather than seeing another major's requirements. Add Accounting mappings for MGA 201 and MGA 202 and Finance mappings for MTH 131 and ECO 181, without duplicating catalog rows. Use existing course IDs and keep Economics/Business Administration mappings untouched.

**Acceptance Criteria:** Program 10 includes course IDs 60 (MGA 201) and 62 (MGA 202). Program 11 includes IDs 55 (MTH 131) and 54 (ECO 181). Mapping is repeatable and does not duplicate entries or change student schedules.

**Task Test 1 — Verify Course Mappings (Database)**
1. SSH into Aptitude and run the same read-only `flowsheet_multi_major_audit.php` command shown in Card A.
2. Confirm Accounting program 10 has at least 2 mapped courses.
3. Confirm Finance program 11 has at least 2 mapped courses.
4. Run `php ~/Flow_SOM_Course_Import_Stage1/flowsheet_link_existing_som_courses.php --config=/data/web/CSE442/2026-Fall/cse-442d/backend/config/database_information.php` without `--apply`.
5. Confirm the existing MGA 201, MGA 202, MTH 131 and ECO 181 links are reported as already present (`EXISTS`) rather than as four new inserts.
6. Confirm the script completes without writing data and preserves Business Administration program 9 and Economics program 6.

**Status:** Confirmed completed on Aptitude; historical script is archived here for PR evidence.

---

## Card C — Partially implemented: Render Existing Accounting 2026 Courses by Term

**Task Name:** Backend/Data: Populate Verified Accounting 2026 Flowsheet Term Layout

**Task Description:** As an Accounting student, I want Flow to organize available catalog courses under the correct academic year and semester so I can understand the recommended progression. Use the supplied UB Accounting BS 2026 curricular plan and map/place only catalog courses that already exist with matching credits. Keep missing courses and generic requirements separate and explicitly documented.

**Acceptance Criteria (current partial scope):** The Accounting student can open `#/flowsheet`; MGA 201 appears in Year 2 Fall; MGA 202 appears in Year 2 Spring; no repeated cards are created when refreshing. No claim that the complete 120-credit plan is implemented. Every placement follows the supplied plan, not an unapproved Finance guess.

**Task Test 1 — Accounting Flowsheet Year and Semester Placement (Desktop)**
1. Navigate to `https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442d/app/`.
2. Select the student login and sign in with the authorized Accounting student test account.
3. Select **Flowsheet** from the navigation.
4. Confirm the header identifies Accounting / Bachelor of Science / Catalog 2026.
5. Locate **Year 2 — Fall** and confirm **MGA 201 — Introduction to Financial Accounting** is shown there (3 credits).
6. Locate **Year 2 — Spring** and confirm **MGA 202 — Introduction to Management Accounting** is shown there (3 credits).
7. Confirm MGA 201 is not duplicated in Year 2 Spring, and MGA 202 is not duplicated in Year 2 Fall.
8. Reload the page; confirm the same program, courses and placements remain visible.
9. Confirm the UI does not present placeholder Pathway categories as actual completed courses or claim the entire 120-credit program is complete.

**Task Test 2 — Accounting Placement Audit (Database)**
1. On Aptitude run the read-only `flowsheet_multi_major_audit.php` command.
2. Confirm Accounting program 10 has a `placed` count above zero.
3. Confirm Accounting still matches the existing Accounting student account.
4. Confirm Business Administration program 9 and Economics program 6 retain their existing program identifiers.

**Status:** Contributor reports that the corrected Accounting import has run and the website can display courses; exact post-apply mapped/placed counts have **not** been provided. Mark complete only after the browser checks and final audit are recorded.

---

## Card D — Pending: Complete Accounting BS 2026 Catalog and Requirement Types

**Task Name:** Backend/Database: Complete Accounting 2026 Course Catalog and 120-Credit Requirements

**Task Description:** As an Accounting BS student, I want the eight-term flowsheet to show the courses and general-education/elective requirement slots from the 2026 UB catalog. Add missing catalog courses with their verified titles and credit values, connect them to Accounting, and place them under verified terms. Introduce a data representation for generic requirements and choices (e.g. ENG 105 OR Pathway, Scientific Literacy, electives) without treating them as specific registered/completed courses. Refactor catalog-course vs class-offering fields so professor, time, and room are not fabricated.

**Acceptance Criteria:** All catalog-specified course codes, titles, credits and terms from the supplied plan are available; all eight terms are represented; required vs optional/choice/placeholder slots are distinguishable; the 120-credit target is shown as a *program requirement* and not an invented student-earned balance; the new import is repeatable and leaves student records intact.

**Task Test 1 — Complete Accounting Curricular Plan (Desktop)**
1. Open the official Flow website and sign in as an authorized Accounting student.
2. Open **Flowsheet**.
3. Confirm all eight terms from Year 1 Fall through Year 4 Spring are displayed.
4. Confirm Year 3 Fall contains MGA 301 and MGA 311 and Year 3 Spring contains MGA 302 and MGA 312, matching the provided 2026 curricular plan.
5. Confirm Year 4 Fall includes MGA 403 and MGA 404; Year 4 Spring includes MGA 402.
6. Confirm the correct course titles and credit values are displayed, including 3 credits for these MGA courses.
7. Confirm Pathway/Scientific Literacy/Elective requirements are identified as requirement categories, not fictional course codes.
8. Confirm the ENG 105 vs Pathway choice is not double-counted and a generic Finance MGF 400-level elective is not falsely represented as a fixed course.
9. Confirm the program shows **120 credits required**, but makes no unsupported assertion that the student has completed 120 credits.
10. Reload; confirm placements and requirement slots remain stable.

**Task Test 2 — Database Integrity**
1. Run `flowsheet_multi_major_audit.php` before and after an approved import.
2. Confirm Accounting mapped and placed counts increase only for reviewed courses.
3. Confirm rerunning a dry run does not propose duplicate inserts or mutate course data.
4. Confirm existing Business Administration and Economics program mappings/placements remain unchanged.

**Status:** NOT DONE. Current import deliberately skips 19 missing catalog courses and generic requirements.

---

## Card E — Pending: Complete Finance and ITM 2026 Flowsheets

**Task Name:** Backend/Data: Add Finance and ITM 2026 Verified Course Requirements and Term Layouts

**Task Description:** As a Finance or Information Technology and Management BS student, I want my own 2026 program requirements organized by academic year and semester. Confirm each major's official 2026 curricular plan, populate missing catalog courses, map courses to the correct degree program, and establish approved Fall/Spring placements. Maintain separate program IDs and avoid copying Accounting or Business Administration into these majors.

**Acceptance Criteria:** Finance resolves to program 11; ITM resolves to program 12; each major displays its own eight-semester course plan derived from its official 2026 catalog; unchanged Economics and Business Administration records; scripts can be dry-run safely and rerun without duplicate mappings.

**Task Test 1 — Finance Student Flowsheet**
1. Sign in at the official Flow website with an authorized Finance student test account registered for the 2026 catalog.
2. Open **Flowsheet**.
3. Confirm the title identifies Finance Bachelor of Science, catalog 2026.
4. Confirm the recommended Year 1–4 Fall/Spring terms and their course codes/credits match the team-verified Finance 2026 plan.
5. Confirm no Accounting-specific MGA major sequence is incorrectly required by the Finance plan.
6. Reload and confirm the plan remains correct.

**Task Test 2 — ITM Student Flowsheet**
1. Sign in with an authorized ITM student test account registered for the 2026 catalog.
2. Open **Flowsheet**.
3. Confirm the title identifies Information Technology and Management Bachelor of Science, catalog 2026.
4. Confirm the Year 1–4 Fall/Spring term layout and relevant MGS courses match the team-verified ITM 2026 plan.
5. Confirm Accounting-specific major courses are not incorrectly displayed as ITM requirements.
6. Reload and confirm the program-specific course plan remains correct.

**Status:** NOT DONE. The latest verified database audit showed Finance with two mapped courses and no placements; ITM with zero mapped courses.

---

## Card F — Pending: Normalize Registered Major Aliases (Optional follow-up)

**Task Name:** Backend: Resolve Equivalent Business Administration Major Names

**Task Description:** As a student whose major is stored with an abbreviation or degree suffix, I want Flow to resolve the official Business Administration program consistently when the abbreviation is explicitly approved. Review and normalize registered names such as `Business Administration BS` (and only approved ambiguous abbreviations, such as `BA`/`Business`) without guessing students' intended degrees.

**Task Test — Registered Program Matching**
1. Run the read-only audit and record major names currently returning `NO MATCH`.
2. Confirm `Business Administration BS` with catalog 2026 resolves to Business Administration BS program 9 after the fix.
3. For `BA` and `Business`, require an explicitly documented interpretation or enrollment/program reference before assigning program 9.
4. Confirm Accounting, Finance, ITM and Economics students still resolve to their proper programs.
5. Confirm an unrecognized major still shows a clear fallback rather than silently displaying the wrong flowsheet.

**Status:** NOT DONE. Keep separate from 2026 curriculum import.

## Evidence for PR/Task comments

- PR #63: earlier staging CSVs for SOM 2026 (merge status must be checked separately).
- Database seed: three new program records (IDs 10–12) were created; existing BA/Business Administration program 9 preserved.
- Existing-course mappings: MGA 201, MGA 202, MTH 131, ECO 181 were linked successfully.
- Accounting import: latest contributor report confirms page now renders Accounting courses; request final audit counts and browser screenshot for test evidence.
- Do **not** mark Tasks D, E or F completed or claim all 120 credits have been implemented.
