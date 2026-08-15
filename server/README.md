# Simple Analytics Server

The analytics application is framework-free PHP using PDO MySQL. One public entrypoint provides the collection API, dashboard route and error responses. The dashboard template is server-rendered HTML styled with Bootstrap from its CDN.

## Routes

### `POST /api/visits`

Accepts a JSON page-view event from `tracker.js`. A successful database insert returns:

```http
HTTP/1.1 201 Created
Content-Type: application/json
```

```json
{
  "status": "recorded",
  "eventId": 123
}
```

The endpoint:

1. Requires `Content-Type: application/json` and limits the body to 16 KB.
2. Accepts only the `page_view` event type.
3. Validates the public site token, visitor UUID and HTTP(S) page URL.
4. Looks up the registered client by token.
5. Requires the request origin and page URL origin to match `clients.domain` exactly.
6. Derives the stored page path from the validated URL.
7. Stores the raw event using a prepared PDO statement and a UTC server receipt time.

Expected error responses include `400` for malformed JSON, `401` for an unknown token, `403` for an unregistered or mismatched origin, `413` for an oversized body, `415` for another content type, and `422` for invalid fields.

### `OPTIONS /api/visits`

Handles the browser's automatic CORS preflight for the cross-origin JSON POST. It allows `POST`, `OPTIONS` and the `Content-Type` header only for an origin registered in the clients table.

### `GET /dashboard`

Renders the public analytics dashboard. It intentionally has no login for this assessment.

Filters are submitted as URL query parameters:

```text
/dashboard?client_id=1&start_date=2026-08-01&end_date=2026-08-15
```

An empty `client_id` selects all clients. Dates use `YYYY-MM-DD`, represent UTC calendar days, and are inclusive. The report groups rows by client and page path and calculates:

```sql
COUNT(DISTINCT events.visitorUuid)
```

The dashboard escapes all displayed database and filter values before rendering.

### `GET /`

Redirects to `/dashboard`.

## Database model

`database/schema.sql` creates the `simple_analytics` database and two tables:

- `clients`: `id`, `name`, exact allowed `domain`, public `token`, and audit timestamps;
- `events`: event type, client foreign key, visitor UUID, original page URL, derived page path, optional referrer and UTC receipt time.

The reporting indexes begin with client and receipt time to support date-filtered analytics. The foreign key prevents events from referencing a nonexistent client.

`database/seed.sql` idempotently registers:

```text
Acme demo website | http://client.local | myclienttoken
```

## Configuration

The PHP entrypoint reads:

```text
DB_HOST=127.0.0.1
DB_PORT=3306
DB_NAME=simple_analytics
DB_USER=root
DB_PASSWORD=
```

Docker Compose overrides these values to connect to the `mysql` service using the development-only `simple` database account.

## Recommended local setup

Use the repository root [README](../README.md) and Docker Compose. Docker provides Apache with PHP 8.3 and PDO MySQL, MySQL 8.4, the reverse proxy, database initialization and both local domains.

Within Docker, Apache serves:

- `/var/www/html/public/index.php` as the PHP entrypoint;
- `/tracker.js` through an alias to the read-only tracker source.

The `server/` directory is bind-mounted, so PHP and template changes are visible without rebuilding the container. Dockerfile or Apache configuration changes require `docker compose up --build -d`.
