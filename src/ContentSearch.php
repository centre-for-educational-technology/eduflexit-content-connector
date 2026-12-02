<?php

namespace EduFlexit\ContentConnector;

use EduFlexit\ContentConnector\Contracts\ContentSource;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Searches all configured content sources and merges the results.
 */
final class ContentSearch
{
    /**
     * @param  list<ContentSource>  $sources
     */
    public function __construct(
        private readonly array $sources,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    /**
     * Search every source and merge the results in source order, dropping repeated
     * embed URLs. A failing source is logged and skipped so that one unavailable
     * repository does not empty the whole result.
     *
     * @return list<Material>
     */
    public function search(string $query): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $materials = [];
        $seen = [];

        foreach ($this->sources as $source) {
            try {
                $found = $source->search($query);
            } catch (Throwable $e) {
                $this->logger?->warning('Content source search failed', [
                    'source' => $source->name(),
                    'error' => $e->getMessage(),
                ]);

                continue;
            }

            foreach ($found as $material) {
                if (isset($seen[$material->embedUrl])) {
                    continue;
                }

                $seen[$material->embedUrl] = true;
                $materials[] = $material;
            }
        }

        return $materials;
    }

    /**
     * Search results as embedUrl => title pairs, for select inputs.
     *
     * @return array<string, string>
     */
    public function options(string $query): array
    {
        $options = [];

        foreach ($this->search($query) as $material) {
            $options[$material->embedUrl] = $material->title;
        }

        return $options;
    }

    /**
     * @return list<ContentSource>
     */
    public function sources(): array
    {
        return $this->sources;
    }
}
