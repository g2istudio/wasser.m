<?php

namespace App\Jobs;

use App\Models\LinkCheck;
use App\Services\LinkCompare\LinkChecker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Handled by the `link-reader` container: the only one with internet access and the Claude key for links. */
class CheckLink implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 80;

    public function __construct(public int $checkId, public ?string $text = null)
    {
        $this->onQueue('links');
    }

    public function handle(LinkChecker $checker): void
    {
        $check = LinkCheck::find($this->checkId);
        // the visitor already got "busy" for a check that waited too long
        if ($check?->status === 'queued') {
            $checker->run($check, $this->text);
        }
    }

    public function failed(?\Throwable $e): void
    {
        LinkCheck::whereKey($this->checkId)->whereIn('status', LinkCheck::OPEN)->first()?->fail('failed');
    }
}
