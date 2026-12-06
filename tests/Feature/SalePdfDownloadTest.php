<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Phase 5H.1 — PDF Logo & Sale PDF Download Safety Tests
 */
class SalePdfDownloadTest extends TestCase
{
    public function test_encode_store_logo_data_url_handles_missing_local_file_and_localhost_url_safely(): void
    {
        // Missing local file must NOT throw or hang on HTTP self-fetch
        $missing = encodeStoreLogoDataUrl('http://localhost:8000/images/nonexistent-logo-5h1.png');
        $this->assertSame('', $missing);

        // Existing data URL must pass through unchanged
        $dataUrl = 'data:image/png;base64,iVBORw0KGgo=';
        $this->assertSame($dataUrl, encodeStoreLogoDataUrl($dataUrl));
    }

    public function test_encode_store_logo_data_url_encodes_existing_local_public_asset_without_http(): void
    {
        $publicImages = glob(public_path('images/*.{png,jpg,jpeg}'), GLOB_BRACE);
        if (empty($publicImages)) {
            $publicImages = glob(public_path('images/**/*.{png,jpg,jpeg}'), GLOB_BRACE);
        }

        if (empty($publicImages)) {
            $this->assertSame('', encodeStoreLogoDataUrl('http://localhost:8000/images/missing.png'));
            return;
        }

        $firstFile = $publicImages[0];
        $rel = ltrim(str_replace(public_path(), '', $firstFile), '/');
        $encoded = encodeStoreLogoDataUrl('http://localhost:8000/' . $rel);

        $this->assertStringStartsWith('data:image/', $encoded);
    }
}
