<?php

namespace App\Services\Media;

use App\Exceptions\ImageProcessingException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Centralized raster image validation, normalization, cropping, resizing,
 * metadata stripping, and WebP conversion service.
 */
class ImageProcessingService
{
    public function resolveDriver(?string $forcedDriver = null): string
    {
        $configured = strtolower(trim((string) ($forcedDriver ?? config('image_processing.driver', 'auto'))));

        if ($configured === 'imagick') {
            if (! $this->imagickSupportsWebp()) {
                throw new ImageProcessingException('Imagick driver requested but Imagick WebP support is unavailable.');
            }
            return 'imagick';
        }

        if ($configured === 'gd') {
            if (! $this->gdSupportsWebp()) {
                throw new ImageProcessingException('GD driver requested but GD WebP support is unavailable.');
            }
            return 'gd';
        }

        if ($this->imagickSupportsWebp()) {
            return 'imagick';
        }

        if ($this->gdSupportsWebp()) {
            return 'gd';
        }

        if ($this->gdSupportsBasicRaster()) {
            return 'gd_raster';
        }

        throw new ImageProcessingException('No supported image processing driver with WebP encoding is available.');
    }

    public function resolveProfileForCollection(string $collectionName, ?string $explicitProfile = null): string
    {
        if ($explicitProfile !== null && $explicitProfile !== '') {
            return $explicitProfile;
        }

        $map = config('image_processing.collection_profiles', []);
        return $map[$collectionName] ?? 'aspect_preserving';
    }

    public function isRasterImageMime(string $mime): bool
    {
        return in_array(strtolower($mime), config('image_processing.allowed_mimes', []), true);
    }

