# Accounting pathway import (October 26, 2026)

`accounting_all_pathways_2026.sql` is a parameterized MySQL 8 import for Accounting BS 2026, program 15. `@AHI_204_credits` and `@ITA_223_credits` are both set to 3, as confirmed by the user on October 26. Their current catalog pages omit credit amounts. The staging table rejects missing amounts before any courses or programs are changed. EE 383's three credits were verified in UB's official EE flowsheet because its catalog page also omits credits.

Read-only collection captured all 43 Global topics and all 5 Thematic topics from the authenticated Path Finder display, excluding account-specific transfer/wildcard shortcuts. No course radio buttons, selection buttons, reset/clear controls, or Save to HUB controls were used. The existing saved selections were verified unchanged afterward. Personal selections and completion records are not included in the shared seed data.

There are 556 distinct catalog course codes and 1,360 topic/list memberships. Eligible course counts for the six requirements are Global 124 / 138 / 137 and Thematic 90 / 112 / 185. Some courses belong to more than one topic or list. `pathway_topics_2026.json` preserves those memberships and the displayed topic descriptions (some descriptions are shortened by Path Finder). `pathway_course_facts_2026.json` records credit values and catalog source links.

Run against `cse442_2026_fall_team_d_db` in phpMyAdmin after filling in the missing credit parameters. The script:

- Keeps existing course rows and prerequisite rules unchanged, inserting only missing ones.
- Stores complete topic/list membership in `pathway_topics` and `pathway_course_memberships`.
- Backs up Accounting's original builder JSON, course IDs, and course layout once in `degree_program_pathway_backup_20261026`.
- Replaces only Accounting's PLAN PATH1–6 associations and placements with six real requirement cards, using the existing semester positions. If a placeholder has no placement, it uses the Accounting curricular-plan positions.
- Preserves Finance Elective, other requirements, other placed courses, and all other programs. Shared PLAN catalog rows remain available to other programs.
- Removes orphaned course placements when rebuilding the JSON.
- Can be re-run without adding duplicate requirement cards or overwriting the original backup.

Each requirement has no fixed units and includes all eligible course IDs for its pathway/list. The description preserves topic-to-course mappings. The existing builder is a flat included/excluded-course model: it does **not** automatically enforce a matching topic across three separate cards, distinct course choices across slots, UB Area coverage, or the nine-credit graduation minimum. Those remain explicit advisor-review conditions. Language-track exceptions (including two five-credit-course topics) remain in the source topic descriptions; no fictitious third course is created for an empty List 3.

Prerequisite rules preserve catalog condition text for advisor review. The November 30 connection audit encodes 62 explicit course sequences and corrects six explicit no-prerequisite statuses; ambiguous expressions and non-course alternatives remain notes, never guessed mandatory courses. See [the correction manifest](pathway_requisite_corrections_2026.json) and [audit and unresolved cases](../../docs/pathway-requisite-connections-audit.md). Existing installations need migration `059_correct_pathway_requisite_connections.sql`; rerunning this import alone preserves existing rules. Complex conditions are not automatically parsed at runtime. Variable-credit study-abroad courses use the catalog minimum (including zero where published), retain the range in their descriptions and review notes, and need actual registered credits checked before using them toward a pathway minimum.

Verification performed: all 48 topics and 1,360 memberships parsed; every code matched to the official course catalog; all six requirement groups accepted by the existing PHP validator; all 556 distinct codes included; description lengths within the backend's 5,000-byte limit; SQL string payloads decoded as valid UTF-8. No local MySQL 8 server was available, so the complete MySQL script has not been executed here or against Aptitude. Refresh the degree-program editor after import.
