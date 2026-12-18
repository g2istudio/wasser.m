# WASSER.MARKET

Independent water technology database (DE/EN), built on Laravel 13.

- `app/` – models (Brand, Product, Category, Review, Page, Redirect), controllers, import command
- `resources/views/` – shared layout, page and product templates
- `public/assets/` – CSS, JS, images (unchanged from the static site)
- `legacy/` – the former static site; source for `php artisan wasser:import-legacy`
- `scripts/agent-runtime/` – Python product import agent
- `deploy/` – Docker deployment

## Local development

```bash
composer install
cp .env.example .env && php artisan key:generate
touch database/database.sqlite && php artisan migrate
php artisan wasser:import-legacy
php artisan serve
```

All public URLs of the static site are kept (extensionless; `*.html` → 301).
