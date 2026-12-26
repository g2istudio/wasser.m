<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Photos of external reviews, visible to admins before the author's permission is there. */
class ReviewPhotoController extends Controller
{
    public function __invoke(Review $review, int $n): StreamedResponse
    {
        $path = $review->sourcePhotoPaths()[$n] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, max-age=3600', 'X-Robots-Tag' => 'noindex']);
    }
}
