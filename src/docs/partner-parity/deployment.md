# Aptitude partner-school release

This release reuses the current UB React pages and backend features. It adds three school namespaces in the existing team database, not another database. The included installer performs the schema setup and curriculum loading; do not import the unprefixed `school-schema.sql` directly in phpMyAdmin.

## Upload and install

1. Upload the release ZIP to your Aptitude **home directory**, outside `/data/web`, using FileZilla SFTP. Do not upload it inside `app`, and do not overwrite individual live files manually.
2. Open your Aptitude terminal. Extract the ZIP into a new home-directory folder. The archive contains a `flow-partner-aptitude-release` folder with `manifest.json`, `app`, `backend`, `schools`, `scripts`, and `database`.
3. Run the check first:

   ```sh
   php "$HOME/flow-partner-aptitude-release/scripts/partner-parity/deploy.php" --target=/data/web/CSE442/2026-Fall/cse-442d
   ```

   If it reports an unknown teammate edit, stop: that file was preserved. Incorporate the teammate's current source and rebuild rather than overriding the check.
4. After a successful check, install:

   ```sh
   php "$HOME/flow-partner-aptitude-release/scripts/partner-parity/deploy.php" --target=/data/web/CSE442/2026-Fall/cse-442d --backup-dir="$HOME/flow-partner-backup-20261113" --apply
   ```

   The command stages PHP and matching assets first, configures the school tables, imports/publishes the curricula, and updates existing frontend asset links last. It does not remove old assets, UB rows, existing majors, private server configuration, or old partner records. Existing course edits win over repeat imports. New directories use the existing team directory's group with mode 2775; new files use that group with mode 0664. No recursive permissions change is applied to the team's existing files.
5. Open [Flow on Aptitude](https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442d/app/#/login), reload, then select **Not a UB student/faculty?**. Choose a school and sign in. Direct school login: [Partner-school login](https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442d/app/#/school-login).

Normal future team builds also retain the non-UB entry link; only an explicit `VITE_PARTNER_SCHOOLS=0` disables it.

Node/npm are not needed on Aptitude or your computer to upload this prepared package. The server needs PHP 8.1+, PDO MySQL, mbstring, and MySQL 8. Existing Flow database, email-sender, and AI-provider configuration are retained. The installer refuses disabled partner configuration or unknown/partial school schemas instead of guessing.

## New accounts

Students and advisors register through the school login page, select their school, and verify the code sent to their backup inbox. Backup verification does not prove affiliation. After independently checking affiliation, the team can approve the account in the existing `partner_accounts` table or run:

```sh
cd /data/web/CSE442/2026-Fall/cse-442d
php scripts/approve-partner-account.php --confirm-affiliation buffalo-state SCHOOL_EMAIL
```

Replace `SCHOOL_EMAIL` with the actual verified account. Use `stony-brook` or `binghamton` for the other schools. Approval is required before sign-in. No fake or preapproved production test accounts are included.

## Data and course review

Each school uses its own prefixed users, courses, degree programs, plans, meetings, groups, notes and notification tables. Server-selected school identity controls access; a client-supplied ID never changes the namespace. UB data is not copied.

The installer backs up existing partner records outside the website. It provisions approved accounts and carries compatible explicit course edits, favorites and personal plans into the shared app. Old relative semester moves, audit checkmarks, draft reviews and meeting history remain readable through **Previous school workspace** on the school profile. That old workspace becomes read-only so it cannot diverge after cutover. Admission dates or old meeting modes are not invented.

The saved curricula contain Buffalo State 31 catalog courses, Stony Brook 91, and Binghamton 67. Binghamton also retains 32 incomplete course drafts with unknown fields blank. Advisors can complete them through **Courses → Course drafts needing review**, then edit them normally. Full policy text and source provenance remain in the curriculum bundles; Flow does not certify an official university audit or automatically enforce every aggregate residency/laboratory/general-education policy.

## Checks and rollback

Release checks cover school isolation, real MySQL persistence, account handoff/logout, course edits reaching students, notes/summaries, groups, personal tasks, generated PHP syntax, four production builds, and responsive screens at 390×844, 768×1024 and 1440×900. Existing unrelated `dev` test failures are recorded separately in `implementation.md`.

After upload, verify a real backup-email delivery and one approved student/advisor login. Confirm the school name, curriculum, course edit, own-school advising, and logout. Live mail delivery, provider credentials and final server permissions can only be confirmed on Aptitude.

If installation fails, its terminal message explains the stopped step; frontend entry files are not activated before successful school setup. Replaced files and legacy-data exports are in the private backup directory. Preserve those backups. Do not delete school tables or reimport a whole database to retry.

## Updating an already-extracted 883080c package

The small deployment update contains the HTML-preserving installer, its checksum metadata, and `update-staged-installer.php`. Run that helper with `--release` pointing to the extracted package in your home directory. It updates only staged files and the staged manifest; it does not change the website. Existing HTML is kept byte-for-byte except its recognized Vite module and stylesheet URLs. Current live authentication files are accepted only by their individually reviewed SHA256 fingerprints; further changes still stop deployment.

### Reviewed live-build preservation update

`update-reviewed-release.php` is a CLI-only updater for an **already extracted,
verified 883080c release**, with a companion release-generated `update.json`
and `payload/`. It verifies the staged files and update checksums, saves the
original staged manifest, adds reviewed previous versions, and writes the
manifest last. It never accepts the live website as its target. It is not a
general way to deploy a current source checkout over arbitrary server files.
Do not run it without the matching reviewed update package.

`deploy.php` also checks `reviewedEntryBuildFiles` before switching an existing
HTML entry away from that build. A familiar filename with subsequently changed
contents is rejected. Existing HTML is still patched only at its module `src`
and stylesheet `href`, with other content retained. Unknown server changes,
private configuration, existing directories, and unrelated assets remain
protected by the existing deployment checks.

Regression checks (from the repository root):

```sh
php src/tests/partner-parity/index_preservation_test.php
python3 src/tests/partner-parity/index_deployment_test.py
python3 src/tests/partner-parity/reviewed_release_update_test.py
```

The update ZIP used for the November 13 deployment was built from the then
reviewed release. Newer team features now in `dev` still require their normal
full release validation and migrations before a future deployment; the old
ZIP must not be described as a build of the latest `dev`.
