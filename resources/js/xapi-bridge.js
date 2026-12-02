/**
 * xAPI bridge: forwards xAPI statements that embedded learning content posts to
 * the host page on to a server endpoint.
 *
 * Embedded content (an H5P iframe, for example) sends
 *   { context: 'h5p', action: 'xAPIStatement', statement: { ... } }
 * with window.parent.postMessage. The bridge accepts the message only from a
 * trusted https origin and only from one of the iframes it manages, then POSTs
 * { statement, context } to the endpoint, where `context` is the JSON object in
 * the iframe's data-xapi-context attribute.
 *
 * Each statement is sent on its own, with keepalive so that it survives the
 * page being closed. Network errors, 429 and 5xx responses (except 501) are
 * retried with backoff; other failures (such as 419 after the session expired)
 * are not, and are reported with a content-connector:statement-failed event.
 *
 * See docs/embedding-and-xapi.md for the full protocol.
 */

const DEFAULTS = {
    endpoint: null,
    trustedOrigins: [],
    iframeSelector: 'iframe[data-content-connector]',
    csrfToken: null,
    resizeFallbackMs: 5000,
    maxAttempts: 5,
    retryBaseMs: 1000,
    maxRetryDelayMs: 30000,
};

/**
 * Reduce a trusted-origin entry to the hostname a browser reports for it, so
 * that 'vara.h5p.ee', 'https://vara.h5p.ee', 'vara.h5p.ee:8443' and Unicode
 * names (compared in their punycode form) all work. Ports are ignored.
 *
 * @param {string} entry
 * @returns {string}
 */
export function normalizeHost(entry) {
    const value = String(entry).trim();

    if (value === '') {
        return '';
    }

    try {
        return new URL(value.includes('://') ? value : 'https://' + value).hostname;
    } catch {
        return '';
    }
}

/**
 * True when the origin is https and its host is one of the trusted hosts or a
 * subdomain of one.
 *
 * @param {string} origin
 * @param {string[]} trustedHosts
 * @returns {boolean}
 */
export function isTrustedOrigin(origin, trustedHosts) {
    let url;
    try {
        url = new URL(origin);
    } catch {
        return false;
    }

    if (url.protocol !== 'https:') {
        return false;
    }

    const hostname = url.hostname.toLowerCase();

    return trustedHosts.map(normalizeHost).some((host) => {
        return host !== '' && (hostname === host || hostname.endsWith('.' + host));
    });
}

/**
 * Parse the JSON object in a data-xapi-context attribute. Anything that is not
 * a plain object yields an empty context.
 *
 * @param {string|undefined} raw
 * @returns {Record<string, unknown>}
 */
export function parseContext(raw) {
    if (!raw) {
        return {};
    }

    try {
        const value = JSON.parse(raw);
        return value && typeof value === 'object' && !Array.isArray(value) ? value : {};
    } catch {
        return {};
    }
}

/**
 * Whether a failed attempt is worth retrying: network errors (status 0), rate
 * limiting and server errors. 501 means the platform has no statement store,
 * which retrying will not fix.
 *
 * @param {number} status
 * @returns {boolean}
 */
export function isRetryable(status) {
    return status === 0 || status === 429 || (status >= 500 && status !== 501);
}

/**
 * Delay before the next attempt, in milliseconds. A Retry-After header in
 * seconds wins over exponential backoff; both are capped at maxMs.
 *
 * @param {number} attempt     1 for the first retry.
 * @param {number} baseMs
 * @param {string|null} retryAfter
 * @param {number} maxMs
 * @returns {number}
 */
export function retryDelay(attempt, baseMs, retryAfter = null, maxMs = 30000) {
    const seconds = Number(retryAfter);

    if (retryAfter !== null && retryAfter !== '' && Number.isFinite(seconds) && seconds >= 0) {
        return Math.min(seconds * 1000, maxMs);
    }

    return Math.min(baseMs * 2 ** (attempt - 1), maxMs);
}

/**
 * Start listening for statements.
 *
 * @param {object} options
 * @param {string} options.endpoint            URL the statements are POSTed to.
 * @param {string[]} options.trustedOrigins    Hosts allowed to send statements, e.g. ['vara.h5p.ee'].
 * @param {string} [options.iframeSelector]    Selector of the managed iframes.
 * @param {string|null} [options.csrfToken]    Sent as X-CSRF-TOKEN; read from <meta name="csrf-token"> when omitted.
 * @param {number} [options.resizeFallbackMs]  Height fallback for content that never reports its size; 0 turns it off.
 * @param {number} [options.maxAttempts]       Attempts per statement, including the first.
 * @param {number} [options.retryBaseMs]       First retry delay; doubles on each retry.
 * @param {number} [options.maxRetryDelayMs]   Upper bound for one retry delay, including Retry-After.
 * @returns {{ stop: () => void }}
 */
