<?php

namespace App\Filament\Brand\Pages;

use App\Models\Brand;
use App\Models\BrandMember;
use App\Models\User;
use App\Support\CompanyDomain;
use App\Support\EmailCode;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** Account plus the first brand request. The brand opens after the admin's approval. */
class Register extends \Filament\Auth\Pages\Register
{
    protected function fillFromQuery(): array
    {
        $brand = Brand::public()->where('slug', (string) request()->query('brand'))->first();

        return ['brand_id' => $brand?->id];
    }

    protected function afterFill(): void
    {
        $this->data = array_merge($this->data ?? [], array_filter($this->fillFromQuery()));
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            ...self::brandFields(),
            $this->getNameFormComponent(),
            $this->getEmailFormComponent()->label(__('Company e-mail address'))
                ->helperText(fn (Get $get) => ($host = self::brandHost($get('brand_id'))) ? __('Required: an address ending in @:domain. This shows us that you belong to the brand.', ['domain' => $host])
                    : __('Required: an address on the domain of the brand website. This shows us that you belong to the brand.'))
                ->rule(fn (Get $get) => self::domainRule(fn ($value) => $value, $get)),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            Checkbox::make('consent')->label(__('I am authorised to represent this brand.'))->accepted()->dehydrated(false),
        ]);
    }

    /**
     * Shared with the request form on the dashboard, where the address of the signed-in account has to match.
     */
    public static function brandFields(?string $accountEmail = null): array
    {
        $rule = fn (Get $get) => $accountEmail === null ? null : self::domainRule(fn () => $accountEmail, $get);

        return [
            Select::make('brand_id')->label(__('Your brand'))->searchable()
                ->options(fn () => Brand::public()->orderBy('name')->pluck('name', 'id')->all())
                ->placeholder(__('Choose, or leave empty if it is not listed'))->live()
                ->requiredWithout('new_brand')->validationMessages(['required_without' => __('Choose your brand or enter a new name.')])
                ->rule($rule, fn (Get $get) => $accountEmail !== null && self::brandHost($get('brand_id')) !== null),
            TextInput::make('new_brand')->label(__('Brand is not listed: name'))->maxLength(120)
                ->visible(fn (Get $get) => blank($get('brand_id')))
                // a listed brand has a known website; its name typed here would avoid the comparison with it
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                    if (Brand::public()->where('slug', Str::slug((string) $value))->exists()) {
                        $fail(__('This brand is already listed. Please choose it above.'));
                    }
                }),
            // only asked for when the catalogue has none: the address must match the website we know, not one the applicant enters
            TextInput::make('brand_website')->label(__('Brand website'))->url()->rule('url:http,https')->maxLength(191)->placeholder('https://')
                ->visible(fn (Get $get) => self::brandHost($get('brand_id')) === null)->required()
                ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                    if (CompanyDomain::host((string) $value) === null) {
                        $fail(__('Please enter the brand\'s own website, not a page on a marketplace or social network.'));
                    }
                })
                ->rule($rule, $accountEmail !== null),
            TextInput::make('role')->label(__('Your position in the company'))->maxLength(120)->required(),
            TextInput::make('phone')->label(__('Phone number for questions'))->tel()->maxLength(40)->required()
                ->default(fn () => auth()->user()?->brandMembers()->latest('id')->value('phone')),
        ];
    }

    /** Domain of the website stored for a brand; null when the applicant has to name it. */
    private static function brandHost(mixed $brandId): ?string
    {
        return $brandId ? CompanyDomain::host(Brand::public()->whereKey($brandId)->value('website')) : null;
    }

    /** @param  \Closure(mixed): ?string  $email  the address to check, given the value of the validated field */
    private static function domainRule(\Closure $email, Get $get): \Closure
    {
        return function (string $attribute, mixed $value, \Closure $fail) use ($email, $get) {
            $host = self::brandHost($get('brand_id')) ?? CompanyDomain::host((string) $get('brand_website'));
            // without a usable website the website field itself reports the problem
            if ($host !== null && ! CompanyDomain::matches($email($value), $host)) {
                $fail(self::domainMessage($host));
            }
        };
    }

    public static function domainMessage(string $host): string
    {
        return __('The e-mail address must belong to the brand website: name@:domain. If your company uses another domain, write to :contact.',
            ['domain' => $host, 'contact' => config('wasser.company.email')]);
    }

    /** Filament allows two attempts a minute, rejected forms included; a wrong address must be correctable without a wait. */
    protected function rateLimit($maxAttempts, $decaySeconds = 60, $method = null, $component = null)
    {
        parent::rateLimit(max($maxAttempts, 8), $decaySeconds, $method ?? 'register', $component);
    }

    protected function handleRegistration(#[\SensitiveParameter] array $data): Model
    {
        $user = User::create(Arr::only($data, ['name', 'email', 'password']) + ['is_admin' => false]);
        BrandMember::request($user, $data);

        return $user;
    }

    /** The account exists even when the mail server is down; the confirmation page can send the code again. */
    protected function sendEmailVerificationNotification(Model $user): void
    {
        EmailCode::send($user);
    }
}
