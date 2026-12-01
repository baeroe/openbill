<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New installations write invoices and cancellations as e-invoices (EN 16931) by default.
 * The base data migration already shipped with `basic`, so this only switches an instance
 * that has no document yet and still has `basic`; existing installations keep their profile.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('documents')->exists()) {
            return;
        }

        DB::table('document_types')
            ->whereIn('type', ['invoice', 'cancellation'])
            ->where('profile', 'basic')
            ->update(['profile' => 'en16931', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // nothing to undo: the profile is a setting the instance may have changed since
    }
};
