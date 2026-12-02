<?php

namespace EduFlexit\ContentConnector\Tests\Feature;

use EduFlexit\ContentConnector\ContentSearch;
use EduFlexit\ContentConnector\Contracts\ContentSource;
use EduFlexit\ContentConnector\Material;
use EduFlexit\ContentConnector\Sources\HttpContentSource;
use EduFlexit\ContentConnector\Tests\TestCase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use UnexpectedValueException;

class ContentSearchTest extends TestCase
{
    public function test_http_source_sends_the_query_and_basic_auth_and_parses_materials(): void
    {
        Http::fake([
            'vara.example/*' => Http::response(['materials' => [
                ['title' => 'Polygons', 'embedUrl' => 'https://vara.example/h5p/embed/1', 'language' => 'et'],
                ['title' => 'Broken', 'embedUrl' => 'javascript:alert(1)'],
                'not an object',
            ]]),
        ]);

        $source = new HttpContentSource(app(Factory::class), 'vara', 'https://vara.example/api/search-materials', 'user', 'secret');
        $materials = $source->search('polygon');

        $this->assertCount(1, $materials);
        $this->assertSame('Polygons', $materials[0]->title);
        $this->assertSame(['language' => 'et'], $materials[0]->extra);

        Http::assertSent(fn (Request $request) => $request->url() === 'https://vara.example/api/search-materials?q=polygon'
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('user:secret')));
    }

    public function test_http_source_omits_auth_without_credentials(): void
    {
        Http::fake(['*' => Http::response(['materials' => []])]);

        (new HttpContentSource(app(Factory::class), 'open', 'https://open.example/search'))->search('x');

        Http::assertSent(fn (Request $request) => ! $request->hasHeader('Authorization'));
    }

    public function test_http_source_throws_on_errors_and_malformed_responses(): void
    {
        Http::fake([
            'down.example/*' => Http::response('oops', 500),
            'odd.example/*' => Http::response(['items' => []]),
        ]);

        $factory = app(Factory::class);

        try {
            (new HttpContentSource($factory, 'down', 'https://down.example/search'))->search('x');
            $this->fail('Expected a RequestException.');
        } catch (RequestException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(UnexpectedValueException::class);
        (new HttpContentSource($factory, 'odd', 'https://odd.example/search'))->search('x');
    }

    public function test_merges_sources_in_order_drops_duplicates_and_skips_failing_sources(): void
    {
        $logger = new class extends AbstractLogger
        {
            /** @var list<array{string, string|Stringable, array<mixed>}> */
            public array $records = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = [$level, $message, $context];
            }
        };

        $search = new ContentSearch([
            $this->source('a', [new Material('One', 'https://a.example/1', 'a'), new Material('Two', 'https://shared.example/2', 'a')]),
            $this->failingSource('broken'),
            $this->source('b', [new Material('Two again', 'https://shared.example/2', 'b'), new Material('Three', 'https://b.example/3', 'b')]),
        ], $logger);

        $this->assertSame(
            ['https://a.example/1' => 'One', 'https://shared.example/2' => 'Two', 'https://b.example/3' => 'Three'],
            $search->options('anything'),
        );
        $this->assertSame('broken', $logger->records[0][2]['source']);
    }

    public function test_blank_query_does_not_reach_the_sources(): void
    {
        $search = new ContentSearch([$this->failingSource('broken')]);

        $this->assertSame([], $search->search('   '));
    }

    public function test_provider_builds_sources_from_config_and_skips_those_without_url(): void
    {
        config()->set('content-connector.sources', [
            'vara' => ['url' => 'https://vara.example/search'],
            'sisuloome' => ['url' => null],
        ]);
        $this->app->forgetInstance(ContentSearch::class);

        $sources = app(ContentSearch::class)->sources();

        $this->assertCount(1, $sources);
        $this->assertSame('vara', $sources[0]->name());
    }

    /**
     * @param  list<Material>  $materials
     */
    private function source(string $name, array $materials): ContentSource
    {
        return new class($name, $materials) implements ContentSource
        {
            /** @param list<Material> $materials */
            public function __construct(private string $name, private array $materials) {}

            public function name(): string
            {
                return $this->name;
            }

            public function search(string $query): array
            {
                return $this->materials;
            }
        };
    }

    private function failingSource(string $name): ContentSource
    {
        return new class($name) implements ContentSource
        {
            public function __construct(private string $name) {}

            public function name(): string
            {
                return $this->name;
            }

            public function search(string $query): array
            {
                throw new RuntimeException('unavailable');
            }
        };
    }
}
