<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DotenvEditorDisabledTest extends TestCase
{
    public function test_dotenv_editor_is_disabled_and_admin_env_routes_are_not_registered(): void
    {
        $this->assertFalse((bool) config('dotenveditor.activated'));
        $this->assertFalse(Route::has('admin.env.index'));
        $this->assertFalse(Route::has('admin.env.update'));
        $this->assertFalse(Route::has('admin.env.download'));

        $adminEnvRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'admin/env'));

        $this->assertCount(0, $adminEnvRoutes);
        $this->get('/admin/env')->assertNotFound();
    }
}
