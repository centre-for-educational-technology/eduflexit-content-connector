<?php

namespace EduFlexit\ContentConnector;

use JsonSerializable;

/**
 * One learning material returned by a content source.
 */
final class Material implements JsonSerializable
{
    /**
     * @param  array<string, mixed>  $extra  Fields the source returned besides title and embedUrl, passed through unchanged.
     */
    public function __construct(
        public readonly string $title,
        public readonly string $embedUrl,
        public readonly string $source,
        public readonly array $extra = [],
    ) {}

    /**
     * Build a material from one entry of a source's `materials` array.
     *
     * Returns null when the entry has no usable title or its embed URL is not an
     * absolute http(s) URL: the URL ends up in an iframe src, so anything else
     * (javascript:, data:, relative paths) is dropped here.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data, string $source): ?self
    {
        $title = $data['title'] ?? null;
        $embedUrl = $data['embedUrl'] ?? null;

        if (! is_string($title) || trim($title) === '') {
            return null;
        }

        if (! is_string($embedUrl) || ! self::isHttpUrl($embedUrl)) {
            return null;
        }

        unset($data['title'], $data['embedUrl']);

        return new self(trim($title), $embedUrl, $source, $data);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'embedUrl' => $this->embedUrl,
            'source' => $this->source,
        ] + $this->extra;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * An absolute http(s) URL with a host. Unlike FILTER_VALIDATE_URL this accepts
     * internationalised hosts and unencoded non-ASCII paths, which browsers handle.
     */
    private static function isHttpUrl(string $url): bool
    {
        if (preg_match('/[\x00-\x20\x7F]/', $url) === 1) {
            return false;
        }

        $parts = parse_url($url);

        if ($parts === false || empty($parts['host'])) {
            return false;
        }

        $scheme = strtolower($parts['scheme'] ?? '');

        return $scheme === 'https' || $scheme === 'http';
    }
}
