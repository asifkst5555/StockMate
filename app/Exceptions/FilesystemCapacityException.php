<?php

namespace App\Exceptions;

use RuntimeException;

class FilesystemCapacityException extends RuntimeException
{
    protected array $diagnostics;

    public function __construct(string $message, array $diagnostics = [], int $code = 0, ?\Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->diagnostics = $diagnostics;
    }

    public function getDiagnostics(): array
    {
        return $this->diagnostics;
    }
}