export function start(options) {
    const config = { ...DEFAULTS, ...options };

    if (!config.endpoint) {
        throw new Error('xapi-bridge: an endpoint is required');
    }

    if (!Array.isArray(config.trustedOrigins) || config.trustedOrigins.length === 0) {
        throw new Error('xapi-bridge: at least one trusted origin is required');
    }

    const csrfToken = config.csrfToken
        ?? document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
        ?? null;

    let stopped = false;
    const timers = new Map();

    const frames = () => Array.from(document.querySelectorAll(config.iframeSelector));
    const frameFor = (source) => frames().find((frame) => frame.contentWindow === source) ?? null;

    // setTimeout that stop() can cancel. The promise resolves early on stop().
    function wait(ms) {
        return new Promise((resolve) => {
            const id = setTimeout(() => {
                timers.delete(id);
                resolve();
            }, ms);
            timers.set(id, resolve);
        });
    }

    function dispatch(frame, name, detail) {
        frame.dispatchEvent(new CustomEvent('content-connector:' + name, { bubbles: true, detail }));
    }

    async function post(statement, context) {
        const headers = { 'Content-Type': 'application/json', Accept: 'application/json' };

        if (csrfToken) {
            headers['X-CSRF-TOKEN'] = csrfToken;
        }

        try {
            const response = await fetch(config.endpoint, {
                method: 'POST',
                headers,
                credentials: 'same-origin',
                keepalive: true,
                body: JSON.stringify({ statement, context }),
            });

            return { status: response.status, ok: response.ok, retryAfter: response.headers.get('Retry-After') };
        } catch {
            return { status: 0, ok: false, retryAfter: null };
        }
    }

    // Each statement is delivered independently, so one statement waiting for a
    // retry does not hold back the ones after it.
    async function deliver(statement, frame, context) {
        for (let attempt = 1; ; attempt++) {
            const result = await post(statement, context);

            if (stopped) {
                return;
            }

            if (result.ok) {
                dispatch(frame, 'statement-stored', { statement, context });
                return;
            }

            if (!isRetryable(result.status) || attempt >= config.maxAttempts) {
                console.warn('xapi-bridge: storing a statement failed with status', result.status);
                dispatch(frame, 'statement-failed', { statement, context, status: result.status });
                return;
            }

            await wait(retryDelay(attempt, config.retryBaseMs, result.retryAfter, config.maxRetryDelayMs));

            if (stopped) {
                return;
            }
        }
    }

    // Some content types never answer the resizer handshake and would stay at
    // their minimum height, so give them a usable height after a while.
    function armResizeFallback(frame) {
        if (!config.resizeFallbackMs) {
            return;
        }

        wait(config.resizeFallbackMs).then(() => {
            if (!stopped && frame.isConnected && !frame.dataset.contentConnectorSized) {
                frame.style.height = Math.min(640, Math.round(window.innerHeight * 0.75)) + 'px';
            }
        });
    }

    frames().forEach(armResizeFallback);

    // One capturing listener covers iframes rendered after start() as well
    // (load does not bubble, but it can be captured).
    function onLoad(event) {
        if (event.target instanceof HTMLIFrameElement && event.target.matches(config.iframeSelector)) {
            armResizeFallback(event.target);
        }
    }

    document.addEventListener('load', onLoad, true);

    function onMessage(event) {
        if (!isTrustedOrigin(event.origin, config.trustedOrigins)) {
            return;
        }

        const data = event.data;

        if (!data || typeof data !== 'object' || data.context !== 'h5p') {
            return;
        }

        const frame = frameFor(event.source);

        if (!frame) {
            return;
        }

        if (data.action === 'resize' && data.scrollHeight > 0) {
            frame.dataset.contentConnectorSized = '1';
            return;
        }

        if (data.action === 'xAPIStatement' && data.statement && typeof data.statement === 'object') {
            // Read the context now: the iframe may be reused for other content
            // before a retried statement is finally sent.
            deliver(data.statement, frame, parseContext(frame.dataset.xapiContext));
        }
    }

    window.addEventListener('message', onMessage);

    return {
        stop() {
            stopped = true;
            window.removeEventListener('message', onMessage);
            document.removeEventListener('load', onLoad, true);
            timers.forEach((resolve, id) => {
                clearTimeout(id);
                resolve();
            });
            timers.clear();
        },
    };
}
