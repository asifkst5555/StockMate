<?php

use App\Models\SadminSetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     * Seeds the global email_verification setting into sadmin_settings.
     */
    public function up(): void
    {
        if (Schema::hasTable('sadmin_settings')) {
            SadminSetting::firstOrCreate(
                ['key' => 'email_verification'],
                ['value' => 'true']
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('sadmin_settings')) {
            SadminSetting::where('key', 'email_verification')->delete();
        }
    }
};
