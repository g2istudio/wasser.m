<?php

namespace App\Filament\Brand\Pages;

use App\Models\BrandMember;
use App\Support\CompanyDomain;
use App\Support\EmailCode;
use Filament\Auth\Pages\EditProfile;
use Filament\Schemas\Components\Component;
use Illuminate\Database\Eloquent\Model;

/** The address decided about the brand: a new one has to fit as well and is confirmed with a code. */
class Profile extends EditProfile
{
    protected function getEmailFormComponent(): Component
    {
        return parent::getEmailFormComponent()
            // a new address locks the account until it is confirmed, which needs a mailer
            ->disabled(! EmailCode::enabled())
            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail) {
                if (mb_strtolower((string) $value) === mb_strtolower($this->getUser()->email)) {
                    return;
                }
                foreach ($this->getUser()->brandMembers()->where('status', '!=', 'rejected')->with('brand')->get() as $member) {
                    /** @var BrandMember $member */
                    if (($host = $member->host()) && ! CompanyDomain::matches((string) $value, $host)) {
                        $fail(Register::domainMessage($host));

                        return;
                    }
                }
            });
    }

    protected function sendEmailVerificationNotification(Model $record): void
    {
        if (! $record->hasVerifiedEmail()) {
            EmailCode::send($record);
        }
    }
}
