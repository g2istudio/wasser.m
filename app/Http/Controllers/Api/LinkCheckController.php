<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\CheckLink;
use App\Models\LinkCheck;
use App\Services\AgentProductImporter;
use App\Services\LinkCompare\LinkChecker;
use App\Services\LinkCompare\LinkException;
use App\Services\LinkCompare\PageReader;
use App\Services\LinkCompare\PageText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** "Compare a product from another shop": takes the link, the queue does the reading, the page polls the result. */
class LinkCheckController extends Controller
{
    public function store(Request $request, LinkChecker $checker): JsonResponse
    {
        if (! config('wasser.links.enabled')) {
            return $this->error('off', 503);
        }
        // only our own page may start checks, and the hidden field stays empty for people
        $origin = parse_url((string) $request->headers->get('Origin'), PHP_URL_HOST);
        $hosts = [$request->getHost(), parse_url((string) config('wasser.site_url'), PHP_URL_HOST)];
        if ($request->filled('website') || ! in_array($origin, $hosts, true)) {
            return $this->error('failed', 403);
        }
        $url = $request->input('url');
        $text = $request->input('text');
        if (! is_string($url) || ($text !== null && ! is_string($text)) || strlen((string) $text) > 400_000) {
            return $this->error('invalid_url', 422);
        }
        try {
            $target = PageReader::parse(preg_match('#^[a-z][a-z0-9+.-]*:#i', trim($url)) ? $url : 'https://'.trim($url));
        } catch (LinkException $e) {
            return $this->error($e->getMessage(), 422);
        }
        if ($product = LinkChecker::known($target['url'])) {
            return response()->json(['status' => 'done'] + LinkChecker::result($product, $product->compareCard(), true));
        }
        $key = AgentProductImporter::urlKey($target['url']);
        if ($key === '' || in_array($target['host'], $hosts, true)) {
            return $this->error('no_product', 422);  // a home page or a page of this site
        }

        $hash = hash('sha256', $key);
        if ($text === null && ($known = LinkCheck::where('url_hash', $hash)->where('mode', LinkCheck::MODE_LINK)
            ->where(fn ($q) => $q->where('expires_at', '>', now())->orWhere(fn ($o) => $o->whereIn('status', LinkCheck::OPEN)->where('created_at', '>', now()->subMinutes(2))))
            ->latest('id')->first())) {
            $known->increment('requests');

            return response()->json($checker->present($known));
        }
        if ($text !== null && ! PageText::isEnough(PageText::fromPaste($text))) {
            return $this->error('empty', 422);
        }

        $visitor = self::visitor((string) $request->ip());
        $mine = LinkCheck::where('ip_hash', $visitor);
        if ((clone $mine)->where('created_at', '>', now()->subHour())->count() >= (int) config('wasser.links.per_hour')
            || $mine->where('created_at', '>', now()->subDay())->count() >= (int) config('wasser.links.per_day')) {
            return $this->error('limit', 429);
        }
        if (LinkCheck::where('created_at', '>', now()->subDay())->count() >= (int) config('wasser.links.site_per_day')) {
            return $this->error('busy', 429);
        }
        $check = LinkCheck::create([
            'token' => Str::random(24), 'url' => $target['url'], 'url_hash' => $hash, 'host' => preg_replace('/^www\./', '', $target['host']),
            'mode' => $text === null ? LinkCheck::MODE_LINK : LinkCheck::MODE_TEXT, 'status' => 'queued', 'ip_hash' => $visitor,
            'expires_at' => now()->addDays((int) config('wasser.links.cache_days')),
        ]);
        CheckLink::dispatch($check->id, $text === null ? null : PageText::fromPaste($text));

        return response()->json($checker->present($check->refresh()), 202);
    }

    public function show(string $token, LinkChecker $checker): JsonResponse
    {
        $check = LinkCheck::where('token', $token)->firstOrFail();
        if (in_array($check->status, LinkCheck::OPEN, true) && $check->created_at->lt(now()->subMinutes(2))) {
            $check->fail('busy');  // the worker is down or overloaded
        }

        return response()->json($checker->present($check))->header('Cache-Control', 'no-store');
    }

    private function error(string $code, int $status): JsonResponse
    {
        return response()->json(['status' => 'failed', 'error' => $code], $status);
    }

    /** IPv6 visitors own a whole /64, so that is what is counted. The address itself is not stored. */
    private static function visitor(string $ip): string
    {
        $packed = @inet_pton($ip);
        if ($packed !== false && strlen($packed) === 16) {
            $ip = bin2hex(substr($packed, 0, 8));
        }

        return hash('sha256', $ip.config('app.key'));
    }
}
