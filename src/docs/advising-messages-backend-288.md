# Card #288 — Backend: Add student-advisor messaging to Meetings

Implements the existing frontend contract on `#288-Student-Advisor-Messaging-Backend`, created from dev `aba4bbe` (frontend PR #232 already merged). This task blocks the existing messaging story #283; the frontend handoff's earlier planned backend number #285 is superseded by the user's explicit #288. No board assignments or status updates are performed by this implementation.

## Behavior

- `GET backend/controllers/advising-messages/threads.php`: only current assigned students/advisor, including a stable empty thread before the first message. Pending requests alone grant no access.
- `GET backend/controllers/advising-messages/messages.php?thread_id=s101-a10`: full authorized conversation, server-derived sender name, `mine`, UTC timestamps and stored versions. Thread identifiers are opaque to clients; the numeric pair is not an access token.
- `POST` to messages.php sends the JSON `thread_id`, `body`, `request_key`; `PUT` edits with the additional `message_id`. Both require `X-CSRF-Token` from the authorized messages GET. The body is plain text, trimmed like JavaScript, 1–2,000 Unicode code points. Sender/role/timestamps/history supplied by a client are ignored.
- New sends return 201; edit and identical-key replays return 200. Reused keys with another operation/thread/message/body return 409. Invalid input returns 422; missing sessions 401; unsupported roles, invalid CSRF or editing the other participant's message 403; missing/inaccessible/revoked threads 404; storage failures 503. Unsupported methods return 405 and Allow headers. No SQL, message text or credentials are exposed in errors/logs.
- Transactions preserve message, version and retry-key consistency. The current relationship is locked during reads and writes. A short sender mutex prevents concurrent duplicate retries across threads without locking user foreign-key rows and deadlocking opposing replies. Original creation time is preserved on edit. Versions are append-only through this API and returned to both currently authorized participants.
- Reassignment immediately removes former-thread access. A newly assigned advisor receives a different pair/thread and never inherits the previous advisor's history. If the exact same student/advisor pair is assigned again later, its stored history becomes available again. No message deletion/read receipts/attachments/notifications are added.

## Storage and school isolation

Migration `src/database/migrations/057_advising_messages.sql` adds `advising_messages`, `advising_message_versions`, and `advising_message_requests` in the EXISTING database. The demo `messages` table is untouched. Current relationships remain in `student_advisor_relationships`; no assignment is created by messaging. School runtimes use the corresponding `flow_bfs_`, `flow_sbu_`, and `flow_bing_` tables with existing school session/bootstrap enforcement.

The canonical empty-database snapshot and school schema composer include the new tables. The CLI migration defaults to a read-only check, skips absent school namespaces, validates required existing tables, serializes installation, and can be rerun safely after partial MySQL DDL. It creates no database or account and imports no seed data. Existing incompatible messaging columns stop installation for review rather than being overwritten.

## Aptitude deployment — backend only

The frontend must already be deployed from its owner's source. This backend package never includes app/index.html, assets, credentials, the account seed, or test-session routers. Do not rerun `src/database/seed/messaging/test-accounts-284.sql`; the five named accounts already exist on Aptitude according to the frontend handoff. Cattle was not seeded or changed.

1. Generate the backend-only ZIP from this task branch with `python src/scripts/package-advising-messages.py --output /absolute/new/release/folder`. Unzip it and upload the extracted release folder into your Aptitude home directory, OUTSIDE the website.
2. In the Aptitude terminal, enter that folder. Run the check, then apply only if it succeeds:

```sh
php install.php --target=/data/web/CSE442/2026-Fall/cse-442d
php install.php --target=/data/web/CSE442/2026-Fall/cse-442d --apply
```

Identical files are skipped. Existing different files are preserved and cause a stop for comparison. The installer never replaces a teammate's existing implementation. Missing partner runtimes are skipped instead of being created. If a folder is not writable, its owner must grant the team group the needed access; do not use 777.

3. From the team folder, check the additive school allowlist patch, then apply with a new backup directory:

```sh
cd /data/web/CSE442/2026-Fall/cse-442d
php scripts/apply-advising-message-scope.php
php scripts/apply-advising-message-scope.php --backup-dir=/path/to/messaging-scope-backup --apply
```

This inserts only missing message table names in each existing runtime helper. It preserves the rest of the live helper byte-for-byte, including teammates' newer table names. Unknown helper structure stops the patch. No frontend rebuild is required.

4. Back up the existing database using phpMyAdmin Export. Then check and apply the new tables:

```sh
php scripts/apply-advising-messages.php
php scripts/apply-advising-messages.php --apply
php scripts/apply-advising-messages.php
```

All three commands must report success. The last should show no remaining tables. Do not additionally import the empty-database snapshot or seed accounts. Keep the scoped helper backups and database export; rollback should preserve stored messages/versions rather than dropping tables.

5. Sign in normally at https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442d/app/#/login and open Meetings → Messages. Use the already-provisioned synthetic Student A `flow284.student.a@buffalo.edu`, Student B `flow284.student.b@buffalo.edu`, Student C `flow284.student.c@buffalo.edu`, Advisor A `flow284.advisor.a@buffalo.edu`, and Advisor B `flow284.advisor.b@buffalo.edu`, all with test password `Flow284!Messages`. Select the correct account type. A/B are assigned to Advisor A; C and Advisor B are unassigned. For partner accounts use their normal school login and an existing within-school assignment.

## Developer tests

1. **Finds leaks across conversations or revoked assignments:** run `php src/tests/advising_messages_test.php` and `php src/tests/advising_messages_guards_test.php`. Fixtures: `src/tests/fixtures/advising_messages.php`. Expected: all checks pass; unrelated students/advisors/admins and revoked relationships cannot read or edit. Empty assignments return empty threads.
2. **Finds duplicate sends, missing history or partial writes:** the same unit suite verifies send/edit replays, immutable prior versions, sender-local keys and forced write rollback. `src/tests/advising_messages_mysql_test.php` additionally checks real transactions, check/apply/repeat migrations and all four table namespaces. It runs only with an explicit NEW disposable local `FLOW_MESSAGING_TEST_DSN` named `flow_messaging_test_<8 hex characters>`; otherwise reports SKIP, never a pass. MySQL fixture: `src/tests/fixtures/advising_messages_mysql.php`.
3. **Finds mismatched API payloads, CSRF/method failures or simultaneous retry bugs:** `src/tests/advising_messages_http_test.py` exercises real endpoints on a disposable loopback multi-worker PHP server. It covers actual POST/PUT/GET, Unicode, invalid JSON, two participants, replay conflicts, four concurrent sends with the same key, opposing sends, history, revocation and school-cookie replay. No production URL is accepted.
4. **Finds destructive school deployment changes:** `php src/tests/advising_message_scope_test.php` verifies the additive runtime patch preserves unrelated bytes. `python src/tests/advising_messages_package_test.py` verifies strict-type school bootstrap injection, package boundaries, no-clobber installation, tampering detection and repeated installs.
5. **Finds frontend integration regressions:** `node --test src/tests/frontend/advising_messages_test.mjs` uses the teammate's unchanged adapter/route tests. The production Vite build must succeed. A real browser was also checked against actual local MySQL: student send, author edit, recipient read/full original+current history, and advisor reply all persisted successfully.

### Reproducing actual HTTP tests

Create an EMPTY disposable local MySQL database named `flow_messaging_test_<8 hex characters>` yourself. Never use the team's deployed database. Set `FLOW_MESSAGING_TEST_DSN` to `mysql:host=127.0.0.1;port=<local-port>;dbname=<test-database>;charset=utf8mb4`, and `FLOW_MESSAGING_TEST_USER`/`FLOW_MESSAGING_TEST_PASSWORD` for that local database. Run the MySQL test once to provision fixtures, then:

```
python src/tests/fixtures/prepare_advising_messages_http.py --output /absolute/new/disposable/http-folder
```

Create a local session folder. Start PHP from this repository with `FLOW_MESSAGING_HTTP_TEST=1`, `FLOW_MESSAGING_HTTP_ROOT` set to that generated folder, and `PHP_CLI_SERVER_WORKERS=4`; use `php -d session.save_path=<local-session-folder> -S 127.0.0.1:5290 src/tests/fixtures/advising_messages_http_router.php`. Then run the Python HTTP test. The HTTP suite revokes its disposable assignments at the end, so use a freshly provisioned test database for a new full run. The generated folder contains local TEST configuration and must never be uploaded to Aptitude.

## Validation and implementation notes

The original frontend report used mocked HTTP. The backend checks here use actual MySQL and school bootstraps in addition to unit fixtures. During implementation, a stopped old local database fixture was replaced with a fresh isolated instance; an SQL-comment parsing bug in the migration runner was fixed before integration passed. Sender serialization was designed to avoid foreign-key deadlocks during simultaneous student/advisor replies. Tests, source paths and results are recorded here; no board state was changed and no production messages were sent.

Standards reviewed: https://webdev.cse.buffalo.edu/cse404/guidelines/ . Task work stays on a numbered branch from dev; no direct dev/main commits, force pushes, or live uploads are part of this implementation.

### Final recorded results

- Latest dev rechecked at `aba4bbe81a14648c4477eb70dcd4e71a863428c2`; no intervening changes and zero frontend diff.
- 54 backend unit checks; 8 pre-database endpoint guards; 6 additive scope-patch checks passed.
- 24 actual MySQL checks passed on a fresh disposable database, including all four namespaces and forced rollback.
- 187 real HTTP checks passed on four PHP workers, using the checked-in fixture generator and actual packaged school bootstraps. Concurrent same-key requests produced one 201 and three 200 responses with the same message ID; simultaneous opposing replies succeeded.
- 5 backend package preservation/tamper tests, 5 existing school packaging tests and 6 existing messaging frontend contract tests passed.
- Production React build passed; existing Vite large-bundle warning remains. Browser check against real local persistence verified student send/edit, advisor-visible original/current history, and advisor reply. No mocked API response was used for that check.
- No source frontend changes, live account changes, Aptitude deployment, GitHub push, PR or merge were performed for this task.
