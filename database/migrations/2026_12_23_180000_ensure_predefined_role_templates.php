<?php

use App\Services\Rbac\RoleResolutionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions')) {
            return;
        }

        app(RoleResolutionService::class)->ensureAssignableSystemPresets();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Additive data migration only: preserve seeded role templates and any user assignments on rollback.
    }
};
