<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use Tests\TestCase;

class PublicPathConfigurationTest extends TestCase
{
    public function test_configured_app_public_path_overrides_public_path_even_when_env_is_cached(): void
    {
        $original = $this->app->publicPath();
        $tmpDir = sys_get_temp_dir() . '/stockmate_pub_' . uniqid();
        mkdir($tmpDir, 0755, true);

        try {
            config()->set('app.public_path', $tmpDir);
            (new AppServiceProvider($this->app))->register();

            $this->assertSame(rtrim($tmpDir, DIRECTORY_SEPARATOR), $this->app->publicPath());
        } finally {
            $this->app->usePublicPath($original);
            rmdir($tmpDir);
        }
    }

    public function test_missing_or_empty_public_path_keeps_default_public_path(): void
    {
        $original = $this->app->publicPath();

        config()->set('app.public_path', '/nonexistent/path/that/does/not/exist');
        (new AppServiceProvider($this->app))->register();

        $this->assertSame($original, $this->app->publicPath());
    }
}
