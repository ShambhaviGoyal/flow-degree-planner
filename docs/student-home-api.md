# Student homepage backend

`GET src/api/student-home.php` returns JSON and disables response caching.
It uses the existing, ignored `src/database_information.php` configuration
and the team's PDO options and server-side `error_log` convention.

## Response contract

| Case | HTTP status | JSON example |
| --- | --- | --- |
| Student with active major | 200 | `{"studentName":"Alex","degree":{"programName":"Business Administration","department":null,"catalogYear":null,"status":"Active"}}` |
| Student without active major | 200 | `{"studentName":"Alex","degree":null}` |
| Student does not exist | 404 | `{"error":"Student not found."}` |
| Database/configuration/query failure | 500 | `{"error":"Unable to load student homepage right now."}` |
| Missing/invalid development identity | 401 | `{"error":"Student identification is unavailable."}` |
| Method other than GET | 405 | `{"error":"Method not allowed."}` |

Names and degree values come from the database; these examples are illustrative.
Blank or whitespace-only preferred names fall back to first names. SQL NULL
department and catalog year values remain JSON null. Only Active Major rows
qualify. If there are multiple, the lowest program_id wins deterministically.
No credits, program length, minor, or certificate data is returned.

## Temporary identity and login integration

No authentication/session implementation currently exists in the repository.
Set `STUDENT_HOME_DEV_STUDENT_ID` in the PHP server's environment to a positive
student ID for testing. There is no default ID and request parameters cannot
override it. All requests to that server use the same test student, so enable
this only in a controlled development environment with an appropriate test record.
Without the variable the endpoint returns 401 before accessing the database.

When login is integrated, replace the STUDENT IDENTIFICATION section with the
team's session initialization and authenticated user ID lookup, returning 401
when unauthenticated. Change `WHERE s.student_id = ?` to `WHERE s.user_id = ?`
and bind that session user ID. Remove the development environment variable and
fallback entirely. Keep the query's student/program join and response contract.
Do not accept a browser-supplied student or user ID as authentication.

## Aptitude testing

1. Deploy the new endpoint alongside the existing `src` files. Keep the existing
   `src/database_information.php` on the server; do not commit credentials.
2. Configure `STUDENT_HOME_DEV_STUDENT_ID` in the environment of the PHP process
   serving the development site. For Apache with mod_php and permitted overrides,
   a local server configuration or uncommitted `.htaccess` can use
   `SetEnv STUDENT_HOME_DEV_STUDENT_ID 123` (replace 123 with an existing test ID).
   PHP-FPM requires the administrator to expose the variable to its worker pool.
   Setting a variable in an SSH shell alone does not change the web server's environment.
3. If the deployment serves `src` as its document root, run:

   ```sh
   curl -i 'https://aptitude.cse.buffalo.edu/CSE442/2026-Fall/cse-442d/api/student-home.php'
   ```

   If the deployment instead serves the repository root, use
   `.../cse-442d/src/api/student-home.php`. The repository does not include the
   server's deployment mapping, so choose the path matching the deployed index.php.
4. Using existing test records, configure an ID with an active major, one with
   no active major (including a student with only minors/certificates), and an ID
   verified not to exist. Compare status and JSON against the table. Also check
   preferred-name fallback and nullable degree fields. Do not change records.
5. Test database failures in an isolated test deployment with an unavailable
   database configuration, leaving the shared site's working configuration intact.
   Confirm the response contains only the generic error. Remove the environment
   variable to verify 401, and send POST to verify 405 with `Allow: GET`.

With PHP installed, syntax-check using `php -l src/api/student-home.php`.
For a local server using the same existing database configuration:

```sh
STUDENT_HOME_DEV_STUDENT_ID=123 php -S 127.0.0.1:8000 -t src
curl -i http://127.0.0.1:8000/api/student-home.php
```

Replace 123 with your chosen test student ID. This task does not connect or
modify the student homepage frontend.
