<?php

namespace App\Support;

/** The migrated pages carried sample reviews and a rating taken from a shop. Visitors and search engines only get reviews written on this site. */
class SampleContent
{
    /** @return array{0: string, 1: string} main and head HTML without them */
    public static function strip(string $main, string $head): array
    {
        $main = preg_replace('#<section class="sample-reviews".*?</section>#s', '', $main) ?? $main;
        $main = preg_replace('#<div class="rating"([^>]*)>\s*★[^<]*</div>#u', '<div class="rating"$1>Herstellerdaten</div>', $main) ?? $main;
        $head = preg_replace('#,\s*"aggregateRating"\s*:\s*\{[^{}]*\}#', '', $head) ?? $head;

        return [$main, $head];
    }
}
