<?php

namespace App\Support;

use App\Enums\DocumentFileKind;
use App\Models\Document;

/**
 * The files a mail of a finalized document carries (spec OPBI-3 5.3): its archived PDF, its XML when there is one,
 * and the frozen attachments of quotes/confirmations (the archived PDF of each text document version).
 */
final class MailAttachments
{
    /**
     * @return list<array{filename: string, kind: string, document_id: string, sha256: string}>
     */
    public static function of(Document $document): array
    {
        $files = [];
        foreach ($document->files()->whereIn('kind', [DocumentFileKind::Pdf, DocumentFileKind::Xml])->orderBy('kind')->get() as $file) {
            $kind = $file->kind->value;
            $files[] = ['filename' => DownloadFile::nameFor($document, $kind), 'kind' => $kind, 'document_id' => $document->id, 'sha256' => (string) $file->sha256];
        }
        foreach ($document->snapshot->data['attachments'] ?? [] as $attachment) {
            $files[] = [
                'filename' => self::safe("{$attachment['slug']}-{$attachment['number']}").'.pdf',
                'kind' => 'attachment',
                'document_id' => (string) $attachment['document_id'],
                'sha256' => (string) $attachment['sha256'],
            ];
        }

        return $files;
    }

    private static function safe(string $name): string
    {
        return (string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $name);
    }
}
