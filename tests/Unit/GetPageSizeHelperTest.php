<?php

namespace Tests\Unit;

use Illuminate\Http\Request;
use Tests\TestCase;

class GetPageSizeHelperTest extends TestCase
{
    public function test_returns_default_when_page_size_is_missing(): void
    {
        $request = Request::create('/api/products', 'GET');

        $this->assertSame(10, getPageSize($request));
    }

    public function test_returns_valid_normal_page_size(): void
    {
        $request = Request::create('/api/products', 'GET', ['page' => ['size' => 25]]);

        $this->assertSame(25, getPageSize($request));
    }

    public function test_accepts_minimum_and_maximum_boundaries(): void
    {
        $minRequest = Request::create('/api/products', 'GET', ['page' => ['size' => 1]]);
        $maxRequest = Request::create('/api/products', 'GET', ['page' => ['size' => 100]]);

        $this->assertSame(1, getPageSize($minRequest));
        $this->assertSame(100, getPageSize($maxRequest));
    }

    public function test_clamps_values_above_maximum(): void
    {
        $slightlyOver = Request::create('/api/products', 'GET', ['page' => ['size' => 101]]);
        $huge = Request::create('/api/products', 'GET', ['page' => ['size' => 100000]]);

        $this->assertSame(100, getPageSize($slightlyOver));
        $this->assertSame(100, getPageSize($huge));
    }

    public function test_falls_back_to_default_for_zero_and_negative_values(): void
    {
        foreach ([0, '0', -1, '-25'] as $value) {
            $request = Request::create('/api/products', 'GET', ['page' => ['size' => $value]]);
            $this->assertSame(10, getPageSize($request));
        }
    }

    public function test_falls_back_to_default_for_malformed_inputs(): void
    {
        foreach (['abc', '10.5', '', ['nested'], true, false] as $value) {
            $request = Request::create('/api/products', 'GET', ['page' => ['size' => $value]]);
            $this->assertSame(10, getPageSize($request));
        }
    }

    public function test_accepts_string_numeric_inputs_within_bounds(): void
    {
        $fifty = Request::create('/api/products', 'GET', ['page' => ['size' => '50']]);
        $one = Request::create('/api/products', 'GET', ['page' => ['size' => '1']]);
        $hundred = Request::create('/api/products', 'GET', ['page' => ['size' => '100']]);
        $over = Request::create('/api/products', 'GET', ['page' => ['size' => '500']]);

        $this->assertSame(50, getPageSize($fifty));
        $this->assertSame(1, getPageSize($one));
        $this->assertSame(100, getPageSize($hundred));
        $this->assertSame(100, getPageSize($over));
    }
}
