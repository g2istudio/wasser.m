<?php

namespace App\Http\Controllers;

use App\Mail\CommunityPostMail;
use App\Models\Category;
use App\Models\CommunityQuestion;
use App\Models\Product;
use App\Support\CommunityTopics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/** /community: search in all published reviews, topic pages, questions and answers. */
class CommunityController extends Controller
{
    private const PER_PAGE = 12;

    public function index(Request $request)
    {
        $published = CommunityTopics::published();

        return view('community.index', $this->explorer($request) + [
            'total' => (clone $published)->count(),
            'devices' => (clone $published)->distinct()->count('product_id'),
            'questions' => CommunityQuestion::approved()->withCount('publicAnswers')->with('product')->latest()->limit(20)->get(),
        ]);
    }

    public function topic(Request $request, string $topic)
    {
        // no page for a topic without reviews
        if (! isset(CommunityTopics::index()['topics'][$topic])) {
            return redirect('/community', isset(CommunityTopics::all()[$topic]) ? 302 : 301);
        }

        return view('community.topic', $this->explorer($request, $topic));
    }

    public function question(string $slug)
    {
        $question = CommunityQuestion::approved()->where('slug', $slug)->with(['product', 'publicAnswers'])->first();

        return $question
            ? view('community.question', ['question' => $question, 'others' => CommunityQuestion::approved()->whereKeyNot($question->id)->latest()->limit(5)->get()])
            : PageController::notFound();
    }

    public function ask(Request $request)
    {
        if (! $request->filled('website')) {  // honeypot
            $data = $request->validateWithBag('question', [
                'title' => ['required', 'string', 'min:10', 'max:160'],
                'body' => ['nullable', 'string', 'max:1500'],
                'name' => ['nullable', 'string', 'max:60'],
                'product' => ['nullable', 'string', 'max:191'],
            ], $this->messages());
            $question = CommunityQuestion::create([
                'title' => $data['title'], 'body' => $data['body'] ?? null, 'author' => $data['name'] ?? null, 'locale' => app()->getLocale(),
                'product_id' => empty($data['product']) ? null : Product::published()->where('slug', $data['product'])->value('id'),
                'ip_hash' => hash('sha256', $request->ip().config('app.key')),
            ]);
            $this->notify($question, 'Frage', (string) $question->body);
        }

        return redirect('/community#frage-stellen')->with('question_ok', true);
    }

    public function answer(Request $request, string $slug)
    {
        $question = CommunityQuestion::approved()->where('slug', $slug)->firstOrFail();
        if (! $request->filled('website')) {
            $data = $request->validateWithBag('answer', [
                'body' => ['required', 'string', 'min:10', 'max:2000'],
                'name' => ['nullable', 'string', 'max:60'],
            ], $this->messages());
            $answer = $question->answers()->create(['body' => $data['body'], 'author' => $data['name'] ?? null, 'ip_hash' => hash('sha256', $request->ip().config('app.key'))]);
            $this->notify($question, 'Antwort', $answer->body);
        }

        return redirect($question->path().'#antworten')->with('answer_ok', true);
    }

    /** Reviews for the filters in the address, with the numbers for the filter form. */
    private function explorer(Request $request, ?string $topic = null): array
    {
        $index = CommunityTopics::index();
        $text = fn (string $key) => is_string($request->query($key)) ? trim($request->query($key)) : '';
        $filters = [
            'q' => mb_substr($text('q'), 0, 80),
            'kategorie' => $text('kategorie'),
            'sterne' => in_array($text('sterne'), ['gut', 'kritisch'], true) ? $text('sterne') : '',
            'sort' => in_array($text('sort'), ['hilfreich', 'kritisch'], true) ? $text('sort') : '',
        ];
        $base = CommunityTopics::published();
        if ($topic) {
            $base->whereIn('id', array_keys(array_filter($index['reviews'], fn ($topics) => in_array($topic, $topics, true))));
        }
        $perProduct = (clone $base)->groupBy('product_id')->selectRaw('product_id, count(*) as n')->toBase()->pluck('n', 'product_id');
        $counts = Product::whereIn('id', $perProduct->keys())->whereNotNull('category_id')->get(['id', 'category_id'])
            ->groupBy('category_id')->map(fn ($products) => $products->sum(fn ($p) => $perProduct[$p->id]));
        $categories = Category::whereIn('id', $counts->keys())->get()->sortByDesc(fn ($c) => $counts[$c->id])->values();
        $category = $categories->firstWhere('slug', $filters['kategorie']);
        $filters['kategorie'] = $category?->slug ?? '';

        $query = (clone $base)->with('product.category')
            ->when($category, fn ($q) => $q->whereHas('product', fn ($p) => $p->where('category_id', $category->id)))
            ->when($filters['sterne'] === 'gut', fn ($q) => $q->where('rating', '>=', 4))
            ->when($filters['sterne'] === 'kritisch', fn ($q) => $q->where('rating', '<=', 3));
        foreach (array_slice(preg_split('/\s+/u', $filters['q'], -1, PREG_SPLIT_NO_EMPTY), 0, 6) as $word) {
            $like = '%'.addcslashes($word, '%_\\').'%';
            $query->where(fn ($q) => $q->where('body', 'like', $like)->orWhere('body_en', 'like', $like)
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $like)->orWhere('brand_name', 'like', $like)));
        }
        match ($filters['sort']) {
            'hilfreich' => $query->orderByDesc('helpful'),
            'kritisch' => $query->orderByRaw('rating is null')->orderBy('rating'),
            default => null,
        };
        // a review from another site counts from the day it was written there, without a known day it comes last
        $query->orderByRaw('case when source_url is null then created_at else source_date end desc')->orderByDesc('id');
        $path = '/community'.($topic ? '/'.$topic : '');
        $reviews = $query->paginate(self::PER_PAGE, ['*'], 'seite')->withPath($path)->appends(array_filter($filters));

        return [
            'topic' => $topic, 'path' => $path, 'filters' => $filters, 'reviews' => $reviews, 'topicCounts' => $index['topics'], 'reviewTopics' => $index['reviews'],
            'categories' => $categories, 'categoryCounts' => $counts,
            'hasExternal' => (clone $base)->whereNotNull('source_url')->exists(),
            // filtered lists and further pages repeat what the topic and product pages show
            'indexable' => ! array_filter($filters) && $reviews->currentPage() === 1,
        ];
    }

    private function notify(CommunityQuestion $question, string $kind, string $body): void
    {
        if ($admin = config('wasser.admin_email')) {
            Mail::to($admin)->send(new CommunityPostMail($question, $kind, $body));
        }
    }

    /** @return array<string, string> */
    private function messages(): array
    {
        $en = app()->getLocale() === 'en';

        return [
            'title.*' => $en ? 'Please write your question in 10 to 160 characters.' : 'Bitte schreiben Sie Ihre Frage mit 10 bis 160 Zeichen.',
            'body.max' => $en ? 'The text is too long.' : 'Der Text ist zu lang.',
            'body.*' => $en ? 'Please write at least 10 characters.' : 'Bitte schreiben Sie mindestens 10 Zeichen.',
            'name.*' => $en ? 'The name can have up to 60 characters.' : 'Der Name darf höchstens 60 Zeichen haben.',
        ];
    }
}
