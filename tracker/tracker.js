/**
 * Simple Tracker
 *
 * Usage:
 * <script src="http://analytics.local/tracker.js#myclienttoken" defer></script>
 */
(() => {
    "use strict";

    const STORAGE_KEY_PREFIX = "simple.visitor.";
    const DEFAULT_ENDPOINT = "http://analytics.local/api/visits";

    const createUuid = () => {
        // Available in current Chrome and Firefox when the page uses HTTPS.
        if (typeof crypto.randomUUID === "function") {
            return crypto.randomUUID();
        }

        // Plain HTTP custom domains are not secure contexts, so randomUUID()
        // may be unavailable during local development. getRandomValues() gives
        // us secure random bytes from which we can create a UUID v4.
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;

        const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, "0"));

        return [
            hex.slice(0, 4).join(""),
            hex.slice(4, 6).join(""),
            hex.slice(6, 8).join(""),
            hex.slice(8, 10).join(""),
            hex.slice(10, 16).join("")
        ].join("-");
    };

    const getVisitorId = siteToken => {
        const storageKey = `${STORAGE_KEY_PREFIX}${siteToken}`;

        try {
            const existingId = localStorage.getItem(storageKey);

            if (existingId) {
                return existingId;
            }

            const newId = createUuid();
            localStorage.setItem(storageKey, newId);
            return newId;
        } catch {
            // Storage can be blocked by browser privacy settings. The event can
            // still be sent, but this visitor will not retain the ID.
            return createUuid();
        }
    };

    const getSiteToken = script => {
        try {
            const fragment = new URL(script.src).hash.slice(1);
            return fragment ? decodeURIComponent(fragment) : null;
        } catch {
            return null;
        }
    };

    const sendPageView = (endpoint, event, debug) => {
        void fetch(endpoint, {
            method: "POST",
            mode: "cors",
            credentials: "omit",
            keepalive: true,
            headers: { "Content-Type": "application/json" },
            body: JSON.stringify(event)
        }).then(async response => {
            const responseBody = await response.json().catch(() => null);

            if (!response.ok) {
                const message = responseBody?.error || `HTTP ${response.status}`;
                throw new Error(message);
            }

            if (debug) {
                console.info("[Simple Tracker] Page view recorded", {
                    eventId: responseBody?.eventId,
                    pagePath: event.pagePath,
                    visitorId: event.visitorId
                });
            }
        }).catch(error => {
            // Analytics is best-effort and must never break the client website.
            if (debug) {
                console.error("[Simple Tracker] Page view failed", error);
            }
        });
    };

    // This is the <script> element currently executing tracker.js.
    const trackerScript = document.currentScript;

    if (!(trackerScript instanceof HTMLScriptElement)) {
        return;
    }

    const siteToken = getSiteToken(trackerScript);

    if (!siteToken) {
        return;
    }

    const pageUrl = new URL(location.href);
    const event = {
        eventType: "page_view",
        siteToken,
        visitorId: getVisitorId(siteToken),
        pageUrl: pageUrl.href,
        pagePath: pageUrl.pathname,
        referrer: document.referrer || null
    };

    const debug = trackerScript.dataset.debug === "true";
    sendPageView(DEFAULT_ENDPOINT, event, debug);
})();
