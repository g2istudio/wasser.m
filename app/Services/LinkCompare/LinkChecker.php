<?php

namespace App\Services\LinkCompare;

use App\Models\LinkCheck;
use App\Models\Product;
use App\Services\AgentProductImporter;

/** One visitor link from start to end: read the page, extract, publish or hold. Runs in the queue worker. */
class LinkChecker
{
    /** Cheap look before Claude is asked: a page without any of these words is not about water treatment. */
    private const WATER = '/wasser|water|\beau\b|acqua|agua|água|woda|wody|\bvatten|\bvand|\bvann|vesi|voda|vody|víz|\bapă|вод|νερ|vanduo|vandens|ūden|vee|osmos|filt|h2o|hydrogen/iu';

    /** Seconds after the start; later the second answer could come after the job's timeout. */
    private const SECOND_LOOK_UNTIL = 30;

    public function __construct(private PageReader $reader, private PageExtractor $extractor, private LinkPublisher $publisher)
    {
    }

    public function run(LinkCheck $check, ?string $pasted = null): void
    {
        $started = microtime(true);
        try {
            $check->update(['status' => 'reading']);
            if ($pasted !== null) {
                $text = PageText::fromPaste($pasted);
            } else {
                $page = $this->reader->read($check->url);
                $text = PageText::fromHtml($page['html']);
            }
            if (! PageText::isEnough($text)) {
                throw new LinkException('empty');
            }
            if (PageText::addressesAi($text)) {
                throw new LinkException('unsafe');
            }
            if (! preg_match(self::WATER, $text)) {
                throw new LinkException('off_topic');
            }
            // a model we already have costs nothing
            if ($pasted === null && ($product = CatalogMatch::find($page['html'], $check->host))) {
                $check->update(['match_product_id' => $product->id, 'status' => 'done']);

                return;
            }
            $check->update(['status' => 'extracting']);
            $result = $this->extractor->extract($text, $check->url);
            if ($pasted === null && self::incomplete($result['data']) && microtime(true) - $started < self::SECOND_LOOK_UNTIL) {
                $result = $this->secondLook($result, $text, PageText::fromHtml($page['html'], true), $check->url);
            }
            $data = $result['data'];
            $check->update(['input_tokens' => $result['input_tokens'], 'output_tokens' => $result['output_tokens'], 'data' => $data]);
            if ($data['safety'] !== 'ok') {
                throw new LinkException('unsafe');
            }
            if ($data['topic'] !== 'water') {
                throw new LinkException('off_topic');
            }
            if ($data['page'] !== 'product' || ($data['brand'] === '' && $data['model'] === '')) {
                throw new LinkException('no_product');
            }
            $this->publisher->settle($check);
            $check->update(['status' => 'done']);
        } catch (LinkException $e) {
            $check->fail($e->getMessage());
        } catch (\Throwable $e) {
            report($e);
            $check->fail('failed');
        }
    }

    /** A product of our subject whose name, price or technical data did not turn up. */
    private static function incomplete(array $data): bool
    {
        return $data['safety'] === 'ok' && $data['topic'] === 'water' && $data['page'] === 'product' && self::gaps($data) > 0;
    }

    private static function gaps(array $data): int
    {
        return ($data['brand'] === '' ? 1 : 0) + ($data['model'] === '' ? 1 : 0) + ($data['price'] === null ? 1 : 0) + (count($data['facts']) + count($data['removes']) < 2 ? 1 : 0);
    }

    /** Asks once more with the whole text if trimming took something away; the better answer counts, both are paid for. */
    private function secondLook(array $first, string $text, string $whole, string $url): array
    {
        if (mb_strlen($whole) < mb_strlen($text) * 1.1 || PageText::addressesAi($whole)) {
            return $first;
        }
        try {
            $second = $this->extractor->extract($whole, $url);
        } catch (\Throwable $e) {
            report($e);

            return $first;
        }
        $better = $second['data']['safety'] !== 'ok' || ($second['data']['topic'] === 'water' && $second['data']['page'] === 'product' && self::gaps($second['data']) < self::gaps($first['data']));

        return ['data' => ($better ? $second : $first)['data'], 'input_tokens' => $first['input_tokens'] + $second['input_tokens'], 'output_tokens' => $first['output_tokens'] + $second['output_tokens']];
    }

    /** What the browser gets: the card of the new, found or temporary product and similar ones to compare with. */
    public function present(LinkCheck $check): array
    {
        $out = ['token' => $check->token, 'status' => $check->status, 'error' => $check->error];
        if ($check->decision === 'rejected') {
            return ['status' => 'failed', 'error' => 'no_product'] + $out;
        }
        if ($check->status !== 'done') {
            return $out;
        }
        $product = collect([$check->product, $check->match])->first(fn (?Product $p) => $p?->status === Product::STATUS_PUBLISHED);
        $known = $product !== null;
        $product ??= $this->publisher->draft($check);
        $card = $product->compareCard();
        if (! $known) {
            $card = array_merge($card, ['id' => 'link-'.$check->token, 'url' => null, 'unverified' => true]);
        }

        return $out + self::result($product, $card, $known && $check->product_id !== $product->id);
    }

    /** @return array{found:bool, card:array, similar:list<string>} similar: same category, closest price */
    public static function result(Product $product, array $card, bool $found): array
    {
        $similar = $product->category_id ? Product::confirmed()->with(['brand', 'category', 'replacementFilters'])->where('category_id', $product->category_id)
            ->when($product->id, fn ($q) => $q->whereKeyNot($product->id))->get()
            ->sortBy(fn (Product $p) => $p->price && $product->price && $p->currency === $product->currency ? abs($p->price - $product->price) : 1e9)->take(3) : collect();

        return ['found' => $found, 'card' => $card, 'similar' => $similar->map(fn (Product $p) => $p->compareCard()['id'])->values()->all()];
    }

    /** A product whose page this address is; costs nothing. */
    public static function known(string $url): ?Product
    {
        $own = parse_url((string) config('wasser.site_url'), PHP_URL_HOST);
        if (preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST)) === $own) {
            return preg_match('#/products/([a-z0-9-]+)#', (string) parse_url($url, PHP_URL_PATH), $m) ? Product::published()->where('slug', $m[1])->first() : null;
        }
        $key = AgentProductImporter::urlKey($url);

        if ($key === '') {
            return null;
        }
        $products = Product::published()->whereNotNull('source_url')->where('source_url', 'like', '%'.addcslashes(preg_replace('/^www\./', '', (string) parse_url($url, PHP_URL_HOST)), '%_\\').'%')
            ->get()->filter(fn (Product $p) => AgentProductImporter::urlKey($p->source_url) === $key);

        return $products->count() === 1 ? $products->first() : null;  // several products of one series page: the page has to be read
    }
}
