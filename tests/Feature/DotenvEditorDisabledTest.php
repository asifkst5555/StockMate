<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DotenvEditorDisabledTest extends TestCase
{
    public function test_dotenv_editor_is_disabled_and_admin_env_routes_are_not_registered(): void
    {
        $this->assertFalse((bool) config('dotenveditor.activated'));

        $adminEnvRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($route) => str_starts_with(ltrim($route->uri(), '/'), 'admin/env')
                || str_contains($route->getActionName(), 'Brotzka\\DotenvEditor'));

        $this->assertCount(0, $adminEnvRoutes);

        $adminEnvNamedRoutes = collect(Route::getRoutes()->getRoutesByName())
            ->keys()
            ->filter(fn ($name) => str_starts_with((string) $name, 'admin.env.'));

        $this->assertCount(0, $adminEnvNamedRoutes);

        // /admin/* falls through to the SPA catch-all route in routes/web.php, never EnvController
        $matchedRoute = Route::getRoutes()->match(Request::create('/admin/env', 'GET'));
        $this->assertSame('admin/{any?}', $matchedRoute->uri());
        $this->assertStringNotContainsString('DotenvEditor', $matchedRoute->getActionName());
    }
}
