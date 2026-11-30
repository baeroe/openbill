<?php

namespace App\Exceptions;

use App\Enums\DocumentStatus;
use App\Enums\DocumentType;
use App\Support\Text;

/** The action contradicts the document lifecycle (409). $reason is stable for API/MCP clients. */
final class ActionNotAllowedException extends DomainActionException
{
    private function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function statusTransition(DocumentStatus $from, DocumentStatus $to): self
    {
        return new self('status_transition', Text::t('errors.status_transition', ['from' => $from->value, 'to' => $to->value]));
    }

    public static function conversion(DocumentType $from, DocumentType $to): self
    {
        return new self('conversion', Text::t('errors.conversion', ['from' => $from->value, 'to' => $to->value]));
    }

    /** Only quotes, confirmations, invoices and cancellations are mailed, never text documents. */
    public static function documentTypeNotSendable(): self
    {
        return new self('document_type_not_sendable', Text::t('errors.document_type_not_sendable'));
    }

    public static function documentNotFinalized(): self
    {
        return new self('document_not_finalized', Text::t('errors.document_not_finalized'));
    }

    /** MAIL_MAILER is log/array, smtp without host, or MAIL_FROM_ADDRESS is empty (App\Support\MailSettings). */
    public static function mailNotConfigured(): self
    {
        return new self('mail_not_configured', Text::t('errors.mail_not_configured'));
    }

    /** Neither organization.mail_reply_to nor organization.email is set. */
    public static function mailReplyToMissing(): self
    {
        return new self('mail_reply_to_missing', Text::t('errors.mail_reply_to_missing'));
    }

    /** The mail has no stored .eml (not sent, or storing it failed after the server accepted the mail). */
    public static function noEml(): self
    {
        return new self('no_eml', Text::t('errors.no_eml'));
    }

    /** "Send again" only for a failed document mail. */
    public static function mailNotFailed(): self
    {
        return new self('mail_not_failed', Text::t('errors.mail_not_failed'));
    }

    /** At least one active owner must stay (role change or disabling). */
    public static function lastOwner(): self
    {
        return new self('last_owner', Text::t('errors.last_owner'));
    }

    public static function cannotDisableSelf(): self
    {
        return new self('cannot_disable_self', Text::t('errors.cannot_disable_self'));
    }

    /** Disabled accounts get no API token. */
    public static function userDisabled(): self
    {
        return new self('user_disabled', Text::t('errors.user_disabled'));
    }

    /** Templates of recurring documents are deleted with their plan. */
    public static function templateDeleteViaPlan(): self
    {
        return new self('template_delete_via_plan', Text::t('errors.template_delete_via_plan'));
    }

    /** start_on, interval_months and timing are fixed once the plan has generated a draft. */
    public static function recurringScheduleLocked(): self
    {
        return new self('recurring_schedule_locked', Text::t('errors.recurring_schedule_locked'));
    }

    /** "Generate now" on a paused or ended plan. */
    public static function recurringInactive(): self
    {
        return new self('recurring_inactive', Text::t('errors.recurring_inactive'));
    }

    /** Cancellations only come from an invoice, never from a recurring plan. */
    public static function recurringCancellation(): self
    {
        return new self('recurring_cancellation', Text::t('errors.recurring_cancellation'));
    }

    public static function duplicateCancellation(): self
    {
        return new self('duplicate_cancellation', Text::t('errors.duplicate_cancellation'));
    }

    public static function cancellationNeedsInvoice(): self
    {
        return new self('cancellation_needs_invoice', Text::t('errors.cancellation_needs_invoice'));
    }

    public static function cancellationSource(): self
    {
        return new self('cancellation_source', Text::t('errors.cancellation_source'));
    }

    /** No archived e-invoice XML: not finalized, or not an EN 16931 invoice/cancellation. */
    public static function noEInvoice(): self
    {
        return new self('no_e_invoice', Text::t('errors.no_e_invoice'));
    }

    /** A cancellation always belongs to the customer of its invoice. */
    public static function cancellationCustomer(): self
    {
        return new self('cancellation_customer', Text::t('errors.cancellation_customer'));
    }

    public static function customerHasFinalizedDocuments(): self
    {
        return new self('customer_has_finalized_documents', Text::t('errors.customer_has_finalized_documents'));
    }

    /** Built-in templates are read-only (change a copy instead). */
    public static function templateBuiltIn(): self
    {
        return new self('template_built_in', Text::t('errors.template_built_in'));
    }

    /** Documents still point at the template (finalized ones keep a copy in their snapshot). */
    public static function templateInUse(): self
    {
        return new self('template_in_use', Text::t('errors.template_in_use'));
    }

    public function reason(): string
    {
        return $this->reason;
    }

    public function status(): int
    {
        return 409;
    }
}
