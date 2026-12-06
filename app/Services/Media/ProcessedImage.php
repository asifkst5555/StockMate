<?php

namespace App\Services\Media;

final class ProcessedImage
{
    public function __construct(
        public readonly string $path,
        public readonly string $randomFileName,
        public readonly string $originalFilename,
        public readonly string $mimeType,
        public readonly int $width,
        public readonly int $height,
        public readonly string $profile,
        public readonly string $driver,
    ) {
    }

    public function cleanup(): void
    {
        if (is_file($this->path)) {
            @unlink($this->path);
        }
    }
}
