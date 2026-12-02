<?php

namespace EduFlexit\ContentConnector\Http\Controllers;

use EduFlexit\ContentConnector\Contracts\StatementStore;
use EduFlexit\ContentConnector\Xapi\Statement;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class StatementController
{
    public function __invoke(Request $request, Container $container): JsonResponse
    {
        if (! $container->bound(StatementStore::class)) {
            return new JsonResponse(['message' => 'No statement store is configured.'], 501);
        }

        $limits = config('content-connector.statements');
        $body = $request->getContent();

        if (strlen($body) > (int) $limits['max_bytes']) {
            return new JsonResponse(['message' => 'Statement too large.'], 413);
        }

        // Decode the raw body: $request->input() has been through the global
        // TrimStrings and ConvertEmptyStringsToNull middleware, which would change
        // learner answers such as ' 42 ' or '' before they are stored.
        $payload = json_decode($body, true);

        if (! is_array($payload) || ($payload !== [] && array_is_list($payload))) {
            return new JsonResponse(['message' => 'Expected a JSON object.'], 400);
        }

        Validator::make($payload, [
            'statement' => ['required', 'array'],
            'statement.actor' => ['present', 'array'],
            'statement.verb' => ['required', 'array'],
            'statement.verb.id' => ['required', 'string', 'max:2048'],
            'statement.object' => ['present', 'array'],
            'context' => ['nullable', 'array'],
        ])->validate();

        $context = $this->context($payload['context'] ?? [], (int) $limits['max_context_keys']);

        $id = $container->make(StatementStore::class)
            ->store(Statement::fromArray($payload['statement']), $request->user(), $context);

        return new JsonResponse(['stored' => true, 'id' => $id], 201);
    }

    /**
     * Accept only a flat map of short keys to scalar values.
     *
     * @param  array<mixed>  $context
     * @return array<string|int, string|int|float|bool|null>
     */
    private function context(array $context, int $maxKeys): array
    {
        if ($context !== [] && array_is_list($context)) {
            throw ValidationException::withMessages(['context' => 'The context must be a JSON object.']);
        }

        if (count($context) > $maxKeys) {
            throw ValidationException::withMessages(['context' => "The context may have at most {$maxKeys} keys."]);
        }

        foreach ($context as $key => $value) {
            // PHP turns a decoded key such as "12" into an integer, so compare it as a string.
            if (preg_match('/^[A-Za-z0-9_.-]{1,64}$/', (string) $key) !== 1) {
                throw ValidationException::withMessages(['context' => 'Context keys must be 1-64 letters, digits, dots, dashes or underscores.']);
            }

            $scalar = $value === null || is_bool($value) || is_int($value) || is_float($value)
                || (is_string($value) && strlen($value) <= 255);

            if (! $scalar) {
                throw ValidationException::withMessages(["context.{$key}" => 'Context values must be scalars, strings at most 255 bytes.']);
            }
        }

        return $context;
    }
}
