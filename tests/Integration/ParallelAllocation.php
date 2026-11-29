<?php

namespace Tests\Integration;

use App\Actions\AllocateDocumentNumber;
use App\Actions\FinalizeDocument;
use App\Contracts\DocumentArchiver;
use App\Enums\DocumentType;
use App\Exceptions\ComplianceFailedException;
use App\Exceptions\DocumentLockedException;
use App\Models\Document;
use App\Support\Actor;
use App\Support\NullDocumentArchiver;
use Carbon\Carbon;
use Closure;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Work for the child processes of the Integration tests. The closure is serialized together with its
 * scope class; a closure defined in a Pest file would carry Pest's generated test class, which the
 * child process (`php artisan invoke-serialized-closure`) cannot load. This class is autoloaded.
 */
final class ParallelAllocation
{
    /** @return Closure(): array{database: string, numbers: list<string>} */
    public static function task(int $count = 5): Closure
    {
        return static function () use ($count): array {
            $numbers = [];
            for ($i = 0; $i < $count; $i++) {
                $numbers[] = DB::transaction(
                    fn () => app(AllocateDocumentNumber::class)->handle(DocumentType::Invoice, '2026-10-11'),
                );
            }

            return ['database' => DB::connection()->getDatabaseName(), 'numbers' => $numbers];
        };
    }

    /**
     * Runs app:generate-recurring as if today were $today; returns the exit code.
     *
     * @return Closure(): int
     */
    public static function generateRecurringTask(string $today): Closure
    {
        return static function () use ($today): int {
            Carbon::setTestNow($today);

            return Artisan::call('app:generate-recurring');
        };
    }

    /**
     * Tries to finalize every draft in $ids; returns per id the number, "locked" when another
     * process finalized it first, or the codes of the compliance issues that stopped it.
     *
     * @param  list<string>  $ids
     * @return Closure(): array<string, string>
     */
    public static function finalizeTask(array $ids): Closure
    {
        return static function () use ($ids): array {
            // number allocation is under test here, not rendering: no Gotenberg, no archive files in child processes
            app()->bind(DocumentArchiver::class, NullDocumentArchiver::class);
            $results = [];
            foreach ($ids as $id) {
                try {
                    $document = app(FinalizeDocument::class)->handle(Actor::system(), Document::query()->findOrFail($id));
                    $results[$id] = (string) $document->number;
                } catch (DocumentLockedException) {
                    $results[$id] = 'locked';
                } catch (ComplianceFailedException $e) {
                    $results[$id] = implode(',', array_column($e->toArray(), 'code'));
                }
            }

            return $results;
        };
    }
}
