<?php

use App\Http\Controllers\Api\AgentJobController;
use App\Http\Controllers\Api\FinderController;
use App\Http\Controllers\Api\ProductImportController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Middleware\VerifyAgentSignature;
use Illuminate\Support\Facades\Route;

// Signed product cards from the Python import agent.
Route::post('/imports/products', [ProductImportController::class, 'store'])
    ->middleware([VerifyAgentSignature::class, 'throttle:600,1,import-products']);

// Replacement filter pages found by the agent; matched to the brand's systems.
Route::post('/imports/filters', [\App\Http\Controllers\Api\FilterImportController::class, 'store'])
    ->middleware([VerifyAgentSignature::class, 'throttle:600,1,import-filters']);

// Visitor reviews (moderated in the admin panel).
Route::get('/reviews', [ReviewController::class, 'index'])->middleware('throttle:120,1,reviews-read');
Route::post('/reviews', [ReviewController::class, 'store'])->middleware('throttle:10,10,review-create');
Route::post('/reviews/{review}/helpful', [ReviewController::class, 'helpful'])->middleware('throttle:30,1,review-helpful');

// System finder (quiz) recommendations.
Route::get('/finder', FinderController::class)->middleware('throttle:60,1,finder');

// Job queue for the agent worker container.
Route::middleware([VerifyAgentSignature::class])->prefix('agent/jobs')->group(function () {
    Route::post('/claim', [AgentJobController::class, 'claim']);
    Route::post('/sites', [AgentJobController::class, 'sites']);
    Route::post('/{job}/report', [AgentJobController::class, 'report']);
});
