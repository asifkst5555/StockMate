<?php

namespace Tests\Unit;

use App\Exceptions\ImageProcessingException;
use App\Services\Media\ImageProcessingService;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ImageProcessingServiceTest extends TestCase
{
    private ImageProcessingService $service;

    /** @var array<int, string> */
    private array $tempArtifacts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ImageProcessingService();
    }

    protected function tearDown(): void
    {
        foreach ($this->tempArtifacts as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_converts_jpeg_to_square_500_webp_with_random_filename(): void
    {
        $src = $this->createSampleRaster('jpeg', 1200, 800);
        $result = $this->service->process($src, 'square');
        $this->tempArtifacts[] = $result->path;

        $this->assertSame('image/webp', $result->mimeType);
        $this->assertStringEndsWith('.webp', $result->randomFileName);
        $this->assertSame(500, $result->width);
        $this->assertSame(500, $result->height);
        $this->assertSame('square', $result->profile);
        $this->assertSame('gd', $result->driver);

        $info = getimagesize($result->path);
        $this->assertSame(500, $info[0]);
        $this->assertSame(500, $info[1]);
        $this->assertSame('image/webp', $info['mime']);
    }

    public function test_preserves_png_alpha_transparency_in_webp_output(): void
    {
        $path = sys_get_temp_dir() . '/stk_alpha_' . uniqid('', true) . '.png';
        $this->tempArtifacts[] = $path;

        $im = imagecreatetruecolor(600, 600);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        $transparent = imagecolorallocatealpha($im, 0, 0, 0, 127);
        imagefilledrectangle($im, 0, 0, 599, 599, $transparent);
        $solidRed = imagecolorallocatealpha($im, 220, 20, 60, 0);
        imagefilledrectangle($im, 200, 200, 400, 400, $solidRed);
        imagepng($im, $path);
        imagedestroy($im);

        $result = $this->service->process($path, 'square');
        $this->tempArtifacts[] = $result->path;

        $out = imagecreatefromwebp($result->path);
        $this->assertNotFalse($out);
        $cornerColor = imagecolorat($out, 5, 5);
        $cornerAlpha = ($cornerColor >> 24) & 0x7F;
        $centerColor = imagecolorat($out, 250, 250);
        $centerAlpha = ($centerColor >> 24) & 0x7F;
        imagedestroy($out);

        $this->assertGreaterThan(100, $cornerAlpha, 'Corner pixel should remain transparent.');
        $this->assertLessThan(10, $centerAlpha, 'Center pixel should remain opaque.');
    }

    public function test_normalizes_webp_input_and_supports_custom_focal_crop(): void
    {
        $src = $this->createSampleRaster('webp', 1000, 600);
        $result = $this->service->process($src, 'square', [
            'crop' => ['x' => 100, 'y' => 50, 'width' => 400, 'height' => 400],
        ]);
        $this->tempArtifacts[] = $result->path;

        $this->assertSame(500, $result->width);
        $this->assertSame(500, $result->height);
        $this->assertSame('image/webp', getimagesize($result->path)['mime']);
    }

    public function test_aspect_preserving_profile_resizes_to_max_500_without_upscaling(): void
    {
        $wide = $this->createSampleRaster('png', 1000, 500);
        $wideResult = $this->service->process($wide, 'aspect_preserving');
        $this->tempArtifacts[] = $wideResult->path;

        $this->assertSame(500, $wideResult->width);
        $this->assertSame(250, $wideResult->height);

        $small = $this->createSampleRaster('png', 320, 200);
        $smallResult = $this->service->process($small, 'aspect_preserving');
        $this->tempArtifacts[] = $smallResult->path;

        $this->assertSame(320, $smallResult->width);
        $this->assertSame(200, $smallResult->height);
    }

    public function test_corrects_exif_orientation_and_strips_exif_gps_metadata(): void
    {
        // Build a 400x200 landscape JPEG with EXIF Orientation=6 (90 CW -> portrait 200x400) + GPS marker
        $rawJpg = $this->createSampleRaster('jpeg', 400, 200);
        $jpgWithExif = $this->injectMinimalExifOrientation6AndGps($rawJpg);
        $this->tempArtifacts[] = $jpgWithExif;

        $result = $this->service->process($jpgWithExif, 'aspect_preserving');
        $this->tempArtifacts[] = $result->path;

        // After Orientation=6 correction, width=200 and height=400 (no upscale since <=500)
        $this->assertSame(200, $result->width);
        $this->assertSame(400, $result->height);

        $webpBytes = file_get_contents($result->path);
        $this->assertStringNotContainsString('Exif', $webpBytes);
        $this->assertStringNotContainsString('GPSLatitude', $webpBytes);
    }

    public function test_imagick_driver_request_fails_cleanly_when_unavailable_and_auto_falls_back_to_gd(): void
    {
        if (class_exists(\Imagick::class)) {
            $this->markTestSkipped('Imagick is installed in this environment.');
        }

        $src = $this->createSampleRaster('jpeg', 600, 600);
        $autoResult = $this->service->process($src, 'square');
        $this->tempArtifacts[] = $autoResult->path;
        $this->assertSame('gd', $autoResult->driver);

        $this->expectException(ImageProcessingException::class);
        $this->service->process($src, 'square', ['driver' => 'imagick']);
    }

    public function test_rejects_svg_and_corrupt_or_spoofed_files_and_cleans_temp_files(): void
    {
        $svgPath = sys_get_temp_dir() . '/stk_bad_' . uniqid('', true) . '.svg';
        file_put_contents($svgPath, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->tempArtifacts[] = $svgPath;

        $spoofPath = sys_get_temp_dir() . '/stk_spoof_' . uniqid('', true) . '.jpg';
        file_put_contents($spoofPath, '<?php echo "not an image"; ?>');
        $this->tempArtifacts[] = $spoofPath;

        $tmpDir = storage_path('app/tmp_images');
        $beforeFiles = is_dir($tmpDir) ? glob($tmpDir . '/stk_img_*') : [];

        try {
            $this->service->process($svgPath, 'square');
            $this->fail('Expected SVG to be rejected.');
        } catch (ImageProcessingException $e) {
            $this->assertStringContainsString('SVG', $e->getMessage());
        }

        try {
            $this->service->process(new UploadedFile($spoofPath, 'evil.jpg', 'image/jpeg', null, true), 'square');
            $this->fail('Expected spoofed PHP file to be rejected.');
        } catch (ImageProcessingException $e) {
            $this->assertStringContainsString('Unsupported image MIME type', $e->getMessage());
        }

        $afterFiles = is_dir($tmpDir) ? glob($tmpDir . '/stk_img_*') : [];
        $this->assertSame($beforeFiles, $afterFiles, 'No temp files should leak after failed processing.');
    }

    public function test_rejects_excessive_pixel_dimensions_before_decoding(): void
    {
        config()->set('image_processing.max_width', 300);
        config()->set('image_processing.max_height', 300);

        $big = $this->createSampleRaster('png', 500, 500);

        $this->expectException(ImageProcessingException::class);
        $this->expectExceptionMessage('exceed safe processing limits');
        $this->service->process($big, 'square');
    }

    private function createSampleRaster(string $format, int $width, int $height): string
    {
        $ext = $format === 'jpeg' ? 'jpg' : $format;
        $path = sys_get_temp_dir() . '/stk_src_' . uniqid('', true) . '.' . $ext;
        $this->tempArtifacts[] = $path;

        $im = imagecreatetruecolor($width, $height);
        $bg = imagecolorallocate($im, 35, 110, 180);
        imagefilledrectangle($im, 0, 0, $width - 1, $height - 1, $bg);

        match ($format) {
            'jpeg' => imagejpeg($im, $path, 90),
            'png' => imagepng($im, $path),
            'webp' => imagewebp($im, $path, 90),
        };
        imagedestroy($im);

        return $path;
    }

    private function injectMinimalExifOrientation6AndGps(string $jpegPath): string
    {
        $data = file_get_contents($jpegPath);
        // Build minimal APP1 Exif segment (little-endian TIFF) with IFD0 Orientation=6 and an ASCII GPS marker
        $tiffHeader = "II\x2A\x00\x08\x00\x00\x00";
        $ifdCount = pack('v', 2);
        // Tag 0x0112 (Orientation), type SHORT (3), count 1, value 6
        $entryOrientation = pack('vvVV', 0x0112, 3, 1, 6);
        // Tag 0x010E (ImageDescription) carrying "GPSLatitude" string at offset 38 (8 + 2 + 24 + 4)
        $gpsStr = "GPSLatitude=23.81\x00";
        $entryDesc = pack('vvVV', 0x010E, 2, strlen($gpsStr), 38);
        $nextIfd = pack('V', 0);
        $tiff = $tiffHeader . $ifdCount . $entryOrientation . $entryDesc . $nextIfd . $gpsStr;

        $app1Payload = "Exif\x00\x00" . $tiff;
        $app1Segment = "\xFF\xE1" . pack('n', strlen($app1Payload) + 2) . $app1Payload;

        // Insert right after SOI (\xFF\xD8)
        $out = "\xFF\xD8" . $app1Segment . substr($data, 2);
        $outPath = sys_get_temp_dir() . '/stk_exif_' . uniqid('', true) . '.jpg';
        file_put_contents($outPath, $out);
        return $outPath;
    }
}
