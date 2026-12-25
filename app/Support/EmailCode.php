<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/** Six-digit code that proves an account can read the mail of its address. */
class EmailCode
{
    private const MINUTES = 15;

    /** Without a real mailer no code can arrive: requests then reach the admin as unconfirmed. */
    public static function enabled(): bool
    {
        return ! in_array(config('mail.default'), [null, '', 'log', 'array'], true);
    }

    /** False when the mail could not be handed over or the account has asked too often today. */
    public static function send(User $user): bool
    {
        if (! self::enabled() || ! RateLimiter::attempt('email-code-send:'.$user->id, 10, fn () => true, 86400)) {
            return false;
        }
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        try {
            Mail::raw("Ihr Code für WASSER.MARKET: {$code}\nEr gilt ".self::MINUTES." Minuten. Wenn Sie kein Markenkonto angefragt haben, ignorieren Sie diese E-Mail.\n\n"
                ."Your code for WASSER.MARKET: {$code}\nIt is valid for ".self::MINUTES.' minutes. If you did not request a brand account, ignore this e-mail.',
                fn ($m) => $m->to($user->email)->subject('WASSER.MARKET: Code '.$code));
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
        Cache::put(self::key($user), self::hash($user, $code), now()->addMinutes(self::MINUTES));
        RateLimiter::clear('email-code-try:'.$user->id);

        return true;
    }

    public static function pending(User $user): bool
    {
        return Cache::has(self::key($user));
    }

    /** Five tries per code and thirty a day, so the code cannot be guessed. A code works once and only for the address it was sent to. */
    public static function check(User $user, string $code): bool
    {
        foreach (['email-code-try:' => [5, self::MINUTES * 60], 'email-code-day:' => [30, 86400]] as $key => [$max, $seconds]) {
            if (! RateLimiter::attempt($key.$user->id, $max, fn () => true, $seconds)) {
                return false;
            }
        }
        $hash = Cache::get(self::key($user));
        if (! is_string($hash) || ! hash_equals($hash, self::hash($user, preg_replace('/\D/', '', $code)))) {
            return false;
        }
        Cache::forget(self::key($user));

        return true;
    }

    private static function key(User $user): string
    {
        return 'email-code:'.$user->id;
    }

    private static function hash(User $user, string $code): string
    {
        return hash_hmac('sha256', $user->id.'|'.mb_strtolower($user->email).'|'.$code, (string) config('app.key'));
    }
}
