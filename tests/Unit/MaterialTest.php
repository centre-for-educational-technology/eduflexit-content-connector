<?php

namespace EduFlexit\ContentConnector\Tests\Unit;

use EduFlexit\ContentConnector\Material;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class MaterialTest extends TestCase
{
    public function test_builds_from_a_source_entry_and_keeps_extra_fields(): void
    {
        $material = Material::fromArray([
            'title' => '  Polygons  ',
            'embedUrl' => 'https://vara.h5p.ee/h5p/embed/1',
            'language' => 'et',
        ], 'vara');

        $this->assertNotNull($material);
        $this->assertSame('Polygons', $material->title);
        $this->assertSame('vara', $material->source);
        $this->assertSame([
            'title' => 'Polygons',
            'embedUrl' => 'https://vara.h5p.ee/h5p/embed/1',
            'source' => 'vara',
            'language' => 'et',
        ], $material->toArray());
    }

    public function test_extra_fields_cannot_override_the_core_fields(): void
    {
        $material = Material::fromArray([
            'title' => 'Polygons',
            'embedUrl' => 'https://vara.h5p.ee/h5p/embed/1',
            'source' => 'spoofed',
        ], 'vara');

        $this->assertSame('vara', $material->toArray()['source']);
    }

    public function test_accepts_non_ascii_paths_and_international_hosts(): void
    {
        $this->assertNotNull(Material::fromArray(['title' => 'Õpe', 'embedUrl' => 'https://sisuloome.example/h5p/embed/õpe-1'], 's'));
        $this->assertNotNull(Material::fromArray(['title' => 'Õpe', 'embedUrl' => 'https://õppevara.ee/h5p/embed/1'], 's'));
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function unusableEntries(): array
    {
        return [
            'missing title' => [['embedUrl' => 'https://vara.h5p.ee/h5p/embed/1']],
            'blank title' => [['title' => '  ', 'embedUrl' => 'https://vara.h5p.ee/h5p/embed/1']],
            'missing url' => [['title' => 'Polygons']],
            'javascript url' => [['title' => 'Polygons', 'embedUrl' => 'javascript:alert(1)']],
            'data url' => [['title' => 'Polygons', 'embedUrl' => 'data:text/html,hi']],
            'relative url' => [['title' => 'Polygons', 'embedUrl' => '/h5p/embed/1']],
            'whitespace in url' => [['title' => 'Polygons', 'embedUrl' => 'https://vara.h5p.ee/h5p/embed/1 onload=x']],
            'no host' => [['title' => 'Polygons', 'embedUrl' => 'https:///h5p/embed/1']],
            'non-string title' => [['title' => ['x'], 'embedUrl' => 'https://vara.h5p.ee/h5p/embed/1']],
        ];
    }

    /**
     * @param  array<string, mixed>  $entry
     */
    #[DataProvider('unusableEntries')]
    public function test_rejects_unusable_entries(array $entry): void
    {
        $this->assertNull(Material::fromArray($entry, 'vara'));
    }
}
