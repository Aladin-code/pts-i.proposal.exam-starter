# Proposal Evaluation API

A Laravel 13 REST API starter with Sanctum token authentication, seeded test users, roles, divisions, and Pest tests.

The completed mini-service adds proposal management, division and assignment visibility, all 11 workflow transitions, and an activity timeline. Business operations use Actions, validation uses Form Requests, and JSON responses use API Resources.

The optional Bonus A frontend is implemented in Vue 3 and TypeScript under `frontend/`, with a centered monochrome layout.

## Requirements

- PHP 8.5
- Composer
- SQLite
- Node.js is not needed unless you choose to add a frontend SPA

## Setup

Manual setup:

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate:fresh --seed --force
```

On Windows, create `database/database.sqlite` before migrating if it does not exist (for example, `New-Item database/database.sqlite` in PowerShell).

Or use the provided Composer script, which runs the steps above for you:

```bash
composer setup
```

Start the local API after setup.

```bash
php artisan serve
```

The default address is `http://127.0.0.1:8000`. Send `Accept: application/json` and, for authenticated routes, `Authorization: Bearer <token>`. Send JSON bodies with `Content-Type: application/json`.

## Vue and TypeScript frontend

Keep the Laravel API running, then open a second terminal. The frontend uses npm and supports Node.js `^20.19.0` or `>=22.12.0`, matching Vite's engine requirement.

```bash
cd frontend
cp .env.example .env
npm install
npm run dev
```

Open the address printed by Vite. The default development port is 5173. The API base URL comes from `frontend/.env`.

```env
VITE_API_BASE_URL=http://127.0.0.1:8000/api/v1
```

The example value is also the fallback when a frontend `.env` file is absent. The existing Laravel CORS middleware handles local browser requests with Bearer authentication.

The interface includes login/logout, a filtered and paginated proposal list with status badges, loading and empty states, proposal creation and draft editing/deletion, a detail page, and an activity timeline. Workflow buttons come from the API's `allowed_transitions`. Transition dialogs collect comments and eligible assignees from `/assignees`. Validation errors appear in the forms, and failed reads have retry controls.

The typed API client is in `frontend/src/api.ts`, API types are in `frontend/src/types.ts`, and screen components are in `frontend/src/views/`. Sessions use per-tab `sessionStorage`. The user is restored through `/auth/me` after a refresh, and an expired token returns the user to sign-in. Dates are displayed in the browser's local timezone.

Additional frontend checks and production preview commands are available.

```bash
npm run typecheck
npm run build
npm run preview
```

## Seeded Test Accounts

All seeded accounts use the password `password`.

| Name             | Email                 | Role             | Division |
| ---------------- | --------------------- | ---------------- |----------|
| Pia Proponent    | proponent@example.test   | proponent        | RICUD    |
| Carlo Chief      | chief@example.test       | division_chief   | RICUD    |
| Sofia Senior     | senior@example.test      | senior_officer   | RICUD    |
| Marco Manager    | pm@example.test          | project_manager  | RICUD    |
| Rita Proponent   | proponent2@example.test  | proponent        | RDMD     |
| Dina Chief       | chief2@example.test      | division_chief   | RDMD     |
| Samuel Senior    | senior2@example.test     | senior_officer   | RDMD     |
| Mila Manager     | pm2@example.test         | project_manager  | RDMD     |

## Provided Auth Endpoints

All API routes use the `/api/v1` prefix.

### Log in

`POST /api/v1/auth/login`

Request payload:

```json
{
  "email": "proponent@example.test",
  "password": "password"
}
```

Success response (`200`):

```json
{
  "token": "<plain-text-token>",
  "token_type": "Bearer",
  "user": {
    "id": 1,
    "name": "Pia Proponent",
    "email": "proponent@example.test",
    "role": "proponent",
    "division": "RICUD"
  }
}
```

