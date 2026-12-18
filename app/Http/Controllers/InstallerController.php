<?php

namespace App\Http\Controllers;

use App\Mail\InstallerRegistered;
use App\Mail\InstallerRequestMail;
use App\Models\Installer;
use App\Models\InstallerRequest;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Directory of installers (Fachbetriebe) with request and registration forms. */
class InstallerController extends Controller
{
    public const NEEDS = [
        'Untertisch-Umkehrosmose' => 'Under-sink reverse osmosis',
        'Direct-Flow-RO' => 'Direct-flow RO',
        'Wasserfilter' => 'Water filter',
        'Enthärtung' => 'Water softener',
        'Hauswasserfilter' => 'Whole-house filter',
        'Wartung / Filterwechsel' => 'Maintenance / filter change',
        'Wasseranalyse' => 'Water analysis',
    ];

    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $specialty = (string) $request->query('s');
        $all = Installer::published()->orderByDesc('verified')->orderBy('sample')->orderByDesc('rating')->get();
        $plz = preg_match('/^\d{2,5}$/', $q) ? $q : null;
        $list = $all->filter(function (Installer $i) use ($q, $plz, $specialty) {
            if ($specialty !== '' && ! in_array($specialty, $i->specialties ?? [], true)) {
                return false;
            }
            if ($q === '') {
                return true;
            }
            if ($plz) {
                return $i->servesPlz($plz);
            }
            $hay = mb_strtolower($i->city.' '.$i->region.' '.$i->area.' '.$i->name);

            return str_contains($hay, mb_strtolower($q));
        })->values();
        $specialties = $all->flatMap(fn ($i) => $i->specialties ?? [])->unique()->sort()->values();

        return view('installers.index', ['installers' => $list, 'q' => $q, 'specialty' => $specialty, 'specialties' => $specialties, 'total' => $all->count()]);
    }

    public function show(string $slug)
    {
        $installer = Installer::published()->where('slug', $slug)->firstOrFail();

        return view('installers.show', ['installer' => $installer]);
    }

    public function request(Request $request)
    {
        if ($request->filled('website')) {
            return back()->with('installer_ok', true);
        }
        $data = $request->validate([
            'installer' => ['nullable', 'string', 'max:191'],
            'product' => ['nullable', 'string', 'max:191'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'string', 'max:40'],
            'plz' => ['required', 'regex:/^\d{5}$/'],
            'need' => ['nullable', 'string', 'max:60'],
            'message' => ['nullable', 'string', 'max:2000'],
            'consent' => ['accepted'],
        ]);
        $installer = ! empty($data['installer']) ? Installer::published()->where('slug', $data['installer'])->first() : null;
        $product = ! empty($data['product']) ? Product::published()->where('slug', $data['product'])->first() : null;
        $req = InstallerRequest::create([
            'installer_id' => $installer?->id, 'product_id' => $product?->id,
            'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
            'plz' => $data['plz'], 'need' => $data['need'] ?? null, 'message' => $data['message'] ?? null,
            'ip_hash' => hash('sha256', $request->ip().config('app.key')),
        ]);
        $req->load('installer', 'product');
        if ($installer && ! $installer->sample && $installer->verified && $installer->email) {
            Mail::to($installer->email)->send(new InstallerRequestMail($req));
            $req->update(['status' => 'forwarded']);
        }
        if ($admin = config('wasser.admin_email')) {
            Mail::to($admin)->send(new InstallerRequestMail($req));
        }

        return back()->with('installer_ok', true);
    }

    public function registerForm()
    {
        return view('installers.register', ['needs' => self::NEEDS]);
    }

    public function register(Request $request)
    {
        if ($request->filled('website_hp')) {
            return redirect('/professionals/eintragen')->with('installer_ok', true);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191'],
            'type' => ['nullable', 'string', 'max:120'],
            'city' => ['required', 'string', 'max:120'],
            'region' => ['nullable', 'string', 'max:120'],
            'plz_prefixes' => ['required', 'string', 'max:200'],
            'radius_km' => ['nullable', 'integer', 'min:1', 'max:500'],
            'specialties' => ['required', 'array', 'min:1'],
            'specialties.*' => ['string', 'max:60'],
            'about' => ['nullable', 'string', 'max:3000'],
            'email' => ['required', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'string', 'max:40'],
            'website' => ['nullable', 'url', 'max:191'],
            'consent' => ['accepted'],
        ]);
        $prefixes = collect(preg_split('/[\s,;]+/', $data['plz_prefixes']))->map(fn ($p) => preg_replace('/\D/', '', $p))
            ->filter(fn ($p) => strlen($p) >= 1 && strlen($p) <= 5)->unique()->values()->all();
        $base = Str::slug($data['name'].' '.$data['city']);
        $slug = $base;
        for ($n = 2; Installer::where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }
        $installer = Installer::create([
            'slug' => $slug, 'name' => $data['name'], 'type' => $data['type'] ?? null, 'city' => $data['city'],
            'region' => $data['region'] ?? null, 'plz_prefixes' => $prefixes, 'radius_km' => $data['radius_km'] ?? null,
            'area' => $data['city'], 'specialties' => array_values($data['specialties']), 'about' => $data['about'] ?? null,
            'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'website' => $data['website'] ?? null,
            'status' => 'pending',
        ]);
        if ($admin = config('wasser.admin_email')) {
            Mail::to($admin)->send(new InstallerRegistered($installer));
        }

        return redirect('/professionals/eintragen')->with('installer_ok', true);
    }
}
