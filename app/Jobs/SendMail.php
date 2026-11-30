<?php

namespace App\Jobs;

use App\Actions\DeliverMail;
use App\Models\SentMail;
use App\Support\Actor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends one row of the mail log (App\Actions\DeliverMail). Three tries 60/300/900 s apart; after the last one the
 * row is failed. Runs in the queue worker (s6 service "queue" in the image, DDEV daemon "queue").
 */
final class SendMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public readonly string $mailId) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    /**
     * @throws Throwable the transport error, so the queue retries
     */
    public function handle(DeliverMail $deliver): void
    {
        $mail = SentMail::query()->find($this->mailId);
        if ($mail !== null) {
            $deliver->handle(Actor::system(), $mail);
        }
    }

    public function failed(?Throwable $e): void
    {
        $mail = SentMail::query()->find($this->mailId);
        if ($mail !== null) {
            app(DeliverMail::class)->fail($mail, $e);
        }
    }
}
