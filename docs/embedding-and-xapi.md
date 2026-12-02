# Embedding and xAPI capture

Embedded content reports what the learner does as
[xAPI](https://github.com/adlnet/xAPI-Spec) statements. Instead of talking to a
Learning Record Store itself, the content posts each statement to the page that
embeds it. The host page forwards it to its own server, which knows who the
learner is and what the content is embedded in.

## 1. Content to host page: postMessage

For every statement, the embedded page calls:

```js
window.parent.postMessage({
  context: 'h5p',
  action: 'xAPIStatement',
  statement: { /* xAPI statement */ }
}, '*');
```

H5P content can do this by listening to `H5P.externalDispatcher` for `xAPI`
events and posting `event.data.statement`. Other content can send the same
message; the `context: 'h5p'` value is kept for compatibility with existing H5P
hosts.

The same channel carries the H5P resizer's size messages
(`{ context: 'h5p', action: 'resize', scrollHeight }`), which the bridge uses
only to know that a frame has been sized.

### Message schema

```json
{
  "$schema": "https://json-schema.org/draft/2020-12/schema",
  "title": "xAPI statement message from embedded content",
  "type": "object",
  "required": ["context", "action", "statement"],
  "properties": {
    "context": { "const": "h5p" },
    "action": { "const": "xAPIStatement" },
    "statement": {
      "type": "object",
      "required": ["actor", "verb", "object"],
      "properties": {
        "actor": { "type": "object" },
        "verb": {
          "type": "object",
          "required": ["id"],
          "properties": {
            "id": { "type": "string", "format": "uri" },
            "display": { "type": "object", "additionalProperties": { "type": "string" } }
          }
        },
        "object": { "type": "object" },
        "result": { "type": "object" },
        "timestamp": { "type": "string", "format": "date-time" }
      }
    }
  }
}
```

The bridge accepts a message only when:

- the sender's origin is https and its host is in the configured
  `trustedOrigins` list (hostnames or origins; ports are ignored), or a
  subdomain of one; and
- the sender is one of the iframes the bridge manages
  (`iframe[data-content-connector]` by default).

Anything else is ignored.

## 2. Host page markup

```html
<meta name="csrf-token" content="...">

<iframe
  data-content-connector
  data-xapi-context='{"resource_id": 12, "session_id": 3}'
  src="https://repository.example/h5p/embed/123"
  allowfullscreen></iframe>

<script type="module">
  import { start } from '/vendor/content-connector/xapi-bridge.js';

  start({
    endpoint: '/content-connector/statements',
    trustedOrigins: ['repository.example'],
  });
</script>
```

`data-xapi-context` is any flat JSON object. The platform decides what goes in
it, typically identifiers of the place where the content is embedded. Call
`start()` after the iframes are in the document.

Each statement is sent on its own with `keepalive`, so a request in flight
survives the page being closed. Network errors, `429` and `5xx` responses
(except `501`) are retried with exponential backoff, honouring `Retry-After`,
up to five attempts and at most 30 seconds between attempts. Other failures,
such as `419` when the session has expired, are not retried.

When a statement is stored or finally fails, the bridge dispatches
`content-connector:statement-stored` or `content-connector:statement-failed` on
the iframe (bubbling), with `{ statement, context }` in `event.detail` and, on
failure, the HTTP `status` (0 for a network error). A statement waiting for a
retry when the page is closed is lost.

## 3. Host page to server: POST

```
POST /content-connector/statements
Content-Type: application/json
X-CSRF-TOKEN: ...
```

```json
{
  "statement": { "actor": {}, "verb": { "id": "http://adlnet.gov/expapi/verbs/answered" }, "object": {} },
  "context": { "resource_id": 12, "session_id": 3 }
}
```

### Request schema

```json
{
  "$schema": "https://json-schema.org/draft/2020-12/schema",
  "title": "Statement submission",
  "type": "object",
  "required": ["statement"],
  "properties": {
    "statement": {
      "type": "object",
      "required": ["actor", "verb", "object"],
      "properties": {
        "actor": { "type": "object" },
        "verb": {
          "type": "object",
          "required": ["id"],
          "properties": { "id": { "type": "string", "maxLength": 2048 } }
        },
        "object": { "type": "object" }
      }
    },
    "context": {
      "type": ["object", "null"],
      "maxProperties": 20,
      "propertyNames": { "pattern": "^[A-Za-z0-9_.-]{1,64}$" },
      "additionalProperties": {
        "anyOf": [
          { "type": "string", "maxLength": 255 },
          { "type": "number" },
          { "type": "boolean" },
          { "type": "null" }
        ]
      }
    }
  }
}
```

Responses:

| Status | Meaning |
|--------|---------|
| `201`  | Stored. Body: `{ "stored": true, "id": ... }` |
| `400`  | Body is not a JSON object. |
| `401`  | Not signed in (with the default middleware). |
| `413`  | Request larger than `statements.max_bytes` (64 KiB by default). |
| `422`  | Statement or context failed validation. |
| `429`  | Rate limit reached. |
| `501`  | The platform has not configured a statement store. |

`actor` and `object` must be present but may be empty objects. The endpoint
decodes the raw request body, so strings reach the application's
`StatementStore` exactly as sent (not trimmed, empty strings kept). JSON
objects become PHP arrays, so an empty object arrives as an empty array. The `string` length limit is in bytes, so for non-ASCII text the
character limit is lower.

## Trust

Neither the statement nor the context can be trusted: both pass through the
learner's browser. The actor in a statement is whatever the content reported
and is often an anonymous placeholder. A `StatementStore` should therefore:

- identify the learner by the authenticated user it receives, not by the
  statement's actor;
- check that this user may write to the records the context points at before
  linking the statement to them;
- treat scores and completion as self-reported by the content.
