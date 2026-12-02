<?php

namespace EduFlexit\ContentConnector\Xapi;

/**
 * Read access to the commonly used parts of an xAPI statement.
 */
final class Statement
{
    /**
     * @param  array<string, mixed>  $data
     */
    private function __construct(private readonly array $data) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self($data);
    }

    /**
     * The statement as decoded from JSON. Strings are unchanged; JSON objects are
     * PHP arrays, so an empty object comes back as an empty array.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->data;
    }

    /**
     * The actor as reported by the content: its mbox, account name or name.
     * Content embedded anonymously often reports a placeholder here.
     */
    public function actor(): ?string
    {
        $actor = $this->data['actor'] ?? [];

        foreach ([$actor['mbox'] ?? null, $actor['account']['name'] ?? null, $actor['name'] ?? null] as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    public function verbId(): ?string
    {
        return $this->string($this->data['verb']['id'] ?? null);
    }

    /**
     * A readable verb: the first display language, or the last segment of the verb id.
     */
    public function verbDisplay(): ?string
    {
        $display = $this->data['verb']['display'] ?? null;

        if (is_array($display)) {
            foreach ($display as $value) {
                if (is_string($value) && $value !== '') {
                    return $value;
                }
            }
        }

        $path = parse_url((string) $this->verbId(), PHP_URL_PATH);

        return is_string($path) && $path !== '' ? (basename($path) ?: null) : null;
    }

    public function objectId(): ?string
    {
        return $this->string($this->data['object']['id'] ?? null);
    }

    public function timestamp(): ?string
    {
        return $this->string($this->data['timestamp'] ?? null);
    }

    /**
     * The result flattened to one level, or null when the statement has none.
     *
     * @return array{success: mixed, completion: mixed, score_raw: mixed, score_min: mixed, score_max: mixed, score_scaled: mixed, duration: mixed, response: mixed}|null
     */
    public function result(): ?array
    {
        $result = $this->data['result'] ?? null;

        if (! is_array($result)) {
            return null;
        }

        $score = is_array($result['score'] ?? null) ? $result['score'] : [];

        return [
            'success' => $result['success'] ?? null,
            'completion' => $result['completion'] ?? null,
            'score_raw' => $score['raw'] ?? null,
            'score_min' => $score['min'] ?? null,
            'score_max' => $score['max'] ?? null,
            'score_scaled' => $score['scaled'] ?? null,
            'duration' => $result['duration'] ?? null,
            'response' => $result['response'] ?? null,
        ];
    }

    private function string(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
