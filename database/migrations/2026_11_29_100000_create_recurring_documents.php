<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Recurring documents (OPBI-1, spec 4): plans in recurring_documents, the template is a hidden document
 * (documents.is_template, global scope ExcludeTemplates). Generated drafts point to their plan and period;
 * the unique key keeps one draft per period. Plans are only soft-deleted, so documents.recurring_document_id
 * has no nullOnDelete (it would change finalized documents). documents_lock_update is re-created (SchemaTest).
 */
return new class extends Migration
{
    private const DOCUMENT_MUTABLE = ['status', 'paid_at', 'cancelled_by_id', 'updated_at'];

    public function up(): void
    {
        Schema::create('recurring_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('template_document_id')->nullable()->unique()->constrained('documents')->nullOnDelete();
            $table->string('name', 200);
            $table->unsignedTinyInteger('interval_months');
            $table->string('timing', 16);
            $table->date('start_on');
            $table->date('end_on')->nullable();
            $table->date('next_run_on')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->text('last_error')->nullable();
            $table->foreignUlid('created_by')->nullable()->constrained('users');
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->boolean('is_template')->default(false)->index();
            $table->foreignUlid('recurring_document_id')->nullable()->constrained('recurring_documents');
            $table->date('recurring_period_start')->nullable();
            $table->unique(['recurring_document_id', 'recurring_period_start']);
        });
        $this->recreateTrigger();
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS documents_lock_update');
        Schema::table('documents', function (Blueprint $table) {
            $table->dropForeign(['recurring_document_id']);
            $table->dropUnique(['recurring_document_id', 'recurring_period_start']);
            $table->dropIndex(['is_template']);
            $table->dropColumn(['is_template', 'recurring_document_id', 'recurring_period_start']);
        });
        Schema::dropIfExists('recurring_documents');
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
