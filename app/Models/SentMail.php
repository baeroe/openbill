<?php

namespace App\Models;

use App\Enums\ActorType;
use App\Enums\MailKind;
use App\Enums\MailStatus;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * A row of the mail log (table mails; not "Mail" because of the facade). Immutable like the triggers of its
 * migration: the content never changes, only App\Jobs\SendMail sets the delivery columns while the row is queued,
 * and nothing is ever deleted.
 *
 * @property list<string> $to
 * @property list<string> $bcc
 * @property list<array{filename: string, kind: string, document_id: string, sha256: string}> $attachments
 * @property list<array{at: string, error: string}> $attempts
 */
class SentMail extends Model
{
    use HasUlids;

    protected $table = 'mails';

    protected $guarded = ['id'];

    /** What the job may set, and only while the row is queued. */
    public const DELIVERY = ['status', 'attempts', 'error', 'message_id', 'server_response', 'eml_path', 'eml_sha256', 'sent_at', 'updated_at'];

    protected static function booted(): void
    {
        static::updating(function (SentMail $mail): void {
            $content = array_diff(array_keys($mail->getDirty()), self::DELIVERY);
            if ($content !== [] || $mail->getOriginal('status') !== MailStatus::Queued) {
                throw new LogicException('Mails are immutable.');
            }
        });
        static::deleting(fn () => throw new LogicException('Mails are immutable.'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => MailKind::class,
            'status' => MailStatus::class,
            'actor_type' => ActorType::class,
            'to' => 'array',
            'bcc' => 'array',
            'attachments' => 'array',
            'attempts' => 'array',
            'sent_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Document, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /** @return BelongsTo<SentMail, $this> */
    public function retryOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'retry_of_id');
    }
}
