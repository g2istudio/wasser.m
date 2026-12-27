<?php

namespace App\Support;

use App\Models\Review;
use Illuminate\Support\Facades\Cache;

/** Topics of the published reviews (noise, installation, …), found by keywords. Texts live in resources/data/community-topics.php. */
class CommunityTopics
{
    private static ?array $topics = null;

    /** @return array<string, array> key => topic */
    public static function all(): array
    {
        return self::$topics ??= require resource_path('data/community-topics.php');
    }

    /** Texts in the language of the page. */
    public static function text(string $key): array
    {
        return self::all()[$key][app()->getLocale() === 'en' ? 'en' : 'de'];
    }

    /** @return array{reviews: array<int, list<string>>, topics: array<string, array{count:int, critical:int}>} topics of each published review, numbers per topic */
    public static function index(): array
    {
        $state = Review::selectRaw('count(*) as n, max(updated_at) as at')->toBase()->first();
        $key = 'community.topics.'.md5($state->n.$state->at.CatalogVersion::get().serialize(array_column(self::all(), 'pattern')));

        return Cache::remember($key, 86400, function () {
            $reviews = [];
            $topics = array_fill_keys(array_keys(self::all()), ['count' => 0, 'critical' => 0]);
            foreach (self::published()->get(['id', 'body', 'pros', 'cons', 'rating']) as $r) {
                $text = implode(". ", [$r->body, ...($r->pros ?? []), ...($r->cons ?? [])]);
                $reviews[$r->id] = array_keys(array_filter(self::all(), fn ($t) => preg_match($t['pattern'], $text)));
                foreach ($reviews[$r->id] as $topic) {
                    $topics[$topic]['count']++;
                    $topics[$topic]['critical'] += (int) ($r->rating !== null && $r->rating <= 3);
                }
            }

            return ['reviews' => $reviews, 'topics' => array_filter($topics, fn ($t) => $t['count'] > 0)];
        });
    }

    /** Every review visitors may read, those from other sites included. */
    public static function published()
    {
        return Review::approved()->whereNotNull('body')->whereHas('product', fn ($q) => $q->published());
    }
}
