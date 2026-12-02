<?php

use EduFlexit\ContentConnector\Http\Controllers\SearchController;
use EduFlexit\ContentConnector\Http\Controllers\StatementController;
use Illuminate\Support\Facades\Route;

Route::prefix(config('content-connector.routes.prefix'))
    ->name('content-connector.')
    ->group(function () {
        Route::get('search', SearchController::class)
            ->middleware(config('content-connector.routes.search_middleware'))
            ->name('search');

        Route::post('statements', StatementController::class)
            ->middleware(config('content-connector.routes.statement_middleware'))
            ->name('statements.store');
    });
