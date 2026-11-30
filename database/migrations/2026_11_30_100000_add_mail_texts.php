<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mail texts (OPBI-3, spec 4): subject and text per document (locked once finalized, so documents_lock_update is
 * re-created with the new columns – SchemaTest), the defaults per document type (subject + text block of kind mail)
 * and the reply-to address of the organization ('' = its email).
 */
return new class extends Migration
{
    private const DOCUMENT_MUTABLE = ['status', 'paid_at', 'cancelled_by_id', 'updated_at'];

    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('mail_subject', 255)->nullable();
            $table->text('mail_body')->nullable();
        });
        Schema::table('document_types', function (Blueprint $table) {
            $table->string('mail_subject', 255)->nullable();
            $table->foreignUlid('default_mail_block_id')->nullable()->constrained('text_blocks')->nullOnDelete();
        });
        Schema::table('organization', function (Blueprint $table) {
            $table->string('mail_reply_to')->default('');
        });
        $this->recreateTrigger();
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS documents_lock_update');
        Schema::table('organization', fn (Blueprint $table) => $table->dropColumn('mail_reply_to'));
        Schema::table('document_types', function (Blueprint $table) {
            $table->dropForeign(['default_mail_block_id']);
            $table->dropColumn(['mail_subject', 'default_mail_block_id']);
        });
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn(['mail_subject', 'mail_body']));
        $this->recreateTrigger();
    }

    private function recreateTrigger(): void
    {
        $locked = array_values(array_diff(Schema::getColumnListing('documents'), self::DOCUMENT_MUTABLE));
        $changed = implode(' OR ', array_map(fn (string $c): string => "NOT (NEW.`{$c}` <=> OLD.`{$c}`)", $locked));

        DB::unprepared('DROP TRIGGER IF EXISTS documents_lock_update');
        DB::unprepared("CREATE TRIGGER documents_lock_update BEFORE UPDATE ON documents FOR EACH ROW
            BEGIN
                IF NOT (COALESCE(@openbill_unlock, 0) = 1) THEN
                    IF OLD.finalized_at IS NOT NULL AND ({$changed} OR NEW.status = 'draft') THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'openbill: finalized document is locked';
                    END IF;
                END IF;
            END");
    }
};
