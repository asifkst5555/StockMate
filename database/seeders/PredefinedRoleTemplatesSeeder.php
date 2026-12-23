<?php

namespace Database\Seeders;

use App\Services\Rbac\RoleResolutionService;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

class PredefinedRoleTemplatesSeeder extends Seeder
{
    /**
     * Idempotently ensure the five standard Store-level predefined role templates
     * exist with their canonical permissions without touching custom roles or users.
     */
    public function run(): void
    {
        app(RoleResolutionService::class)->ensureAssignableSystemPresets();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