- Invalid credentials return `401` with `{"message": "Invalid credentials."}`.
- Missing or invalid fields return `422` with validation errors for `email` and/or `password`.

### Current user

`GET /api/v1/auth/me`

Header: `Authorization: Bearer <token>`

Success response (`200`) is the user object:

```json
{
  "id": 1,
  "name": "Pia Proponent",
  "email": "proponent@example.test",
  "role": "proponent",
  "division": "RICUD"
}
```

Requests without a valid token return `401`.

### Log out

`POST /api/v1/auth/logout`

Header: `Authorization: Bearer <token>`

Success response is `204` with no content. The token used no longer authenticates.

## What Is Already Included

- `App\Enums\Role` backed enum: `proponent`, `division_chief`, `senior_officer`, `project_manager`
- `App\Enums\Division` backed enum: `RICUD`, `RDMD`
- `role` and `division` columns on the `users` table (defaults: `proponent` and `RICUD`)
- `User` model with Sanctum API tokens and `role` / `division` casts to the `Role` and `Division` enums
- Factory states: `divisionChief()`, `seniorOfficer()`, `projectManager()`, and `forDivision(Division $division)`
- `LoginRequest` validation and `AuthController` for the endpoints above
- Seeded test accounts and starter Pest tests in `tests/Feature/AuthTest.php`

## Tests and Code Style

```bash
php artisan test
php vendor/bin/pint --test
```

Run `php vendor/bin/pint` to fix formatting before finishing.

## Proposal API

All endpoints below require a Bearer token and use the `/api/v1` prefix.

| Method | Path | Success response |
| --- | --- | --- |
| GET | `/assignees` | `200`, `{data: [{id, name, role, division}]}` |
| GET | `/proposals` | `200`, Laravel resource paginator with `data`, `links`, and `meta` |
| POST | `/proposals` | `201`, created proposal |
| GET | `/proposals/{id}` | `200`, visible proposal |
| PATCH | `/proposals/{id}` | `200`, updated proposal |
| DELETE | `/proposals/{id}` | `204`, empty response body |
| POST | `/proposals/{id}/transitions` | `200`, updated proposal |
| GET | `/proposals/{id}/activities` | `200`, `{data: [...]}` in oldest-first order |

Create proposals with `title`, `description`, and `grant_type`. Title is required text up to 255 characters. Description is required text up to 5000 characters. Grant type is one of `policy`, `ips`, `iptm`, `rdmd`, or `philhealth`. The application derives ownership and division from the authenticated proponent and starts proposals at `draft`.

PATCH accepts any subset of the same three fields. Supplied fields must pass the creation validation rules. An empty PATCH succeeds. Edit and delete operations require an owner proponent and a draft proposal.

Proposal responses include all domain fields and `allowed_transitions` for the caller. Individual proposal responses put the fields at the JSON root. Proposal lists, activity lists, and assignee lists use a `data` wrapper.

### Visibility and assignees

| Role | Visible proposals | Assignee lookup |
| --- | --- | --- |
| Proponent | Own proposals | `403` |
| Division Chief | Own division | Senior Officers in own division |
| Senior Officer | Own division | Project Managers in own division |
| Project Manager | Assigned to that user | `403` |

Out-of-scope proposals are absent from lists and return `404` on direct access, including editing, deletion, transitions, and activities. A same-division Senior Officer can view a proposal before being assigned. Acting as Senior Officer requires the specific assignment. PM visibility and permission follow the assigned user ID. New PM selections must belong to the proposal's division.

### List filters

| Parameter | Validation and behavior |
| --- | --- |
| `status` | Optional valid proposal status |
| `grant_type` | Optional valid grant type |
| `q` | Optional string searched within the title |
| `page` | Integer at least 1, default 1 |
| `per_page` | Integer from 1 to 100, default 15 |

Supplied filters combine with the visibility scope. Invalid supplied values, including empty values, return `422`. Results sort by `created_at` descending, then ID descending for equal timestamps. Pagination links preserve query parameters.

