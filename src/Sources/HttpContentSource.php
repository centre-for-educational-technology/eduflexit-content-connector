<?php

namespace EduFlexit\ContentConnector\Sources;

use EduFlexit\ContentConnector\Contracts\ContentSource;
use EduFlexit\ContentConnector\Material;
use Illuminate\Http\Client\Factory;
use UnexpectedValueException;

/**
 * A content source that implements the HTTP search API in docs/content-source-api.md.
 */
final class HttpContentSource implements ContentSource
{
    public function __construct(
        private readonly Factory $http,
        private readonly string $name,
        private readonly string $url,
        private readonly ?string $username = null,
        private readonly ?string $password = null,
        private readonly int $timeout = 10,
    ) {}

    public function name(): string
    {
        return $this->name;
    }

    public function search(string $query): array
    {
        $request = $this->http->timeout($this->timeout)->acceptJson();

        if ($this->username !== null && $this->username !== '' && $this->password !== null && $this->password !== '') {
            $request = $request->withBasicAuth($this->username, $this->password);
        }

        $response = $request->get($this->url, ['q' => $query])->throw();

        $entries = $response->json('materials');

        if (! is_array($entries) || ! array_is_list($entries)) {
            throw new UnexpectedValueException("Content source [{$this->name}] did not return a materials list.");
        }

        $materials = [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $material = Material::fromArray($entry, $this->name);

            if ($material !== null) {
                $materials[] = $material;
            }
        }

        return $materials;
    }
}
