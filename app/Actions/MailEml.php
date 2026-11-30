<?php

namespace App\Actions;

use App\Exceptions\ActionNotAllowedException;
use App\Exceptions\ArchiveCorruptedException;
use App\Models\SentMail;
use App\Support\Actor;
use App\Support\DownloadFile;
use Illuminate\Support\Facades\Storage;

/** GET /api/mails/{id}/eml: the mail exactly as it was sent, checked against its SHA-256 (like DocumentPdf). */
final class MailEml
{
    /**
     * @throws ActionNotAllowedException|ArchiveCorruptedException
     */
    public function handle(Actor $actor, SentMail $mail): DownloadFile
    {
        if ($mail->eml_path === null || $mail->eml_sha256 === null) {
            throw ActionNotAllowedException::noEml();
        }
        $disk = Storage::disk('archive');
        $contents = $disk->exists($mail->eml_path) ? (string) $disk->get($mail->eml_path) : null;
        if ($contents === null || ! hash_equals($mail->eml_sha256, hash('sha256', $contents))) {
            throw ArchiveCorruptedException::mail($mail->id);
        }

        return new DownloadFile("{$mail->id}.eml", 'message/rfc822', $contents);
    }
}