```http
GET /api/v1/proposals?status=draft&grant_type=ips&q=rice&per_page=5&page=1
```

### Transitions

Use the same transitions endpoint for every step. `to` is required. Comments are optional except for T4, T6, and T11. Required comments must be nonempty after trimming and at most 2000 characters.

| Transition | From | To | Actor | Additional payload or effect |
| --- | --- | --- | --- | --- |
| T1 | `draft` | `division-review` | Owner proponent | Sets `submitted_at` |
| T2 | `division-review` | `senior-officer-review` | Same-division chief | `senior_officer_id`, same-division Senior Officer |
| T3 | `senior-officer-review` | `assigned` | Assigned Senior Officer | `project_manager_id`, same-division PM |
| T4 | `senior-officer-review` | `division-review` | Assigned Senior Officer | Required comment, clears Senior Officer assignment |
| T5 | `assigned` | `in-house-review` | Assigned PM | Optional comment |
| T6 | `in-house-review` | `returned-incomplete` | Assigned PM | Required comment |
| T7 | `returned-incomplete` | `resubmitted` | Owner proponent | Optional comment |
| T8 | `resubmitted` | `in-house-review` | Assigned PM | Optional comment |
| T9 | `in-house-review` | `recommended-for-approval` | Assigned PM | Optional comment |
| T10 | `recommended-for-approval` | `approved` | Same-division chief | Optional comment |
| T11 | `recommended-for-approval` | `disapproved` | Same-division chief | Required comment |

`approved` and `disapproved` are terminal. Every unlisted status pair returns `422`. Submission time is set by T1 and retained through the return/resubmit loop.

For example, the RICUD chief can endorse a submitted proposal to the seeded RICUD Senior Officer.

```http
POST /api/v1/proposals/1/transitions
```

```json
{
  "to": "senior-officer-review",
  "senior_officer_id": 3,
  "comment": "Endorsed for review."
}
```

Each successful transition stores exactly one activity in the same database transaction as the status and assignment updates. The activity response includes `id`, `actor` with `id`, `name`, and `role`, `from_status`, `to_status`, `comment`, and `created_at`. Ordering is `created_at` ascending, then ID ascending.

## Design decisions and assumptions

- Controllers connect Requests, Actions, and Resources. Actions perform business operations and recheck the saved state before writes. Separate transition Actions make each operation easy to trace during the code defense. T5 and T8 share `StartInHouseReview`.
- `Proposal::visibleTo()` centralizes the proposal scope. `ProposalWorkflow::targets()` and `canAct()` are shared by transition enforcement and `allowed_transitions`. Required payload fields are checked separately, so available targets describe actions a user may attempt.
- Transition error precedence is visibility `404`, invalid target or status pair `422`, forbidden actor `403`, then invalid payload `422`. Request authorization runs the first checks before field validation. Actions repeat the checks inside the write transaction.
- Edit and delete use visibility first, then the draft-status check, then the owner-proponent check. A different proponent receives `404` because their scope excludes the record. A same-division chief addressing a draft receives `403`.
- The brief lists five grant values while its field table refers to six. The implementation uses the five explicitly named values. Grant types are data and share the same workflow.
- PATCH remains draft-only, including after an incomplete return. T7 changes the status of the existing record. The API follows the explicit draft-edit rule when handling resubmission.
- Laravel's input trimming and empty-string normalization apply. Required comments have a 2000-character limit. Optional string comments are stored when supplied. The brief specifies that maximum for required comments.
- Title search uses a bound SQL `LIKE` parameter. `%` and `_` use the database's wildcard behavior.
- Referenced users are protected by foreign keys. Deleting a proposal cascades to its activities. Timestamp and enum serialization use the API Resources.

## Verification and requirement coverage

```bash
php artisan test
php vendor/bin/pint --test
composer validate --strict
```

