# Flow: Degree Planning Portal

Flow is a full-stack web platform that helps college students plan their degree and stay on track to graduate. Instead of jumping between the degree audit, course catalog, spreadsheets, and advising notes, students and advisors get one place to see where a student is, what's left, and how to get to graduation.

## Features

**For students**

- **Flowsheet:** a visual map of completed, in-progress, and remaining courses against major requirements
- **Degree planner:** plan future semesters with prerequisite checks and elective choices
- **Flow AI:** a chat assistant that answers questions using the student's own degree progress, catalog prerequisites, to-dos, and meetings
- **Advising meetings:** book, reschedule, and cancel meetings with advisors, and message them
- **Interest groups:** posts, comments, events, attachments, and membership approvals
- **Notifications, to-do planner, transcript view, and GPA calculator**

**For advisors**

- Drag-and-drop **degree program builder** with CSV curriculum import
- Course catalog management, student grades, availability, and meeting records
- Assign to-dos to students and review their flowsheets

**Platform**

- Multi-school support with isolated sessions
- Security hardening: CSRF tokens, prepared statements, XSS protection, and secure session cookies
- 170+ automated test suites (PHP and JavaScript)

## Tech stack

- **Frontend:** React 19, Vite
- **Backend:** PHP REST controllers
- **Database:** MySQL
- **AI:** LLM chat via the Groq API

## Getting started

```sh
npm ci
```

Start PHP in one terminal and React in another:

```sh
php -S 127.0.0.1:8080 -t src
```

```sh
npm run dev
```

Open the Vite URL. Backend requests are proxied to PHP on port 8080. The default page is login; append `#/login`, `#/dashboard`, `#/profile`, `#/forgot-password`, `#/reset-password`, or `#/database-status` to switch pages.

### Configuration

Database-backed features need private configuration files, which are not committed. Copy the examples in `src/backend/config/` and fill in your own values:

- `database_information.php.example` → `database_information.php` (MySQL credentials)
- `flow_ai_config.php.example` → `flow_ai_config.php` (Groq API key for Flow AI)

The database schema and migrations are in `src/database/`.

### Production build

```sh
npm run build
```

This generates `src/app/`. To test it locally, open `http://127.0.0.1:8080/app/#/login`. To deploy, upload `src/app/`, `src/backend/`, and `src/assets/` to your web server, keeping their folder names.

### Tests

```sh
npm run format:check
npm run test:php
```

See the [repository and API guide](src/docs/repository-guide.md) for more detail.
