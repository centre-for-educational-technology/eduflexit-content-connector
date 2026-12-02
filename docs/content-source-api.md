# Content source search API

This is the HTTP API a learning-content repository implements so that a
learning platform using this package can search it. Vara (vara.h5p.ee) and
Sisuloome (sisuloome.e-koolikott.ee) implement it.

## Request

```
GET {search_url}?q={query}
Accept: application/json
Authorization: Basic ...      (optional)
```

| Parameter | Description |
|-----------|-------------|
| `q`       | Free-text query, at most 200 characters. The repository decides how to match it (title, keywords, description). |

Authentication is optional. When the platform is configured with a username
and password, it sends them as HTTP Basic authentication. Serve the API over
https.

## Response

`200 OK` with a JSON object that has a `materials` list:

```json
{
  "materials": [
    {
      "title": "Polygons: interior angles",
      "embedUrl": "https://repository.example/h5p/embed/123",
      "description": "Drag the angles to the right polygon.",
      "contentType": "H5P.DragQuestion",
      "language": "et",
      "license": "CC BY-SA 4.0",
      "thumbnailUrl": "https://repository.example/h5p/123/thumbnail.png"
    }
  ]
}
```

| Field          | Required | Description |
|----------------|----------|-------------|
| `title`        | yes      | Title shown to the teacher. |
| `embedUrl`     | yes      | Absolute http(s) URL the platform puts in an iframe `src`. |
| anything else  | no       | Passed through unchanged as extra fields of the material. `description`, `contentType`, `language`, `license` and `thumbnailUrl` are suggested names. |

Entries without a title or with an embed URL that is not an absolute http(s)
URL are ignored. A response without a `materials` list, or with a non-2xx
status, counts as a failure of that source; results from other sources are
still returned.

Return a bounded number of results (for example the 50 best matches). The
platform does not page.

## JSON Schema

```json
{
  "$schema": "https://json-schema.org/draft/2020-12/schema",
  "title": "Content source search response",
  "type": "object",
  "required": ["materials"],
  "properties": {
    "materials": {
      "type": "array",
      "items": {
        "type": "object",
        "required": ["title", "embedUrl"],
        "properties": {
          "title": { "type": "string", "minLength": 1 },
          "embedUrl": { "type": "string", "format": "uri", "pattern": "^https?://" },
          "description": { "type": "string" },
          "contentType": { "type": "string" },
          "language": { "type": "string" },
          "license": { "type": "string" },
          "thumbnailUrl": { "type": "string", "format": "uri" }
        },
        "additionalProperties": true
      }
    }
  }
}
```

## Embedding

The page at `embedUrl` must allow being framed by the platform's origin (no
`X-Frame-Options: DENY` or a `frame-ancestors` policy that excludes it). To
report learner activity, it posts xAPI statements to the parent window as
described in [embedding-and-xapi.md](embedding-and-xapi.md).