The suite has 508 tests, including HTTP coverage of all 100 from/to status pairs. Full lifecycle scenarios exercise all seeded logins, both divisions, both final decisions, draft management, both return loops, and activity ordering. Transaction failure tests verify rollback when activity insertion fails.

Verification was repeated in a clean local clone using `composer setup`, `php artisan migrate:fresh --seed --force`, and the checks above. The cloned application was also served locally and passed 280 actual HTTP requests using all eight seeded accounts. Those checks exercised CRUD, filters, pagination, assignee validation, both return loops, activity ordering, approval, disapproval, terminal rejection, and logout/token revocation in both divisions.

Frontend verification includes TypeScript checking, a production build, and automated headless Chrome browser checks against an isolated local API. Browser checks cover login failures, CRUD, server validation, filters, pagination, empty states, assignee options, both return loops, approval/disapproval, the timeline, division scoping, session restoration, expiry, logout, and mobile layout.

| Scenario | Primary coverage |
| --- | --- |
| S1, draft management | `CreateProposalTest`, `ListProposalsTest`, `ViewProposalTest`, `UpdateProposalTest`, `DeleteProposalTest`, `SubmitProposalTest` |
| S2, chief endorsement | `AssigneeLookupTest`, `EndorseProposalTest` |
| S3, assignment and chief return | `AssignProjectManagerTest`, `ReturnToDivisionChiefTest` |
| S4, review and return/resubmit loop | `StartInHouseReviewTest`, `ReturnIncompleteProposalTest`, `ResubmitProposalTest`, `ResumeInHouseReviewTest`, `RecommendProposalTest`, `ProposalActivitiesTest` |
| S5, final decision and terminal states | `ApproveProposalTest`, `DisapproveProposalTest`, `TransitionMatrixTest` |
| Integrated HTTP scenarios | `ProposalScenarioTest`, both divisions and both decisions |

The `.env` file, Composer dependencies, Node dependencies, and SQLite database files are ignored by Git.

## AI use disclosure

OpenAI Codex was used as the development tool for this project. The candidate drove the work and made the decisions on architecture, structure, and the other design choices, while Codex wrote the code to implement them, which let development move faster than writing everything by hand. Codex also assisted with interpreting the supplied exam PDF, implementation, Pest tests, debugging, README edits, and local commits. Tools used during development included the local shell, PHP Artisan, Composer, Pint, Python PDF extraction, and Python HTTP clients. The starter authentication implementation was retained.

Codex also developed the Vue/TypeScript frontend and the browser verification using Playwright with headless Chrome, following the candidate's architecture and UI decisions. Browser checks used a separate local test database.

Candidate review during pairing covered the models, relationships, enum casts, request authorization and validation, query scopes, Query Builder, workflow rules, Actions, and Resources. The candidate also checked a role-denial response during manual API testing. Automated tests, formatting checks, Composer validation, and HTTP smoke checks were executed by Codex. This disclosure distinguishes the candidate's review from agent-run verification.

## Known limitations

- SQLite uses database transaction locking. The optional concurrent-request contract guaranteeing a `409` or `422` response for the losing request is outside the verified scope. Transactions and rollback tests cover atomic state and activity writes.
- The activity endpoint returns the complete timeline, as specified. Pagination is available on the proposal list.
- The optional exhaustive status-pair matrix is included. A config-driven workflow and third-party API documentation generator are outside the completed scope.

## License & attribution

This starter is released under the MIT License — Copyright (c) 2026 Jeremy Aliparo; see the `LICENSE` file for the full terms.

It is built on Laravel 13, Laravel Sanctum, Pest, and Pint. Third-party packages are installed via Composer and remain under their own licenses. See [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md) for Laravel skeleton/framework attribution and license text, and the note that this repository is not an official Laravel package and Laravel is a trademark of Taylor Otwell.

All seeded accounts, names, and emails are fictional test data (`@example.test` is a reserved test domain). This repository contains no production data, credentials, or confidential information.