    public function process(string|UploadedFile $source, string $profileName = 'square', array $options = []): ProcessedImage
    {
        $profile = config("image_processing.profiles.{$profileName}");
        if (! is_array($profile)) {
            throw new ImageProcessingException("Unknown image processing profile: {$profileName}");
        }

        $driver = $this->resolveDriver($options['driver'] ?? null);
        $sourcePath = $source instanceof UploadedFile ? $source->getRealPath() : $source;
        $originalFilename = $source instanceof UploadedFile
            ? ($source->getClientOriginalName() ?: 'upload')
            : basename((string) $source);

        if (! is_string($sourcePath) || $sourcePath === '' || ! is_file($sourcePath) || ! is_readable($sourcePath)) {
            throw new ImageProcessingException('Uploaded image file could not be read.');
        }

        if ($source instanceof UploadedFile && ! $source->isValid()) {
            throw new ImageProcessingException('Uploaded image failed upload integrity check.');
        }

        $maxBytes = (int) config('image_processing.max_file_size_bytes', 10 * 1024 * 1024);
        $fileSize = @filesize($sourcePath);
        if ($fileSize === false || $fileSize <= 0 || $fileSize > $maxBytes) {
            throw new ImageProcessingException('Image file size is invalid or exceeds the allowed limit.');
        }

        $detectedMime = $this->detectRealMime($sourcePath);
        if ($detectedMime === 'image/svg+xml' || str_contains($detectedMime, 'svg')) {
            throw new ImageProcessingException('SVG images are not permitted in the raster image pipeline.');
        }
        if (! $this->isRasterImageMime($detectedMime)) {
            throw new ImageProcessingException("Unsupported image MIME type: {$detectedMime}");
        }

        if (in_array($detectedMime, ['image/heic', 'image/heif'], true) && ! $this->driverSupportsHeic($driver)) {
            throw new ImageProcessingException('HEIC/HEIF images are not supported by the active image driver.');
        }

        $this->assertSafeDimensions($sourcePath, $detectedMime, $driver);

        $quality = max(1, min(100, (int) ($options['quality'] ?? config('image_processing.webp_quality', 82))));
        $targetExt = $driver === 'gd_raster' ? 'png' : 'webp';
        $targetMime = $driver === 'gd_raster' ? 'image/png' : 'image/webp';
        $tempOut = $this->createTempPath($targetExt);

        try {
            if ($driver === 'imagick') {
                [$outW, $outH] = $this->processWithImagick($sourcePath, $tempOut, $profile, $quality, $options);
            } else {
                [$outW, $outH] = $this->processWithGd($sourcePath, $detectedMime, $tempOut, $profile, $quality, $options, $targetExt);
            }

            if (! is_file($tempOut) || @filesize($tempOut) === 0) {
                throw new ImageProcessingException('Processed output image file was empty or missing.');
            }

            $outMime = $this->detectRealMime($tempOut);
            if ($outMime !== $targetMime) {
                throw new ImageProcessingException("Unexpected output MIME type after conversion: {$outMime}");
            }

            return new ProcessedImage(
                path: $tempOut,
                randomFileName: strtolower((string) Str::ulid()) . '.' . $targetExt,
                originalFilename: $originalFilename,
                mimeType: $targetMime,
                width: $outW,
                height: $outH,
                profile: $profileName,
                driver: $driver,
            );
        } catch (\Throwable $e) {
            if (is_file($tempOut)) {
                @unlink($tempOut);
            }
            if ($e instanceof ImageProcessingException) {
                throw $e;
            }
            throw new ImageProcessingException('Image processing failed: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Process an uploaded/local image and attach it to a Spatie MediaLibrary collection.
     * Old media is only removed after the new WebP media record is successfully stored.
     */
    public function attachToMediaCollection(
        HasMedia $model,
        string|UploadedFile $source,
        string $collectionName,
        ?string $diskName = null,
        ?string $profileName = null,
        bool $replaceExisting = false,
        array $options = []
    ): Media {
        $resolvedProfile = $this->resolveProfileForCollection($collectionName, $profileName);
        $resolvedDisk = $diskName ?: config('app.media_disc', 'public');
        if ($replaceExisting) {
            $model->unsetRelation('media');
        }
        $previousMediaIds = $replaceExisting
            ? $model->getMedia($collectionName)->pluck('id')->all()
            : [];

        $processed = $this->process($source, $resolvedProfile, $options);

        try {
            /** @var Media $media */
            $media = $model->addMedia($processed->path)
                ->usingFileName($processed->randomFileName)
                ->withCustomProperties([
                    'original_filename' => $processed->originalFilename,
                    'processed_profile' => $processed->profile,
                    'processing_driver' => $processed->driver,
                    'width' => $processed->width,
                    'height' => $processed->height,
                ])
                ->toMediaCollection($collectionName, $resolvedDisk);

            if ($replaceExisting && ! empty($previousMediaIds)) {
                $model->unsetRelation('media');
                $model->getMedia($collectionName)
                    ->whereIn('id', $previousMediaIds)
                    ->each(static fn (Media $old) => $old->delete());
            }

            return $media;
        } finally {
            $processed->cleanup();
        }
    }

    private function imagickSupportsWebp(): bool
    {
        if (! class_exists(\Imagick::class)) {
            return false;
        }
        try {
            $formats = (new \Imagick())->queryFormats('WEBP');
            return in_array('WEBP', $formats, true);
        } catch (\Throwable) {
            return false;
        }
    }

    private function gdSupportsWebp(): bool
    {
        if (! function_exists('gd_info') || ! function_exists('imagewebp')) {
            return false;
        }
        $info = gd_info();
        return ! empty($info['WebP Support']);
    }

    private function gdSupportsBasicRaster(): bool
    {
        return function_exists('imagecreatetruecolor')
            && function_exists('imagepng')
            && function_exists('getimagesize');
    }

    private function driverSupportsHeic(string $driver): bool
    {
        if ($driver !== 'imagick' || ! class_exists(\Imagick::class)) {
            return false;
        }
        try {
            $im = new \Imagick();
            return in_array('HEIC', $im->queryFormats('HEIC'), true)
                || in_array('HEIF', $im->queryFormats('HEIF'), true);
        } catch (\Throwable) {
            return false;
        }
    }

    private function detectRealMime(string $path): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        if ($finfo === false) {
            throw new ImageProcessingException('Unable to initialize MIME inspector.');
        }
        $mime = finfo_file($finfo, $path);
        finfo_close($finfo);

        return is_string($mime) ? strtolower($mime) : 'application/octet-stream';
    }

    private function assertSafeDimensions(string $path, string $mime, string $driver): void
    {
        $width = 0;
        $height = 0;

        if ($driver === 'imagick' && class_exists(\Imagick::class)) {
            try {
                $im = new \Imagick();
                $im->pingImage($path);
                $width = $im->getImageWidth();
                $height = $im->getImageHeight();
                $im->clear();
                $im->destroy();
            } catch (\Throwable $e) {
                throw new ImageProcessingException('Corrupt or unreadable image header: ' . $e->getMessage(), 0, $e);
            }
        } else {
            $size = @getimagesize($path);
            if ($size === false || empty($size[0]) || empty($size[1])) {
                throw new ImageProcessingException("Corrupt or unreadable {$mime} image dimensions.");
            }
            $width = (int) $size[0];
            $height = (int) $size[1];
        }

        $maxW = (int) config('image_processing.max_width', 8000);
        $maxH = (int) config('image_processing.max_height', 8000);
        $maxPixels = (int) config('image_processing.max_pixels', 40_000_000);

        if ($width <= 0 || $height <= 0 || $width > $maxW || $height > $maxH || ($width * $height) > $maxPixels) {
            throw new ImageProcessingException(
                "Image dimensions ({$width}x{$height}) exceed safe processing limits."
            );
        }
    }

    private function createTempPath(string $ext = 'webp'): string
    {
        $dir = storage_path('app/tmp_images');
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            $dir = sys_get_temp_dir();
        }
        $base = tempnam($dir, 'stk_img_');
        if ($base === false) {
            throw new ImageProcessingException('Unable to allocate temporary file for image processing.');
        }
        $outPath = $base . '.' . ltrim($ext, '.');
        @unlink($base);
        return $outPath;
    }

    private function processWithGd(
        string $sourcePath,
        string $mime,
        string $outPath,
        array $profile,
        int $quality,
        array $options,
        string $targetExt = 'webp'
    ): array {
        $img = $this->createGdResource($sourcePath, $mime);
        if (! $img) {
            throw new ImageProcessingException("Failed to decode {$mime} image with GD.");
        }

        try {
            if ($mime === 'image/jpeg') {
                $img = $this->applyGdExifOrientation($img, $sourcePath);
            }

            if (! imageistruecolor($img)) {
                imagepalettetotruecolor($img);
            }
            imagealphablending($img, false);
            imagesavealpha($img, true);

            $rotate = (float) ($options['rotate'] ?? 0);
            if (abs($rotate) > 0.001) {
                $transparent = imagecolorallocatealpha($img, 0, 0, 0, 127);
                $rotated = imagerotate($img, -$rotate, $transparent);
                if ($rotated !== false) {
                    imagedestroy($img);
                    $img = $rotated;
                    imagealphablending($img, false);
                    imagesavealpha($img, true);
                }
            }

            $srcW = imagesx($img);
            $srcH = imagesy($img);

            [$cropX, $cropY, $cropW, $cropH, $dstW, $dstH] = $this->computeGeometry(
                $srcW,
                $srcH,
                $profile,
                $options['crop'] ?? null
            );

            $dst = imagecreatetruecolor($dstW, $dstH);
            if ($dst === false) {
                throw new ImageProcessingException('Failed to allocate GD destination canvas.');
            }

            try {
                imagealphablending($dst, false);
                imagesavealpha($dst, true);
                $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
                imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $transparent);

                if (! imagecopyresampled($dst, $img, 0, 0, $cropX, $cropY, $dstW, $dstH, $cropW, $cropH)) {
                    throw new ImageProcessingException('GD image resampling failed.');
                }

                if ($targetExt === 'png') {
                    if (! imagepng($dst, $outPath, 6)) {
                        throw new ImageProcessingException('GD PNG encoding failed.');
                    }
                } else {
                    if (! imagewebp($dst, $outPath, $quality)) {
                        throw new ImageProcessingException('GD WebP encoding failed.');
                    }
                }

                return [$dstW, $dstH];
            } finally {
                imagedestroy($dst);
            }
        } finally {
            imagedestroy($img);
        }
    }

