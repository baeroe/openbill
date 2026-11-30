<?php

namespace App\Rendering;

use App\Models\Document;
use App\Models\DocumentTypeSetting;
use App\Support\DocumentInspector;
use App\Support\Text;

/**
 * Subject and text of the mail of a document (spec OPBI-3 5.1): resolved document → document type (subject field,
 * text block of kind mail) → built-in text of the document language (mail.default.<type>.*), rendered as plain text
 * with the Liquid sandbox and the context of the document (finalized: from its snapshot).
 */
final class MailRenderer
{
    public function __construct(
        private readonly ContextBuilder $contexts,
        private readonly LiquidRenderer $renderer,
        private readonly DocumentInspector $inspector,
    ) {}

    /**
     * @param  string|null  $subject  overrides the stored subject for one mail (errors then at "subject")
     * @param  string|null  $body  overrides the stored text for one mail (errors then at "body")
     */
    public function render(Document $document, ?string $subject = null, ?string $body = null): RenderedMail
    {
        [$subjectSource, $bodySource] = self::sources($document);
        $document->loadMissing('groups.positions');
        $context = $this->contexts->build($document, $this->inspector->sources($document))->data;

        $errors = [];
        $render = function (string $source, string $path) use ($context, $document, &$errors): string {
            $result = $this->renderer->renderText($source, $context, $document->locale);
            if ($result instanceof RenderError) {
                $errors[] = ['path' => $path, 'line' => $result->line, 'message' => $result->message];

                return '';
            }

            return $result;
        };

        $renderedSubject = $render($subject ?? $subjectSource, $subject === null ? 'mail_subject' : 'subject');
        $renderedBody = $render($body ?? $bodySource, $body === null ? 'mail_body' : 'body');

        return new RenderedMail(self::oneLine($renderedSubject), trim($renderedBody), $errors);
    }

    /**
     * The Liquid sources of subject and text.
     *
     * @return array{0: string, 1: string}
     */
    public static function sources(Document $document): array
    {
        $setting = DocumentTypeSetting::query()->with('mailBlock')->find($document->type->value);
        $default = fn (string $part): string => Text::t("mail.default.{$document->type->value}.{$part}", [], $document->locale);

        return [
            self::firstText($document->mail_subject, $setting?->mail_subject) ?? $default('subject'),
            self::firstText($document->mail_body, $setting?->mailBlock?->body) ?? $default('body'),
        ];
    }

    private static function firstText(?string ...$texts): ?string
    {
        foreach ($texts as $text) {
            if ($text !== null && trim($text) !== '') {
                return $text;
            }
        }

        return null;
    }

    /** A subject is one line of at most 255 characters. */
    private static function oneLine(string $subject): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $subject)), 0, 255);
    }
}
