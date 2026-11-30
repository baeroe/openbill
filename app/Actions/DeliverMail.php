<?php

namespace App\Actions;

use App\Enums\EventAction;
use App\Enums\MailKind;
use App\Enums\MailStatus;
use App\Exceptions\ArchiveCorruptedException;
use App\Models\DocumentFile;
use App\Models\SentMail;
use App\Rendering\PdfArchive;
use App\Support\Actor;
use App\Support\EventLog;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Sends one queued row of the mail log exactly as it was frozen (spec OPBI-3 5.4); nothing is rendered again.
 * The attachments are the archived files, checked against their SHA-256 (a mismatch fails at once, no retry).
 * Success: Message-ID, the server's answer and the raw mail (.eml on the disk archive) are kept, status sent, event
 * "sent" on the document. A transport error is kept as an attempt (without credentials) and thrown again, so the
 * queue retries; $final (test mails) fails at once instead.
 *
 * Known limit (at-least-once): if the worker dies after the mail server accepted the mail but before "sent" is
 * stored, the retry sends it a second time. A failure to store the .eml after acceptance keeps the row sent
 * (eml_path null, logged), so no retry sends it twice.
 */
final class DeliverMail
{
    private const DISK = 'archive';

    public function __construct(private readonly PdfArchive $archive) {}

    /**
     * @throws Throwable the transport error, unless $final
     */
    public function handle(Actor $actor, SentMail $mail, bool $final = false): SentMail
    {
        if ($mail->status !== MailStatus::Queued) {
            return $mail;
        }

        try {
            $files = $this->files($mail);
        } catch (ArchiveCorruptedException $e) {
            $this->attempt($mail, 'Archive corrupted: '.$e->getMessage());

            return $this->fail($mail);
        }

        try {
            $sent = Mail::mailer()->raw($mail->body, function (Message $message) use ($mail, $files): void {
                $message->from($mail->from, $mail->from_name !== '' ? $mail->from_name : null)
                    ->replyTo($mail->reply_to)
                    ->to($mail->to)
                    ->subject($mail->subject);
                if ($mail->bcc !== []) {
                    $message->bcc($mail->bcc);
                }
                foreach ($files as [$name, $mime, $contents]) {
                    $message->attachData($contents, $name, ['mime' => $mime]);
                }
            }) ?? throw new RuntimeException('The mailer did not send the mail.');
        } catch (Throwable $e) {
            $this->attempt($mail, self::clean($e));
            if ($final) {
                return $this->fail($mail);
            }
            throw $e;
        }

        $raw = $sent->toString();
        $path = null;
        try {
            $path = 'mails/'.$mail->created_at?->format('Y')."/{$mail->id}.eml";
            Storage::disk(self::DISK)->put($path, $raw) ?: throw new RuntimeException("Could not write {$path}.");
        } catch (Throwable $e) {
            // the server accepted the mail: keep it sent, a retry would send it twice
            Log::error('openbill: the .eml of a sent mail could not be stored', ['mail_id' => $mail->id, 'error' => $e->getMessage()]);
            $path = null;
        }

        $messageId = preg_match('/^Message-ID:\s*<([^>\r\n]+)>/mi', $raw, $m) === 1 ? $m[1] : $sent->getMessageId();
        $mail->forceFill([
            'status' => MailStatus::Sent,
            'sent_at' => now(),
            'message_id' => $messageId,
            'server_response' => self::serverResponse($sent->getDebug()),
            'eml_path' => $path,
            'eml_sha256' => $path === null ? null : hash('sha256', $raw),
        ])->save();

        if ($mail->kind === MailKind::Document && $mail->document !== null) {
            EventLog::record($mail->document, self::actorOf($mail), EventAction::Sent, [
                'mail_id' => $mail->id,
                'to' => $mail->to,
                'subject' => $mail->subject,
                'attachments' => array_map(fn (array $a): array => ['filename' => $a['filename'], 'sha256' => $a['sha256']], $mail->attachments),
                'message_id' => $messageId,
            ]);
        }

        return $mail;
    }

    /** Gives up: status failed and event send_failed on the document (last attempt of the job, or at once). */
    public function fail(SentMail $mail, ?Throwable $e = null): SentMail
    {
        if ($mail->status !== MailStatus::Queued) {
            return $mail;
        }
        $mail->forceFill(['status' => MailStatus::Failed, 'error' => $mail->error ?? ($e === null ? 'Failed.' : self::clean($e))])->save();
        if ($mail->kind === MailKind::Document && $mail->document !== null) {
            EventLog::record($mail->document, self::actorOf($mail), EventAction::SendFailed, [
                'mail_id' => $mail->id,
                'to' => $mail->to,
                'error' => $mail->error,
            ]);
        }

        return $mail;
    }

    /**
     * Class and message of the error, credentials masked, at most 500 characters (never MAIL_USERNAME/PASSWORD).
     */
    public static function clean(Throwable $e): string
    {
        $text = class_basename($e).': '.$e->getMessage();
        foreach ([config('mail.mailers.smtp.password'), config('mail.mailers.smtp.username')] as $secret) {
            if (is_string($secret) && $secret !== '') {
                $text = str_replace([$secret, base64_encode($secret)], '***', $text);
            }
        }

        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 500);
    }

    /**
     * The last 250 answer of the SMTP dialogue: the acceptance of the mail ("250 2.0.0 Ok: queued as …").
     * Other transports have no dialogue: null.
     */
    public static function serverResponse(string $debug): ?string
    {
        // Symfony prefixes each line with a timestamp: "[2026-11-30T15:26:01.888555Z] < 250 2.0.0 Ok: queued as …"
        return preg_match_all('/^(?:\[[^\]]*\] )?< (250[ -].*?)\r?$/m', $debug, $m) > 0 ? mb_substr(trim((string) end($m[1])), 0, 500) : null;
    }

    private function attempt(SentMail $mail, string $error): void
    {
        $mail->forceFill([
            'attempts' => [...$mail->attempts, ['at' => now()->toAtomString(), 'error' => $error]],
            'error' => $error,
        ])->save();
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}> filename, MIME type, contents
     *
     * @throws ArchiveCorruptedException
     */
    private function files(SentMail $mail): array
    {
        $files = [];
        foreach ($mail->attachments as $attachment) {
            $file = DocumentFile::query()->where('document_id', $attachment['document_id'])->where('sha256', $attachment['sha256'])->first()
                ?? throw ArchiveCorruptedException::missingAttachment($attachment['filename']);
            $files[] = [$attachment['filename'], $attachment['kind'] === 'xml' ? 'application/xml' : 'application/pdf', $this->archive->read($file)];
        }

        return $files;
    }

    private static function actorOf(SentMail $mail): Actor
    {
        return Actor::stored($mail->actor_type, $mail->actor_id, $mail->user_id);
    }
}
