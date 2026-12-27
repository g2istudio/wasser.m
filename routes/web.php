<?php

use App\Http\Controllers\CommunityController;
use App\Http\Controllers\DataController;
use App\Http\Controllers\InstallerController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PriceAlertController;
use App\Http\Controllers\ToolController;
use Illuminate\Support\Facades\Route;

Route::get('/data/products.json', [DataController::class, 'products']);
Route::get('/data/brands.json', [DataController::class, 'brands']);
Route::get('/data/categories.json', [DataController::class, 'categories']);
Route::get('/data/reviews.json', [DataController::class, 'reviews']);
Route::get('/data/catalog.js', [DataController::class, 'catalogJs']);
Route::get('/data/filter-devices.json', [DataController::class, 'filterDevices']);
Route::get('/sitemap.xml', [DataController::class, 'sitemap']);


// The third throttle argument gives each form its own counter: without it all routes share one per visitor,
// so reading product pages (GET /api/reviews) would use up the limit of the forms.

// HTML routes exist twice: German at the root, English under /en.
$pages = function () {
    Route::get('/suche', [ToolController::class, 'search'])->name('tools.search');
    Route::get('/finder', [ToolController::class, 'finder'])->name('tools.finder');
    Route::get('/wasserqualitaet', [\App\Http\Controllers\WaterQualityController::class, 'show'])->name('tools.water');
    Route::get('/vergleich/{pair}', [\App\Http\Controllers\VersusController::class, 'show'])->where('pair', '[a-z0-9-]+-vs-[a-z0-9-]+');
    Route::get('/kostenrechner', [ToolController::class, 'costCalculator'])->name('tools.cost');

    Route::post('/preisalarm', [PriceAlertController::class, 'store'])->middleware('throttle:10,10,price-alert')
        ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class]);
    Route::get('/preisalarm/bestaetigen/{token}', [PriceAlertController::class, 'confirm']);
    Route::get('/preisalarm/abmelden/{token}', [PriceAlertController::class, 'unsubscribe']);

    Route::get('/professionals', [InstallerController::class, 'index'])->name('installers.index');
    Route::get('/professionals/eintragen', [InstallerController::class, 'registerForm']);
    Route::post('/professionals/eintragen', [InstallerController::class, 'register'])->middleware('throttle:10,10,installer-register');
    Route::post('/professionals/anfrage', [InstallerController::class, 'request'])->middleware('throttle:10,10,installer-request');
    Route::get('/professionals/anfrage', fn () => redirect('/professionals', 301));
    Route::get('/professionals/{slug}', [InstallerController::class, 'show'])->where('slug', '[a-z0-9-]+');

    Route::view('/impressum', 'legal.impressum');
    Route::view('/datenschutz', 'legal.datenschutz');
    Route::get('/kategorien', [\App\Http\Controllers\CategoryController::class, 'index']);
    Route::get('/kategorien/{key}', [\App\Http\Controllers\CategoryController::class, 'show'])->where('key', '[a-z0-9-]+');

    Route::get('/community', [CommunityController::class, 'index']);
    Route::get('/community/{topic}', [CommunityController::class, 'topic'])->whereIn('topic', array_keys(\App\Support\CommunityTopics::all()));
    Route::post('/community/fragen', [CommunityController::class, 'ask'])->middleware('throttle:5,10,community-ask');
    Route::get('/community/fragen/{slug}', [CommunityController::class, 'question'])->where('slug', '[a-z0-9-]+');
    Route::post('/community/fragen/{slug}/antwort', [CommunityController::class, 'answer'])->where('slug', '[a-z0-9-]+')->middleware('throttle:10,10,community-answer');

    Route::get('/ersatzfilter', [\App\Http\Controllers\FilterController::class, 'index']);
    Route::get('/ersatzfilter/typ/{key}', [\App\Http\Controllers\FilterController::class, 'type'])->where('key', '[a-z0-9-]+');
    Route::get('/ersatzfilter/marke/{slug}', [\App\Http\Controllers\FilterController::class, 'brand'])->where('slug', '[a-z0-9-]+');
    Route::get('/ersatzfilter/{slug}', [\App\Http\Controllers\FilterController::class, 'show'])->where('slug', '[a-z0-9-]+');

    Route::get('/schadstoffe', [\App\Http\Controllers\ContaminantController::class, 'index']);
    Route::get('/schadstoffe/{key}', [\App\Http\Controllers\ContaminantController::class, 'show'])->where('key', '[a-z0-9-]+');

    Route::get('/{path?}', [PageController::class, 'show'])->where('path', '.*');
};

Route::prefix('en')->name('en.')->middleware(\App\Http\Middleware\LocalizeHtml::class.':en')->group($pages);
// German routes include the catch-all, so they must come last.
Route::middleware(\App\Http\Middleware\LocalizeHtml::class.':de')->group($pages);
