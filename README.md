# EduFlexit Content Connector

Connects learning-content repositories (H5P and other embeddable content) to
learning platforms. It covers three steps:

1. **Search**: one HTTP search contract that any content repository can
   implement, and a client that searches several repositories at once.
2. **Embed**: a browser bridge that receives xAPI statements from embedded
   content over `postMessage`, from trusted origins only.
3. **Capture**: a server endpoint that validates the statements and hands them
   to the platform's own storage.

Content repositories can use the specification in [`docs/`](docs) without any
code from this repository. Laravel platforms can install the package.

## Background

The connector was developed at the Centre for Educational Technology, Tallinn
University, in the EduFlexit project (2021-2027.1.01.25-1149). It is the
content-integration layer of Trajectory Builder (trajektoor.ee), a learning-path
environment for Estonian schools, which uses it to search and embed material
from Vara (vara.h5p.ee) and Sisuloome (sisuloome.e-koolikott.ee).

This repository contains only the integration layer. The learning-path model,
learner model, outcome prediction and learning analytics of EduFlexit are not
part of it.

## How it fits together

```mermaid
flowchart LR
    subgraph Repositories
        R1[Vara]
        R2[Sisuloome]
        R3[Your repository]
    end

    subgraph Platform
        UI[Teacher UI]
        P[Learner page]
        S[ContentSearch]
        E[Statement endpoint]
        ST[(Your StatementStore)]
    end

    UI -- query --> S
    S -- "GET ?q=" --> R1 & R2 & R3
    R1 & R2 & R3 -- "materials[]" --> S
    P -- "iframe src = embedUrl" --> R1
    R1 -- "postMessage xAPIStatement" --> P
    P -- "POST statement + context" --> E
    E --> ST
```

```mermaid
sequenceDiagram
    participant C as Embedded content (iframe)
    participant B as xapi-bridge.js (host page)
    participant E as POST /content-connector/statements
    participant S as StatementStore

    C->>B: postMessage {context: 'h5p', action: 'xAPIStatement', statement}
    B->>B: check https origin is trusted and sender is a managed iframe
    B->>E: {statement, context from data-xapi-context}
    E->>E: authenticate, validate statement and context, size limit
    E->>S: store(statement, user, context)
    S-->>E: id
    E-->>B: 201 {stored: true, id}
    B-->>C: dispatch content-connector:statement-stored on the iframe
```

## Data shapes

The full specifications and JSON Schemas are in
[`docs/content-source-api.md`](docs/content-source-api.md) and
[`docs/embedding-and-xapi.md`](docs/embedding-and-xapi.md). In short:

**Search response** (repository to platform)

```json
{
  "materials": [
    { "title": "Polygons: interior angles", "embedUrl": "https://repository.example/h5p/embed/123" }
  ]
}
```

`title` and `embedUrl` are required. Other fields are passed through.

**Statement message** (embedded content to host page)

```json
{ "context": "h5p", "action": "xAPIStatement", "statement": { "actor": {}, "verb": { "id": "..." }, "object": {} } }
```

**Statement submission** (host page to platform server)

```json
{ "statement": { "actor": {}, "verb": { "id": "..." }, "object": {} }, "context": { "resource_id": 12 } }
```

`context` is a flat object of up to 20 scalar values that the platform puts on
the iframe. The connector does not interpret it.

## For content repositories

To make your repository searchable and embeddable:

1. Implement `GET {search_url}?q=...` returning the response above
   ([spec](docs/content-source-api.md)).
2. Allow your embed pages to be framed by the platforms you work with.
3. Post xAPI statements to the parent window
   ([spec](docs/embedding-and-xapi.md)).

## For Laravel platforms

Requires PHP 8.2+ and Laravel 12 or 13.

```bash
composer require centre-for-educational-technology/eduflexit-content-connector
php artisan vendor:publish --tag=content-connector-config
php artisan vendor:publish --tag=content-connector-assets
```

### Configure sources

