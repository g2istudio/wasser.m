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

// Brochures, data sheets and manuals of the manufacturers, read by the agent.
Route::post('/imports/documents', [\App\Http\Controllers\Api\DocumentImportController::class, 'store'])
    ->middleware([VerifyAgentSignature::class, 'throttle:600,1,import-documents']);

// Visitor reviews (moderated in the admin panel).
Route::get('/reviews', [ReviewController::class, 'index'])->middleware('throttle:120,1,reviews-read');
Route::post('/reviews', [ReviewController::class, 'store'])->middleware('throttle:10,10,review-create');
Route::post('/reviews/{review}/helpful', [ReviewController::class, 'helpful'])->middleware('throttle:30,1,review-helpful');

// Compare a product from another shop (/compare); limits per visitor and day are in the controller.
Route::post('/link-checks', [\App\Http\Controllers\Api\LinkCheckController::class, 'store'])->middleware('throttle:20,1,link-check-create');
Route::get('/link-checks/{token}', [\App\Http\Controllers\Api\LinkCheckController::class, 'show'])->where('token', '[A-Za-z0-9]{24}')->middleware('throttle:120,1,link-check-read');

// System finder (quiz) recommendations.
Route::get('/finder', FinderController::class)->middleware('throttle:60,1,finder');

// Job queue for the agent worker container.
Route::middleware([VerifyAgentSignature::class])->prefix('agent/jobs')->group(function () {
    Route::post('/claim', [AgentJobController::class, 'claim']);
    Route::post('/sites', [AgentJobController::class, 'sites']);
    Route::post('/documents', [\App\Http\Controllers\Api\DocumentImportController::class, 'targets']);
    Route::post('/{job}/report', [AgentJobController::class, 'report']);
});
