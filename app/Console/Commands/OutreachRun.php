<?php

namespace App\Console\Commands;

use App\Mail\OutreachMail;
use App\Models\Brand;
use App\Models\OutreachMessage;
use App\Services\OutreachComposer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Plans data requests to manufacturers, creates reminders and sends approved
 * messages. Nothing is sent unless WASSER_OUTREACH_ENABLED=true.
 */
class OutreachRun extends Command
{
    protected $signature = 'wasser:outreach {--plan : create drafts for brands not contacted recently} {--send : send approved messages} {--limit=}';

    protected $description = 'Manufacturer data requests by e-mail';

    public function handle(OutreachComposer $composer): int
    {
        $plan = $this->option('plan') || ! $this->option('send');
        $send = $this->option('send') || ! $this->option('plan');

        if ($plan) {
            $created = 0;
            foreach (Brand::whereNotNull('contact_email')->where('outreach_opt_out', false)->get() as $brand) {
                $recent = OutreachMessage::where('brand_id', $brand->id)->where(fn ($q) => $q->whereIn('status', ['draft', 'approved'])
                    ->orWhere('created_at', '>', now()->subDays(90)))->exists();
                // Several brands with one address (same company): one request at a time.
                $sameAddress = OutreachMessage::where('to_email', $brand->contact_email)->where('brand_id', '!=', $brand->id)
                    ->where(fn ($q) => $q->whereIn('status', ['draft', 'approved'])->orWhere('created_at', '>', now()->subDays(90)))->exists();
                if (! $recent && ! $sameAddress && ($msg = $composer->draft($brand))) {
                    if (config('wasser.outreach.auto_send')) {
                        $msg->update(['status' => 'approved']);
                    }
                    $created++;
                }
            }
            // One reminder after N days without reply.
            $days = (int) config('wasser.outreach.reminder_days', 10);
            OutreachMessage::where('kind', 'initial')->where('status', 'sent')->where('sent_at', '<', now()->subDays($days))
                ->whereDoesntHave('brand', fn ($q) => $q->where('outreach_opt_out', true))
                ->whereNotExists(fn ($q) => $q->from('outreach_messages as r')->whereColumn('r.parent_id', 'outreach_messages.id'))
                ->get()->each(function ($m) use ($composer, &$created) {
                    $composer->reminder($m);
                    $created++;
                });
            $this->info("Outreach drafts created: {$created}");
        }

        if ($send) {
            if (! config('wasser.outreach.enabled')) {
                $this->warn('Outreach sending is disabled (WASSER_OUTREACH_ENABLED=false).');

                return self::SUCCESS;
            }
            $perDay = (int) ($this->option('limit') ?: config('wasser.outreach.per_day', 20));
            $left = max(0, $perDay - OutreachMessage::where('sent_at', '>', now()->subDay())->count());
            $sent = 0;
            foreach (OutreachMessage::where('status', 'approved')->with('brand', 'parent')->orderBy('id')->limit($left)->get() as $msg) {
                if ($msg->brand->outreach_opt_out) {
                    $msg->update(['status' => 'cancelled']);

                    continue;
                }
                $domain = parse_url(config('wasser.site_url'), PHP_URL_HOST) ?: 'wasser.market';
                $msg->update(['message_id' => $msg->message_id ?: Str::uuid().'@'.$domain]);
                try {
                    Mail::mailer(config('wasser.outreach.mailer'))->to($msg->to_email)->send(new OutreachMail($msg));
                    $msg->update(['status' => 'sent', 'sent_at' => now(), 'error' => null]);
                    $sent++;
                } catch (\Throwable $e) {
                    $msg->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000)]);
                }
            }
            $this->info("Outreach sent: {$sent}");
        }

        return self::SUCCESS;
    }
}
