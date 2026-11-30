<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The mail log (OPBI-3, spec 4): every mail openbill sends (documents, test mails). Immutable like
 * document_snapshots, on the database level too (query-builder writes can't bypass App\Models\SentMail):
 *
 * - never deleted;
 * - the content (kind, document, sender, recipients, subject, text, attachments, actor, retry_of_id) never changes;
 * - only the job sets status, attempts, error, message_id, server_response, eml_*, sent_at, and only while the row is
 *   queued: a sent or failed row does not change at all.
 *
 * @openbill_unlock = 1 switches the triggers off (DemoSeeder::wipe()).
 */
return new class extends Migration
{
    private const CONTENT = ['id', 'kind', 'document_id', 'from', 'from_name', 'to', 'bcc', 'reply_to', 'subject', 'body', 'attachments', 'retry_of_id', 'actor_type', 'actor_id', 'user_id', 'created_at'];

    public function up(): void
    {
        Schema::create('mails', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('kind', 16);
            // no action: finalized documents are never deleted
            $table->foreignUlid('document_id')->nullable()->constrained();
            $table->string('status', 16);
            $table->string('from');
            $table->string('from_name')->default('');
            $table->json('to');
            $table->json('bcc');
            $table->string('reply_to');
            $table->string('subject', 255);
            $table->text('body');
            $table->json('attachments');
            $table->json('attempts');
            $table->string('error', 500)->nullable();
            $table->string('message_id')->nullable();
            $table->string('server_response', 500)->nullable();
            $table->string('eml_path')->nullable();
            $table->string('eml_sha256', 64)->nullable();
            $table->foreignUlid('retry_of_id')->nullable()->constrained('mails');
            $table->string('actor_type', 16);
            $table->string('actor_id', 64)->nullable();
            // no foreign key: the log keeps the id after the user or token is gone (like document_events)
            $table->ulid('user_id')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['document_id', 'created_at']);
            $table->index(['status', 'created_at']);
            $table->index('created_at');
        });

        $content = implode(' OR ', array_map(fn (string $c): string => "NOT (NEW.`{$c}` <=> OLD.`{$c}`)", self::CONTENT));
        $this->trigger('mails_lock_update', 'BEFORE UPDATE ON mails', "
            IF {$content} OR OLD.status <> 'queued' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'openbill: mails are immutable';
            END IF;
        ");
        $this->trigger('mails_lock_delete', 'BEFORE DELETE ON mails', "
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'openbill: mails are immutable';
        ");
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS mails_lock_update');
        DB::unprepared('DROP TRIGGER IF EXISTS mails_lock_delete');
        Schema::dropIfExists('mails');
    }

    private function trigger(string $name, string $timing, string $body): void
    {
        DB::unprepared("DROP TRIGGER IF EXISTS {$name}");
        DB::unprepared("CREATE TRIGGER {$name} {$timing} FOR EACH ROW
            BEGIN
                IF NOT (COALESCE(@openbill_unlock, 0) = 1) THEN
                    {$body}
                END IF;
            END");
    }
};
