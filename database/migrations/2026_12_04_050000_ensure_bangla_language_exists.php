<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('languages')) {
            return;
        }

        $exists = DB::table('languages')->where('iso_code', 'bn')->exists();
        if (! $exists) {
            DB::table('languages')->insert([
                'name' => 'বাংলা (Bangla)',
                'iso_code' => 'bn',
                'is_default' => false,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Non-destructive rollback: keep language row if users selected it
    }
};
