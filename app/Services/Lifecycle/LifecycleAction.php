<?php

namespace App\Services\Lifecycle;

final class LifecycleAction
{
    public const HARD_DELETE = 'delete';
    public const ARCHIVE = 'archive';
    public const RESTORE = 'restore';
    public const VOID = 'void';
    public const REVERSE = 'reverse';
    public const CORRECT = 'correct';

    public const ALL = [
        self::HARD_DELETE,
        self::ARCHIVE,
        self::RESTORE,
        self::VOID,
        self::REVERSE,
        self::CORRECT,
    ];
}
