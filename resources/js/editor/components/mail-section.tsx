import { TextQuote } from 'lucide-react';
import { useEffect, useRef } from 'react';
import useSWR from 'swr';
import { keys } from '@/api/keys';
import { useTextBlocks } from '@/api/master-data';
import type { MailPreview } from '@/api/mails';
import type { DocumentDetail, TextBlockKind } from '@/api/types';
import { Button, Menu, MenuItem, TextInput, Textarea } from '@/components/ui';
import { t } from '@/lib/i18n';
import { focusAfterMenu } from '../focus';
import { appendText } from '../ops';
import type { Draft } from '../types';

const ORDER: TextBlockKind[] = ['mail', 'note', 'payment', 'closing', 'intro', 'clause'];

/** The rendered mail of the saved document; reloads whenever an autosave answer changed the document. */
export function useMailPreview(document: DocumentDetail) {
    const preview = useSWR<MailPreview>(keys.mailPreview(document.id));
    const first = useRef(true);
    const { mutate } = preview;
    useEffect(() => {
        if (first.current) {
            first.current = false;
            return;
        }
        void mutate();
    }, [document.updated_at, document.mail_subject, document.mail_body, mutate]);
    return preview;
}

const errorText = (errors: MailPreview['errors'], path: string) =>
    errors
        .filter((error) => error.path === path)
        .map((error) => (error.line ? t('editor.mail_error_line', { line: error.line, message: error.message }) : error.message))
        .join(' ') || undefined;

/** Draft: subject and text of the mail (Liquid, plain text), text blocks to insert and the rendered result of the saved state. */
export function MailSection({ draft, document, messages, update }: { draft: Draft; document: DocumentDetail; messages: Record<string, string>; update(fn: (draft: Draft) => Draft): void }) {
    const blocks = useTextBlocks().data ?? [];
    const sorted = [...blocks].sort((a, b) => ORDER.indexOf(a.kind) - ORDER.indexOf(b.kind));
    const preview = useMailPreview(document);
    const body = useRef<HTMLTextAreaElement>(null);
    const errors = preview.data?.errors ?? [];

    return (
        <section className="grid min-w-0 gap-3" aria-labelledby="mail-heading">
            <div>
                <h2 id="mail-heading" className="text-lg font-heading">
                    {t('editor.mail')}
                </h2>
                <p className="mt-0.5 text-sm text-muted">{t('editor.mail_text')}</p>
            </div>
            <TextInput
                label={t('editor.mail_subject')}
                value={draft.mail_subject ?? ''}
                path="document.mail_subject"
                maxLength={255}
                placeholder={t('editor.mail_default')}
                error={messages['document.mail_subject'] ?? errorText(errors, 'mail_subject')}
                onChange={(e) => update((d) => ({ ...d, mail_subject: e.target.value }))}
            />
            <Textarea
                ref={body}
                label={t('editor.mail_body')}
                aside={
                    <Menu
                        trigger={
                            <Button variant="ghost" size="sm" icon={<TextQuote />} disabled={sorted.length === 0}>
                                {t('editor.insert_block')}
                            </Button>
                        }
                    >
                        {sorted.map((block) => (
                            <MenuItem
                                key={block.id}
                                onSelect={() => {
                                    update((d) => ({ ...d, mail_body: appendText(d.mail_body ?? '', block.body) }));
                                    focusAfterMenu(() => body.current);
                                }}
                            >
                                <span className="grid min-w-0">
                                    <span>{block.name}</span>
                                    <span className="max-w-72 truncate text-xs text-muted">{block.body.split('\n')[0]}</span>
                                </span>
                            </MenuItem>
                        ))}
                    </Menu>
                }
                value={draft.mail_body ?? ''}
                rows={5}
                path="document.mail_body"
                placeholder={t('editor.mail_default')}
                hint={t('editor.mail_hint')}
                error={messages['document.mail_body'] ?? errorText(errors, 'mail_body')}
                onChange={(e) => update((d) => ({ ...d, mail_body: e.target.value }))}
            />
            {preview.data && (
                <div className="grid gap-1.5 rounded-lg bg-surface-2 px-4 py-3" data-testid="mail-preview">
                    <span className="text-xs font-medium text-muted">{t('editor.mail_rendered')}</span>
                    <b className="font-strong break-words">{preview.data.subject}</b>
                    <p className="text-sm break-words whitespace-pre-wrap">{preview.data.body}</p>
                </div>
            )}
        </section>
    );
}
