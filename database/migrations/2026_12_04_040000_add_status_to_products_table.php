<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('pack_size_unit');
            }
            if (! Schema::hasColumn('products', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $dropColumns = [];
            if (Schema::hasColumn('products', 'archived_at')) {
                $dropColumns[] = 'archived_at';
            }
            if (Schema::hasColumn('products', 'is_active')) {
                $dropColumns[] = 'is_active';
            }
            if (! empty($dropColumns)) {
                $table->dropColumn($dropColumns);
            }
        });
    }
};
