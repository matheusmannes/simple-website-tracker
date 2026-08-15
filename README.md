# Simple Website Traffic Tracker

A small and simple website tracker and dashboard built. It includes:

- an JavaScript tracker;
- a framework-free PHP server;
- MySQL schema for clients and raw events;
- a public, server-rendered PHP and Bootstrap dashboard;
- a static client website for demo.

## How unique visits are counted

A unique visit means one browser visitor counted once for a particular client and page during the selected period.

For example, if the same browser opens `/about.html` five times in the selected period, the dashboard reports one unique visitor for that page. But all five page_view events are stored in MySQL.

Visitor identity is a random UUID stored in the tracked website's `localStorage`. A new identity is created when:
- uses another browser, browser profile or device
- uses private browsing
- clears that site's browser data.
IP addresses are not used.

## Project structure

```text
client-demo/                Static ACME pages to simulate the client
tracker/tracker.js          JS tracker
server/public/index.php     PHP server
server/templates/           Server-rendered dashboard frontend
database/schema.sql         MySQL schema
database/seed.sql           MySQL seed for demo
docker/                     PHP and reverse-proxy container configuration
scripts/                    For Windows hostsfile
compose.yaml                Docker compose file
```

## Architecture and data flow

```mermaid
flowchart TD
    Visitor["Visitor's browser"]
    Admin["Analytics admin browser"]
    Client["client.local<br/>Static website served by Nginx"]
    Tracker["tracker.js<br/>Executes in the visitor's browser"]
    API["analytics.local/api/visits<br/>Nginx → pure PHP"]
    Database[("MySQL<br/>Clients and raw events")]
    Dashboard["analytics.local/dashboard<br/>SSR HTML + Bootstrap"]

    Visitor -->|"Opens a tracked page"| Client
    Client -->|"Loads the embedded script"| Tracker
    Tracker -->|"POST page_view event"| API
    API -->|"Validates token, origin, UUID and URL"| Database
    Admin -->|"Opens dashboard and selects filters"| Dashboard
    Dashboard -->|"COUNT DISTINCT visitorUuid by client and page"| Database
    Database -->|"Results"| Dashboard
    Dashboard -->|"Renders table"| Admin
```

Docker Compose runs four long-lived services—reverse proxy, client, analytics and MySQL—plus a short-lived `database-setup` service that applies the schema and seed.

## Prerequisites

- Docker Desktop for Windows, running with Linux containers.
- Port 80 available on the host machine.
- Administrator access to add local hostnames.

No PHP or MySQL required, Docker setup takes care of that.

## Windows Setup

Open PowerShell with admin in the repository root and run below command:

```powershell
Set-ExecutionPolicy -Scope Process Bypass
.\scripts\configure-hosts.ps1
```

This adds these entries to the Windows hosts file and clears the DNS cache:

```text
127.0.0.1 client.local
127.0.0.1 analytics.local
```

Start the environment from a normal PowerShell:

```powershell
docker compose up --build -d
docker compose ps
```

`database-setup` should finish with exit code `0`; the other services should be running.
The first time takes a few minutes, because Docker downloads images.

## Use the system

Open these URLs:

- Client website: [http://client.local](http://client.local)
- Analytics dashboard: [http://analytics.local/dashboard](http://analytics.local/dashboard)

Navigate through Home, Products and About pages.
Then refresh the dashboard, or you may choose start and end dates, and apply the filters.

Reloading a client page inserts another raw event but does not increase the unique count for the same visitor and period.
To test that check [How unique visits are counted](#how-unique-visits-are-counted).

## Demo client and tracker embed

The database seed registers:

```text
Client: Acme demo website
Origin: http://client.local
Token:  myclienttoken
```

Every demo page contains this development embed:

```html
<script
  src="http://analytics.local/tracker.js#myclienttoken"
  data-debug="true"
  defer
></script>
```

`data-debug="true"` writes successful and failed delivery information to the browser console.

```html
<script src="http://analytics.local/tracker.js#myclienttoken" defer></script>
```

See [tracker/README.md](tracker/README.md) for more info.

## API

The tracker sends JSON to:

```text
POST http://analytics.local/api/visits
```

Example payload:

```json
{
  "eventType": "page_view",
  "siteToken": "myclienttoken",
  "visitorId": "550e8400-e29b-41d4-a716-446655440000",
  "pageUrl": "http://client.local/products.html",
  "pagePath": "/products.html",
  "referrer": "http://client.local/"
}
```

The PHP server checks the token, request origin and page URL origin to match the database client.
Insert the event with server generate UTC and returns `201 Created` and the event ID.

The browser sends an automatic `OPTIONS` request before the cross-origin JSON POST. The PHP entrypoint validates that preflight against the registered client domains and returns the required CORS headers.

See [server/README.md](server/README.md) for routes, configuration and validation behavior.

## Database

The schema is in `database/schema.sql` and contains:

- `clients`: client name, exact allowed origin and public site token;
- `events`: raw event type, client id, visitor UUID, full URL, page path, referrer and UTC time.

`database/seed.sql` creates the Acme demo client. MySQL runs both scripts on a fresh volume, and `database-setup` reapplies them on Compose startup.

To see raw events:

```powershell
docker compose exec mysql mysql `
  -usimple -psimple_dev_password simple_analytics `
  -e "SELECT id, eventType, client_id, visitorUuid, pagePath, receivedAt FROM events ORDER BY id DESC LIMIT 20;"
```
## Stop or reset

Stop the containers but preserve collected events:

```powershell
docker compose down
```

Delete everything:

```powershell
docker compose down --volumes
```
