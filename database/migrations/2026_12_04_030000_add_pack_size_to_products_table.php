<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'pack_size')) {
                $table->decimal('pack_size', 12, 3)->nullable()->after('purchase_unit');
            }
            if (! Schema::hasColumn('products', 'pack_size_unit')) {
                $table->string('pack_size_unit', 32)->nullable()->after('pack_size');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $dropColumns = [];
            if (Schema::hasColumn('products', 'pack_size_unit')) {
                $dropColumns[] = 'pack_size_unit';
            }
            if (Schema::hasColumn('products', 'pack_size')) {
                $dropColumns[] = 'pack_size';
            }
            if (! empty($dropColumns)) {
                $table->dropColumn($dropColumns);
            }
        });
    }
};
