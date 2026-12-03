# Repository guide

## Source layout

```text
src/
  frontend/
    App.jsx                   Hash-based page routing and original per-page styles
    main.jsx                  React mount point
    pages/                    React page components and CSS by feature
    components/               Shared form controls and Flow header
    lib/api.js                PHP request helpers
    index.html                Single frontend entry document
  backend/
    controllers/              JSON endpoints for login, recovery, profile, dashboard, status
    features/                 PHP services, repositories, and student identity resolution
    config/                   Ignored private credentials and example configuration
  assets/images/flow-logo.png  One canonical logo, referenced directly
  app/                        Generated React site, ignored by Git
  tests/                      PHP tests
  database/                   Structure-only schema and migrations
  scripts/                    Test runner
  docs/                       Project documentation and task drafts
```

All page presentation is React. There are no standalone legacy HTML pages, PHP view templates, or imperative page scripts. PHP remains the backend; converting pages to React does not replace database logic. Page stylesheets are loaded one at a time so existing feature designs do not collide. Original page styles are bundled into JavaScript and rendered with their page, so navigation cannot leave a page waiting for a removed or stale stylesheet file.

## Run locally

Run `npm ci`, start `php -S 127.0.0.1:8080 -t src`, and run `npm run dev` in another terminal. Vite proxies /backend requests to PHP. Build with `npm run build`, then open `http://127.0.0.1:8080/app/` to verify the generated production site. Vite preview does not execute PHP; use the PHP server for complete app testing.

Configure the database by copying `src/backend/config/database_information.php.example` to `src/backend/config/database_information.php` and entering the environment's credentials. Never commit the real file. Recovery additionally requires an OTP secret, mail sender, reset page URL, and a configured PHP mail transport.

For a new MySQL 8 database, import `src/database/schema/flow.sql`. It contains structure only; enrollment status is excluded. Migrations 001 and 002 are already reflected in this snapshot. For an existing database, apply only outstanding migrations. To remove enrollment status if still present, run `ALTER TABLE students DROP COLUMN enrollment_status;` once. Repository changes do not alter a live database.

## Pages

| App hash            | Page                                                 |
| ------------------- | ---------------------------------------------------- |
| `#/register`        | Student account and profile creation                 |
| `#/login` (default) | Student/advisor/admin login                          |
| `#/dashboard`       | Student dashboard with existing demo data            |
| `#/profile`         | Database-backed student profile and interest editing |
| `#/forgot-password` | Request an emailed code                              |
| `#/reset-password`  | Submit verification code and new password            |
| `#/database-status` | Original database connection demo                    |

Hash routes work under the university's subdirectory without web-server rewrite rules. React navigation updates the page and active stylesheet without a full reload. Per-page form state clears when leaving that page.

## API endpoints

All paths below are relative to backend/controllers/. Responses are JSON.

| Path                                        | Methods         | Behavior                                                                |
| ------------------------------------------- | --------------- | ----------------------------------------------------------------------- |
| `auth/login.php`                            | POST JSON       | Validate email/password/role, establish session                         |
| `password-recovery/stu-forgot-password.php` | POST form       | Generic recovery response, issue code privately                         |
| `password-recovery/stu-reset-password.php`  | POST form       | Validate code and update password                                       |
| `student-profile/student-profile.php`       | GET / POST form | Read profile or add an interest                                         |
| `student-dashboard/student-home.php`        | GET             | Existing dashboard API; still uses its server-side development identity |
| `database-status.php`                       | GET             | Report original connection demo result                                  |

Registration uses five steps: Account, About you, Your academics, Interests & goals, and Review. The public `student-registration/student-create-account.php` endpoint issues a CSRF token on GET and atomically creates a student login and profile on POST, then signs the student in. The existing `student-registration/student-register.php` endpoint remains available for authenticated profile updates. See [account creation task tests](student-account-creation-task.md).

The profile resolves the student through the signed-in student's user_id or verified session email. An explicitly configured STUDENT_HOME_DEV_STUDENT_ID also supports server-side demos. It no longer silently chooses student 1. GET returns a csrfToken; interest POST must include it in X-CSRF-Token. Requests without an identity receive 401, and accounts with no matching student profile receive 404.

## Deployment

Build locally. Upload the contents of src/app, src/backend, and src/assets as app/, backend/, and assets/ in the team web directory. Keep the server's credentials under backend/config/database_information.php. Configure reset_url to end in /app/#/reset-password. Open /CSE442/2026-Fall/cse-442d/app/#/login. Do not upload node_modules or run Vite on Aptitude. The old student-register build directory and old page URLs are retired.

## Checks

Run `npm run build`, `npm run format:check`, and `npm run test:php`. PHP integration needs the server database and mail configuration. Browser verification covers route rendering, form controls, mobile layout, and error responses; successful database login, password reset, and profile saving must also be tested in the configured environment.

## Known unfinished features

- Dashboard retains its original demo student; its API is preserved but not connected to that presentation.
- Login and recovery still use different credential tables (users versus students).
- Courses, flowsheet, advising, career tools, logout, and remember-me remain placeholders.
- Advisor/admin login roles have no dashboard pages yet; React explains this after sign-in.
- Recovery still needs account-scoped code verification and failed-attempt enforcement.

Keep task branches and PRs scoped according to the course guidelines. This migration changes team frontend and API contracts, so review it together before deployment.

The default entry is login. Original page navigation and wording are preserved. No added site navigation, homepage, or separate sign-up page is included.
