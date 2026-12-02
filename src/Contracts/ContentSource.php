<?php

namespace EduFlexit\ContentConnector\Contracts;

use EduFlexit\ContentConnector\Material;

/**
 * A repository of embeddable learning content that can be searched.
 *
 * HttpContentSource covers any repository that implements the search API in
 * docs/content-source-api.md. Implement this interface directly for a
 * repository with a different API.
 */
interface ContentSource
{
    /**
     * Short, stable identifier of the source, such as "vara".
     */
    public function name(): string;

    /**
     * Search the source. Throw on transport or protocol errors: ContentSearch
     * isolates failures per source.
     *
     * @return list<Material>
     */
    public function search(string $query): array;
}
