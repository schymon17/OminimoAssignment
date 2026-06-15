# Ominimo Blogging API

Laravel API prepared for the backend developer interview assignment. It covers posts, comments, roles, tagging, comment moderation, async risk scoring, reports, queues, scheduler, seed data, tests, and Docker.

## Stack

- Laravel 13, PHP 8.4
- Laravel Sanctum token authentication
- MySQL 8.4 in Docker
- Database queue worker for risk scoring and notifications
- Nginx + PHP-FPM

## Run with Docker

```bash
cp .env.example .env
docker-compose up -d --build
docker-compose exec app php artisan key:generate
docker-compose exec app php artisan migrate --seed
```

The API runs at `http://localhost:8083/api`.

Seeded users all use password `password`:

- `admin@example.com`
- `moderator@example.com`
- `test@example.com`

## Local Run

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate --seed
php artisan queue:work
php artisan serve
```

For local SQLite testing, set `DB_CONNECTION=sqlite` and create `database/database.sqlite`.

## Auth Examples

Register:

```bash
curl -X POST http://localhost:8083/api/register \
  -H "Content-Type: application/json" \
  -d '{"name":"Sam Writer","email":"sam@example.com","password":"password"}'
```

Login:

```bash
curl -X POST http://localhost:8083/api/login \
  -H "Content-Type: application/json" \
  -d '{"email":"test@example.com","password":"password"}'
```

Use the returned token:

```bash
TOKEN="paste-token-here"
curl http://localhost:8083/api/posts \
  -H "Authorization: Bearer $TOKEN"
```

## Main Endpoints

- `POST /api/register`, `POST /api/login`, `POST /api/logout`
- `GET /api/posts`, `POST /api/posts`, `GET /api/posts/{post}`, `PUT /api/posts/{post}`, `DELETE /api/posts/{post}`
- `PUT /api/posts/{post}/tags`
- `GET /api/comments`, `POST /api/comments`, `GET /api/comments/{comment}`, `PUT /api/comments/{comment}`, `DELETE /api/comments/{comment}`
- `POST /api/comments/{comment}/flag`, `DELETE /api/comments/{comment}/flag`
- `GET /api/tags`
- `GET /api/reports/posts`, `GET /api/reports/comments`, `GET /api/reports/analytics`
- `GET /api/reports/posts/export`, `GET /api/reports/comments/export`

## Sample API Calls

Create a post with tags:

```bash
curl -X POST http://localhost:8083/api/posts \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"title":"Garage fire claim","content":"A fire caused visible damage to the garage door and nearby wall.","tags":["Claims","Property"]}'
```

Add a comment:

```bash
curl -X POST http://localhost:8083/api/comments \
  -H "Authorization: Bearer $TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"post_id":1,"body":"I checked the attached photos and the description looks consistent."}'
```

Filter post reports with AND logic:

```bash
curl "http://localhost:8083/api/reports/posts?risk_level=high&min_comments=2&logic=and&sort=comments_count&direction=desc" \
  -H "Authorization: Bearer $TOKEN"
```

Filter comment reports with OR logic:

```bash
curl "http://localhost:8083/api/reports/comments?flagged=1&user_role=user&logic=or" \
  -H "Authorization: Bearer $TOKEN"
```

## API Documentation

Import `docs/postman_collection.json` into Postman. The collection uses:

- `base_url`: `http://localhost:8083/api`
- `token`: paste the token returned by `POST /api/login`

## CSV Export

Report exports accept the same filters, sorting, and AND/OR logic as the JSON report endpoints. The CSV files open cleanly in Excel or Google Sheets.

```bash
curl "http://localhost:8083/api/reports/posts/export?risk_level=high&logic=and" \
  -H "Authorization: Bearer $TOKEN" \
  -o posts-report.csv

curl "http://localhost:8083/api/reports/comments/export?flagged=1&logic=and" \
  -H "Authorization: Bearer $TOKEN" \
  -o comments-report.csv
```

## Risk Scoring

`App\Services\RiskAssessmentService` calculates the post risk score:

- keyword `accident`, `fire`, `theft`, or `damage`: +50
- content shorter than 50 characters: +10
- default base score: 20

The `CalculatePostRisk` queue job runs after post creation and updates `risk_score` and `risk_level`. High-risk posts dispatch `NotifyHighRiskPost`, which currently logs the notification payload.

## Authorization

- Admins have full access.
- Users can edit and delete their own posts and comments.
- Moderators can flag, unflag, and remove comments.
- Policies live in `app/Policies`.

## Background Work

- Queue worker: `php artisan queue:work`
- Archive old posts manually: `php artisan posts:archive-old --days=365`
- Scheduler entry: daily archive run at 02:30 in `routes/console.php`

## Tests

```bash
php artisan test
```

The test suite covers:

- registration, login, invalid credentials, and API unauthenticated responses
- post CRUD, ownership rules, admin override, tags, eager-loaded show response
- comment CRUD, ownership rules, moderator delete/flag/unflag flow
- reports, analytics, JSON filters, CSV exports for posts and comments
- queued risk scoring and high-risk notification dispatch
- scheduled archive command behavior
- risk assessment service scoring boundaries
