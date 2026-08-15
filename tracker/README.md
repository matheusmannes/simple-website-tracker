# Simple Tracker

`tracker.js` is a dependency-free JavaScript tracker that can be embedded in a client website.
The ACME demo client already includes it on every HTML page.

## Embed

```html
<script src="http://analytics.local/tracker.js#myclienttoken" defer></script>
```

The value after `#` is the registered client's public site token.
Token as URL fragment  is read by the script but is not included in the browser's request for the JavaScript file.
The tracker includes it in the JSON event payload.

The token just identifies a client and PHP server also checks the browser origin and page URL match the domain registered for that client.

## Workflow

On each tracked page load, the script:

1. Reads the site token from its own script URL.
2. Looks for a visitor UUID in `localStorage`, scoped to that token.
3. Generates and persists a UUID when one is missing.
4. Collects the current URL, path and referrer.
5. Sends a raw `page_view` event to `http://analytics.local/api/visits`.

The request uses `keepalive: true` so a request that has already started can continue during navigation. Tracking is best-effort: delivery failures never prevent the client page from working.

## Event payload

```json
{
  "eventType": "page_view",
  "siteToken": "myclienttoken",
  "visitorId": "550e8400-e29b-41d4-a716-446655440000",
  "pageUrl": "http://client.local/product-notes.html",
  "pagePath": "/product-notes.html",
  "referrer": "http://client.local/products.html"
}
```

The server validates the URL and derives the stored page path from it instead of trusting the submitted `pagePath`. Reporting uses the server-controlled receipt time, not a browser-supplied timestamp.

## Visitor identity

The storage key is `simple.visitor.<site-token>`. This makes the identifier specific to the client token while using the tracked page's own browser storage.

The same UUID is reused for future pages and reloads until the browser data is cleared. A different browser, browser profile, device or private session receives another identifier. Changing IP address does not change it, and the tracker does not collect an IP address.

On secure pages, UUID creation uses `crypto.randomUUID()`. The `crypto.getRandomValues()` fallback supports local plain-HTTP custom domains such as `client.local` where `randomUUID()` may not be available.

## Development diagnostics

Add `data-debug="true"` to log delivery results without changing tracker behavior:

```html
<script
  src="http://analytics.local/tracker.js#myclienttoken"
  data-debug="true"
  defer
></script>
```

Successful delivery logs the event ID, page path and visitor UUID. Failed HTTP or network delivery logs an error. Omit this attribute for a quiet production embed.

## Endpoint configuration

This assessment build uses the endpoint in the tracker's `DEFAULT_ENDPOINT` constant:

```javascript
const DEFAULT_ENDPOINT = "http://analytics.local/api/visits";
```

The endpoint remains the same if someone downloads and self-hosts this JavaScript file. Change the constant when deploying the analytics server under a different origin.

## Loading behavior

The recommended `defer` attribute avoids blocking HTML parsing. The tracker executes after parsing and before `DOMContentLoaded`; adding another document-ready handler is unnecessary and would delay collection. Extremely short visits that navigate away before the script executes may not be recorded, which is an accepted best-effort analytics tradeoff.
