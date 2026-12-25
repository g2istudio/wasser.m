<?php

return [
    // Public canonical origin used in canonical tags, sitemap and JSON-LD.
    'site_url' => rtrim(env('WASSER_SITE_URL', 'https://wasser.market'), '/'),
    'gtag_id' => env('WASSER_GTAG_ID', 'G-XYC4SQT8L5'),
    // Bump to bust browser caches of /assets/*.css and *.js.
    'asset_version' => env('WASSER_ASSET_VERSION', '20261225-categories1'),

    // Provider named in Impressum and Datenschutz. The repository is public: address, owner and register data that are not
    // published elsewhere are set in the environment only; empty values are left out on the pages.
    'company' => [
        'name' => env('WASSER_COMPANY_NAME', 'Yoodo Marketplace Inc.'),
        'owner' => env('WASSER_COMPANY_OWNER'),
        'street' => env('WASSER_COMPANY_STREET'),
        'city' => env('WASSER_COMPANY_CITY', 'Bacolor, Pampanga'),
        'country_de' => env('WASSER_COMPANY_COUNTRY_DE', 'Philippinen'),
        'country_en' => env('WASSER_COMPANY_COUNTRY_EN', 'Philippines'),
        'email' => env('WASSER_COMPANY_EMAIL', 'support@yoodo.ph'),
        'phone' => env('WASSER_COMPANY_PHONE'),
        'register' => env('WASSER_COMPANY_REGISTER'),
        'eu_representative' => env('WASSER_COMPANY_EU_REPRESENTATIVE'),  // Art. 27 GDPR
    ],

    // Receives installer requests and new installer registrations.
    'admin_email' => env('WASSER_ADMIN_EMAIL'),

    // Data requests to manufacturers (wasser:outreach). Nothing is sent while disabled.
    'outreach' => [
        'enabled' => (bool) env('WASSER_OUTREACH_ENABLED', false),
        'auto_send' => (bool) env('WASSER_OUTREACH_AUTO_SEND', false), // false: drafts wait for approval in the admin
        'mailer' => env('WASSER_OUTREACH_MAILER', 'outreach'),
        'from' => env('WASSER_OUTREACH_FROM'),
        'sender_name' => env('WASSER_OUTREACH_SENDER', 'Redaktion WASSER.MARKET'),
        'per_day' => (int) env('WASSER_OUTREACH_PER_DAY', 20),
        'reminder_days' => (int) env('WASSER_OUTREACH_REMINDER_DAYS', 10),
    ],

    // HMAC credentials for the Python import agent (POST /api/imports/products).
    // reading of manufacturers' PDFs (wasser:documents); switched on after a dry run on real pages
    'documents_enabled' => (bool) env('WASSER_DOCUMENTS_ENABLED', false),

    // Products from other shops on /compare (App\Services\LinkCompare). The web container needs only `enabled`;
    // the key belongs to the `link-reader` container alone (.env.links).
    'links' => [
        'enabled' => (bool) env('WASSER_LINKS_ENABLED', false),
        'api_key' => env('WASSER_LINKS_ANTHROPIC_KEY'),
        'model' => env('WASSER_LINKS_MODEL', 'claude-haiku-5-5'),
        'effort' => env('WASSER_LINKS_EFFORT', 'low'),
        'cache_days' => 7,
        // paid checks: per visitor and for the whole site
        'per_hour' => (int) env('WASSER_LINKS_PER_HOUR', 5),
        'per_day' => (int) env('WASSER_LINKS_PER_DAY', 15),
        'site_per_day' => (int) env('WASSER_LINKS_SITE_PER_DAY', 200),
        // new products that go live before the admin confirmed them
        'publish_per_day' => (int) env('WASSER_LINKS_PUBLISH_PER_DAY', 20),
        'publish_per_host' => (int) env('WASSER_LINKS_PUBLISH_PER_HOST', 8),
    ],

    'import_api' => [
        'key' => env('WASSER_IMPORT_API_KEY'),
        'secret' => env('WASSER_IMPORT_API_SECRET'),
        'max_clock_skew' => (int) env('WASSER_IMPORT_API_MAX_SKEW', 300),
        // published: agent cards go live at once; review: they wait in the admin panel.
        'default_status' => env('WASSER_IMPORT_DEFAULT_STATUS', 'review'),
    ],

    // Continuous company discovery across Europe (wasser:discovery), approved in batches in the admin panel.
    'discovery' => [
        'enabled' => env('WASSER_DISCOVERY_ENABLED', true),
        'batch_size' => (int) env('WASSER_DISCOVERY_BATCH_SIZE', 10),
        'min_confidence' => (float) env('WASSER_DISCOVERY_MIN_CONFIDENCE', 0.6),
        'candidate_buffer' => 25,       // keep this many vetted candidates waiting
        'max_searches_per_day' => (int) env('WASSER_DISCOVERY_MAX_SEARCHES_PER_DAY', 12),  // paid search credits are monthly
        'max_jobs_per_company' => 20,   // follow-up process-pending runs per company
        // [country for Brave (ALL = not supported there), language, query]
        'queries' => [
            ['DE', 'de', 'Umkehrosmoseanlage Hersteller'], ['DE', 'de', 'Wasserfilter Hersteller Deutschland'],
            ['DE', 'de', 'Enthärtungsanlage Hersteller'], ['DE', 'de', 'Trinkwasserfilter Untertisch Hersteller'],
            ['AT', 'de', 'Wasserfilter Hersteller Österreich'], ['CH', 'de', 'Wasseraufbereitung Hersteller Schweiz'],
            ['FR', 'fr', 'fabricant osmoseur'], ['FR', 'fr', "fabricant adoucisseur d'eau"], ['FR', 'fr', 'fabricant filtre à eau sous évier'],
            ['IT', 'it', 'produttore depuratore acqua osmosi inversa'], ['IT', 'it', 'produttore addolcitore acqua'],
            ['ES', 'es', 'fabricante ósmosis inversa'], ['ES', 'es', 'fabricante descalcificador agua'],
            ['NL', 'nl', 'fabrikant waterfilter omgekeerde osmose'], ['BE', 'nl', 'waterontharder fabrikant'],
            ['BE', 'fr', 'fabricant adoucisseur Belgique'], ['PL', 'pl', 'producent filtrów do wody odwrócona osmoza'],
            ['PL', 'pl', 'producent zmiękczaczy wody'], ['GB', 'en', 'reverse osmosis system manufacturer UK'],
            ['GB', 'en', 'water softener manufacturer UK'], ['GB', 'en', 'under sink water filter manufacturer UK'],
            ['ALL', 'cs', 'výrobce filtrů na vodu reverzní osmóza'], ['SE', 'sv', 'vattenfilter tillverkare omvänd osmos'],
            ['DK', 'da', 'vandfilter producent'], ['NO', 'nb', 'vannfilter produsent'], ['FI', 'fi', 'vedensuodatin valmistaja'],
            ['PT', 'pt-pt', 'fabricante osmose inversa'], ['ALL', 'hu', 'víztisztító gyártó fordított ozmózis'],
            ['ALL', 'ro', 'producator filtre apa osmoza inversa'], ['ALL', 'en', 'water filter manufacturer Ireland'],
            ['ALL', 'en', 'κατασκευαστής φίλτρων νερού αντίστροφη όσμωση'], ['ALL', 'sk', 'výrobca filtrov na vodu'],
            ['ALL', 'sl', 'proizvajalec vodnih filtrov'], ['ALL', 'hr', 'proizvođač filtera za vodu'],
            ['ALL', 'bg', 'производител филтри за вода'], ['ALL', 'lt', 'vandens filtrų gamintojas'],
            ['ALL', 'lv', 'ūdens filtru ražotājs'], ['ALL', 'et', 'veefiltrite tootja'],
            ['DE', 'en', 'water treatment systems manufacturer Europe'], ['GB', 'en', 'European water filtration brand reverse osmosis'],
        ],
    ],
];
