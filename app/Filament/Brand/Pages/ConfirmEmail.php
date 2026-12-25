<?php

namespace App\Filament\Brand\Pages;

use App\Models\User;
use App\Support\EmailCode;
use Filament\Actions\Action;
use Filament\Auth\Pages\EmailVerification\EmailVerificationPrompt;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/** After the registration: the code from the mail. The brand request reaches the admin once it was entered. */
class ConfirmEmail extends EmailVerificationPrompt
{
    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        parent::mount();
        $user = Filament::auth()->user();
        // accounts from the time before the mailer was set up have no code yet
        if ($user instanceof User && ! $user->hasVerifiedEmail() && ! EmailCode::pending($user)) {
            EmailCode::send($user);
        }
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            TextInput::make('code')->label(__('Code from the e-mail'))->required()->maxLength(12)
                ->extraInputAttributes(['inputmode' => 'numeric', 'autocomplete' => 'one-time-code'])->autofocus(),
        ]);
    }

    public function verify(): void
    {
        $user = $this->getVerifiable();
        if (! $user->hasVerifiedEmail()) {
            $code = (string) $this->form->getState()['code'];
            if (! EmailCode::enabled() || ! EmailCode::check($user, $code)) {
                throw ValidationException::withMessages(['data.code' => __('This code is wrong or has expired. Please request a new one.')]);
            }
            $user->markEmailAsVerified();
            $user->brandMembers()->where('status', 'pending')->get()->each->submit();
        }
        $this->redirect(Filament::getUrl());
    }

    protected function sendEmailVerificationNotification(MustVerifyEmail $user): void
    {
        if (! $user->hasVerifiedEmail() && ! EmailCode::send($user)) {
            Notification::make()->title(__('The e-mail could not be sent. Please try again later or write to :contact.', ['contact' => config('wasser.company.email')]))->danger()->send();
            $this->halt();
        }
    }

    public function getTitle(): string|Htmlable
    {
        return EmailCode::enabled() ? __('Confirm your e-mail address') : __('We are checking your request');
    }

    public function getHeading(): string|Htmlable|null
    {
        return $this->getTitle();
    }

    public function content(Schema $schema): Schema
    {
        if (! EmailCode::enabled()) {
            return $schema->components([
                Text::make(__('We have received your request and check it by hand. Your account opens here as soon as we have approved it.')),
            ]);
        }

        return $schema->components([
            Text::make(__('We have sent a six-digit code to :email. We check your request once you have entered it.', ['email' => $this->getVerifiable()->getEmailForVerification()])),
            Form::make([EmbeddedSchema::make('form')])->id('form')->livewireSubmitHandler('verify')->footer([
                Actions::make([Action::make('verify')->label(__('Confirm'))->submit('verify')])->fullWidth(),
            ]),
            Text::make(new HtmlString(e(__('No e-mail? Please check your spam folder.')).' '.$this->resendNotificationAction->toHtml())),
        ]);
    }
}