    private function createGdResource(string $path, string $mime)
    {
        return match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png' => @imagecreatefrompng($path),
            'image/webp' => @imagecreatefromwebp($path),
            'image/bmp', 'image/x-ms-bmp' => function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($path) : false,
            default => false,
        };
    }

    private function applyGdExifOrientation($img, string $sourcePath)
    {
        if (! function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data($sourcePath);
        $orientation = (int) ($exif['Orientation'] ?? 1);

        $rotateAndReplace = static function ($resource, float $angle) {
            $rotated = imagerotate($resource, $angle, 0);
            if ($rotated !== false) {
                imagedestroy($resource);
                return $rotated;
            }
            return $resource;
        };

        return match ($orientation) {
            2 => (function () use ($img) { imageflip($img, IMG_FLIP_HORIZONTAL); return $img; })(),
            3 => $rotateAndReplace($img, 180),
            4 => (function () use ($img) { imageflip($img, IMG_FLIP_VERTICAL); return $img; })(),
            5 => (function () use ($img, $rotateAndReplace) { $r = $rotateAndReplace($img, 270); imageflip($r, IMG_FLIP_HORIZONTAL); return $r; })(),
            6 => $rotateAndReplace($img, 270),
            7 => (function () use ($img, $rotateAndReplace) { $r = $rotateAndReplace($img, 90); imageflip($r, IMG_FLIP_HORIZONTAL); return $r; })(),
            8 => $rotateAndReplace($img, 90),
            default => $img,
        };
    }

    private function processWithImagick(
        string $sourcePath,
        string $outPath,
        array $profile,
        int $quality,
        array $options
    ): array {
        $im = new \Imagick();
        try {
            $im->readImage($sourcePath);
            if ($im->getNumberImages() > 1) {
                $im = $im->coalesceImages();
                $im->setIteratorIndex(0);
            }
            $im->autoOrient();

            $rotate = (float) ($options['rotate'] ?? 0);
            if (abs($rotate) > 0.001) {
                $im->rotateImage(new \ImagickPixel('transparent'), $rotate);
                $im->setImagePage(0, 0, 0, 0);
            }

            $srcW = $im->getImageWidth();
            $srcH = $im->getImageHeight();

            [$cropX, $cropY, $cropW, $cropH, $dstW, $dstH] = $this->computeGeometry(
                $srcW,
                $srcH,
                $profile,
                $options['crop'] ?? null
            );

            if ($cropX > 0 || $cropY > 0 || $cropW !== $srcW || $cropH !== $srcH) {
                $im->cropImage($cropW, $cropH, $cropX, $cropY);
                $im->setImagePage(0, 0, 0, 0);
            }

            if ($dstW !== $cropW || $dstH !== $cropH) {
                $im->resizeImage($dstW, $dstH, \Imagick::FILTER_LANCZOS, 1.0);
            }

            $im->stripImage();
            $im->setImageFormat('webp');
            $im->setImageCompressionQuality($quality);
            $im->setOption('webp:method', '4');
            $im->writeImage($outPath);

            return [$dstW, $dstH];
        } finally {
            $im->clear();
            $im->destroy();
        }
    }

    /**
     * Compute [cropX, cropY, cropW, cropH, dstW, dstH] for square or aspect_preserving profiles.
     */
    private function computeGeometry(int $srcW, int $srcH, array $profile, ?array $crop): array
    {
        $cropX = 0;
        $cropY = 0;
        $cropW = $srcW;
        $cropH = $srcH;

        if (is_array($crop) && isset($crop['width'], $crop['height']) && (int) $crop['width'] > 0 && (int) $crop['height'] > 0) {
            $cropX = max(0, min($srcW - 1, (int) round((float) ($crop['x'] ?? 0))));
            $cropY = max(0, min($srcH - 1, (int) round((float) ($crop['y'] ?? 0))));
            $cropW = max(1, min($srcW - $cropX, (int) round((float) $crop['width'])));
            $cropH = max(1, min($srcH - $cropY, (int) round((float) $crop['height'])));
        }

        if (($profile['mode'] ?? 'square') === 'square') {
            $targetW = (int) ($profile['width'] ?? 500);
            $targetH = (int) ($profile['height'] ?? 500);

            if (! is_array($crop)) {
                $side = min($srcW, $srcH);
                $cropX = (int) floor(($srcW - $side) / 2);
                $cropY = (int) floor(($srcH - $side) / 2);
                $cropW = $side;
                $cropH = $side;
            }

            return [$cropX, $cropY, $cropW, $cropH, $targetW, $targetH];
        }

        // aspect_preserving: max 500px longest side, never upscale smaller images
        $maxW = (int) ($profile['max_width'] ?? 500);
        $maxH = (int) ($profile['max_height'] ?? 500);
        $allowUpscale = (bool) ($profile['upscale'] ?? false);

        $scale = min($maxW / $cropW, $maxH / $cropH);
        if (! $allowUpscale) {
            $scale = min(1.0, $scale);
        }

        $dstW = max(1, (int) round($cropW * $scale));
        $dstH = max(1, (int) round($cropH * $scale));

        return [$cropX, $cropY, $cropW, $cropH, $dstW, $dstH];
    }
}
