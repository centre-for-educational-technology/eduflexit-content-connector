<?php

namespace EduFlexit\ContentConnector\Tests\Feature;

use EduFlexit\ContentConnector\Contracts\StatementStore;
use EduFlexit\ContentConnector\Tests\TestCase;
use EduFlexit\ContentConnector\Xapi\Statement;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Http;

class EndpointsTest extends TestCase
{
    private RecordingStore $store;

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('content-connector.routes.enabled', true);
        $app['config']->set('content-connector.sources', [
            'vara' => ['url' => 'https://vara.example/search'],
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->store = new RecordingStore;
        $this->app->instance(StatementStore::class, $this->store);
    }

    private function user(): User
    {
        $user = new User;
        $user->id = 7;

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function statement(): array
    {
        return [
            'actor' => ['name' => 'anonymous'],
            'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/answered'],
            'object' => ['id' => 'https://vara.example/h5p/embed/1'],
            'result' => ['score' => ['scaled' => 1]],
            'extensions-not-in-rules' => ['kept' => true],
        ];
    }

    public function test_search_endpoint_returns_materials(): void
    {
        Http::fake(['*' => Http::response(['materials' => [
            ['title' => 'Polygons', 'embedUrl' => 'https://vara.example/h5p/embed/1'],
        ]])]);

        $this->actingAs($this->user())
            ->getJson('/content-connector/search?q=polygon')
            ->assertOk()
            ->assertExactJson(['materials' => [
                ['title' => 'Polygons', 'embedUrl' => 'https://vara.example/h5p/embed/1', 'source' => 'vara'],
            ]]);
    }

    public function test_endpoints_require_authentication(): void
    {
        $this->getJson('/content-connector/search?q=x')->assertUnauthorized();
        $this->postJson('/content-connector/statements', ['statement' => $this->statement()])->assertUnauthorized();
        $this->assertSame([], $this->store->stored);
    }

    public function test_stores_the_full_statement_with_user_and_context(): void
    {
        $this->actingAs($this->user())
            ->postJson('/content-connector/statements', [
                'statement' => $this->statement(),
                'context' => ['resource_id' => 12, 'session_id' => '3', 'preview' => false],
            ])
            ->assertCreated()
            ->assertExactJson(['stored' => true, 'id' => 1]);

        [$statement, $user, $context] = $this->store->stored[0];
        $this->assertSame($this->statement(), $statement->toArray());
        $this->assertSame(7, $user->getAuthIdentifier());
        $this->assertSame(['resource_id' => 12, 'session_id' => '3', 'preview' => false], $context);
    }

    public function test_context_is_optional(): void
    {
        $this->actingAs($this->user())
            ->postJson('/content-connector/statements', ['statement' => $this->statement()])
            ->assertCreated();

        $this->assertSame([], $this->store->stored[0][2]);
    }

    public function test_stores_strings_exactly_as_sent(): void
    {
        $statement = $this->statement();
        $statement['result']['response'] = ' 42 ';
        $statement['result']['extensions'] = ['blank' => ''];

        $this->actingAs($this->user())
            ->postJson('/content-connector/statements', ['statement' => $statement, 'context' => ['note' => ' x ']])
            ->assertCreated();

        [$stored, , $context] = $this->store->stored[0];
        $this->assertSame(' 42 ', $stored->toArray()['result']['response']);
        $this->assertSame('', $stored->toArray()['result']['extensions']['blank']);
        $this->assertSame(' x ', $context['note']);
    }

    public function test_accepts_the_documented_minimal_statement_with_empty_actor_and_object(): void
    {
        $this->actingAs($this->user())
            ->postJson('/content-connector/statements', [
                'statement' => ['actor' => [], 'verb' => ['id' => 'http://adlnet.gov/expapi/verbs/answered'], 'object' => []],
            ])
            ->assertCreated();
    }

    public function test_accepts_numeric_context_keys(): void
    {
        $this->actingAs($this->user())
            ->postJson('/content-connector/statements', [
                'statement' => $this->statement(),
                'context' => ['2026' => 'spring'],
            ])
            ->assertCreated();

        $this->assertSame([2026 => 'spring'], $this->store->stored[0][2]);
    }

    public function test_rejects_a_body_that_is_not_a_json_object(): void
    {
        $this->actingAs($this->user())
            ->call('POST', '/content-connector/statements', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], '[1,2]')
            ->assertStatus(400);

        $this->assertSame([], $this->store->stored);
    }

    public function test_an_empty_object_body_is_a_validation_error(): void
    {
        $this->actingAs($this->user())
            ->postJson('/content-connector/statements', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['statement']);
    }

    public function test_reports_a_missing_store_instead_of_failing(): void
    {
        unset($this->app[StatementStore::class]);

        $this->actingAs($this->user())
            ->postJson('/content-connector/statements', ['statement' => $this->statement()])
            ->assertStatus(501);
    }

    public function test_rejects_incomplete_statements(): void
    {
        $statement = $this->statement();
        unset($statement['verb']);

        $this->actingAs($this->user())
            ->postJson('/content-connector/statements', ['statement' => $statement])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['statement.verb']);

        $this->assertSame([], $this->store->stored);
    }

    public function test_rejects_nested_or_oversized_context(): void
    {
        $this->actingAs($this->user());

        $this->postJson('/content-connector/statements', [
            'statement' => $this->statement(),
            'context' => ['resource_id' => ['nested' => 1]],
        ])->assertUnprocessable();

        $this->postJson('/content-connector/statements', [
            'statement' => $this->statement(),
            'context' => ['bad key!' => 1],
        ])->assertUnprocessable();

        $this->postJson('/content-connector/statements', [
            'statement' => $this->statement(),
            'context' => ['12', '3'],
        ])->assertUnprocessable();

        $this->postJson('/content-connector/statements', [
            'statement' => $this->statement(),
            'context' => array_fill_keys(array_map(fn ($i) => "k{$i}", range(1, 21)), 1),
        ])->assertUnprocessable();

        $this->assertSame([], $this->store->stored);
    }

    public function test_rejects_oversized_requests(): void
    {
        config()->set('content-connector.statements.max_bytes', 200);

        $statement = $this->statement();
        $statement['result']['response'] = str_repeat('a', 500);

        $this->actingAs($this->user())
            ->postJson('/content-connector/statements', ['statement' => $statement])
            ->assertStatus(413);

        $this->assertSame([], $this->store->stored);
    }
}

class RecordingStore implements StatementStore
{
    /** @var list<array{Statement, ?Authenticatable, array<string, mixed>}> */
    public array $stored = [];

    public function store(Statement $statement, ?Authenticatable $user, array $context): string|int|null
    {
        $this->stored[] = [$statement, $user, $context];

        return count($this->stored);
    }
}
