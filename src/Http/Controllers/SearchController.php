<?php

namespace EduFlexit\ContentConnector\Http\Controllers;

use EduFlexit\ContentConnector\ContentSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class SearchController
{
    public function __invoke(Request $request, ContentSearch $search): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'max:200'],
        ]);

        return new JsonResponse([
            'materials' => $search->search($validated['q']),
        ]);
    }
}
