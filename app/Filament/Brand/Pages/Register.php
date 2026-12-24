<?php

namespace App\Filament\Brand\Pages;

use App\Models\Brand;
use App\Models\BrandMember;
use App\Models\User;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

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
            $this->getNameFormComponent(),
            $this->getEmailFormComponent()->helperText(__('Please use your company address: it speeds up the check.')),
            $this->getPasswordFormComponent(),
            $this->getPasswordConfirmationFormComponent(),
            ...self::brandFields(),
            Checkbox::make('consent')->label(__('I am authorised to represent this brand.'))->accepted()->dehydrated(false),
        ]);
    }

    /** Shared with the request form on the dashboard. */
    public static function brandFields(): array
    {
        return [
            Select::make('brand_id')->label(__('Your brand'))->searchable()
                ->options(fn () => Brand::public()->orderBy('name')->pluck('name', 'id')->all())
                ->placeholder(__('Choose, or leave empty if it is not listed'))->live()
                ->requiredWithout('new_brand')->validationMessages(['required_without' => __('Choose your brand or enter a new name.')]),
            TextInput::make('new_brand')->label(__('Brand is not listed: name'))->maxLength(120)
                ->visible(fn (Get $get) => blank($get('brand_id'))),
            TextInput::make('brand_website')->label(__('Brand website'))->url()->rule('url:http,https')->maxLength(191)->placeholder('https://')
                ->required(fn (Get $get) => blank($get('brand_id'))),
            TextInput::make('role')->label(__('Your position in the company'))->maxLength(120)->required(),
        ];
    }

    protected function handleRegistration(#[\SensitiveParameter] array $data): Model
    {
        $user = User::create(Arr::only($data, ['name', 'email', 'password']) + ['is_admin' => false]);
        BrandMember::request($user, $data);

        return $user;
    }

    /** The account exists even when the mail server is down; the confirmation page can send the mail again. */
    protected function sendEmailVerificationNotification(Model $user): void
    {
        try {
            parent::sendEmailVerificationNotification($user);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