```dotenv
CONTENT_CONNECTOR_VARA_URL=https://vara.h5p.ee/api/search-materials
CONTENT_CONNECTOR_VARA_USERNAME=
CONTENT_CONNECTOR_VARA_PASSWORD=

CONTENT_CONNECTOR_SISULOOME_URL=https://sisuloome.e-koolikott.ee/api/search-materials
CONTENT_CONNECTOR_SISULOOME_USERNAME=
CONTENT_CONNECTOR_SISULOOME_PASSWORD=
```

Credentials for Vara and Sisuloome are issued by their operators. Add more
sources in `config/content-connector.php`. A source with a `url` uses the HTTP
contract. A source with a `class` is resolved from the container and must
implement `EduFlexit\ContentConnector\Contracts\ContentSource`, for
repositories with a different API.

### Search

```php
use EduFlexit\ContentConnector\ContentSearch;

$materials = app(ContentSearch::class)->search('polygon'); // list<Material>
$options = app(ContentSearch::class)->options('polygon');  // [embedUrl => title], for select inputs
```

A failing source is logged and skipped. Duplicate embed URLs are dropped.

### Store statements

Implement the store with your own model:

```php
use EduFlexit\ContentConnector\Contracts\StatementStore;
use EduFlexit\ContentConnector\Xapi\Statement;
use Illuminate\Contracts\Auth\Authenticatable;

final class DatabaseStatementStore implements StatementStore
{
    public function store(Statement $statement, ?Authenticatable $user, array $context): string|int|null
    {
        // The context comes from the browser: check that $user may write to it.
        $resource = Resource::findOrFail($context['resource_id'] ?? null);
        abort_unless($user && $user->can('view', $resource), 403);

        return XapiStatement::create([
            'user_id' => $user->getAuthIdentifier(),
            'resource_id' => $resource->id,
            'verb' => $statement->verbDisplay(),
            'result' => $statement->result(),
            'statement' => $statement->toArray(),
        ])->id;
    }
}
```

Register it and turn on the routes:

```dotenv
CONTENT_CONNECTOR_STATEMENT_STORE="App\Xapi\DatabaseStatementStore"
CONTENT_CONNECTOR_ROUTES=true
```

This adds:

| Route | Default middleware |
|-------|--------------------|
| `GET /content-connector/search?q=` | `web`, `auth`, `throttle:60,1` |
| `POST /content-connector/statements` | `web`, `auth`, `throttle:240,1` |

The prefix and middleware can be changed in the config.

### Embed content

```blade
<iframe data-content-connector
        data-xapi-context='@json(["resource_id" => $resource->id])'
        src="{{ $resource->embed_url }}" allowfullscreen></iframe>

<script type="module">
    import { start } from '/vendor/content-connector/xapi-bridge.js';

    start({
        endpoint: '{{ route('content-connector.statements.store') }}',
        trustedOrigins: ['vara.h5p.ee', 'sisuloome.e-koolikott.ee'],
    });
</script>
```

`trustedOrigins` takes hostnames (`vara.h5p.ee`) or origins
(`https://vara.h5p.ee`); subdomains of a listed host are trusted too. The CSRF
token is read from `<meta name="csrf-token">`. For automatic iframe height, also
load the H5P resizer script on the page.

The bridge retries network errors, `429` and `5xx` with backoff (five attempts
by default). Other failures, such as `419` after the session expired, are not
retried: the bridge dispatches `content-connector:statement-failed` on the
iframe with the status, so the page can ask the learner to reload.

## Security notes

- Only https origins on the `trustedOrigins` list (and their subdomains) are
  accepted, and only from the iframes the bridge manages.
- Embed URLs that are not absolute http(s) URLs are dropped before they reach
  an iframe.
- Statements and context are self-reported by the browser. Identify the learner
  by the authenticated user and authorize the context in your store.
- Request size, context size and request rate are limited by default.
- The statement endpoint reads the raw request body, so the store receives
  strings exactly as sent (Laravel's global string trimming does not apply).
- Without a configured store the statement endpoint answers `501`.

## Development

```bash
composer install
composer test   # PHPUnit
npm test        # bridge tests (Node 22+)
```

## License

MIT, see [LICENSE](LICENSE). Copyright Tallinn University.
