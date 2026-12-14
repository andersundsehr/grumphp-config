<?php

declare(strict_types=1);

namespace PLUS\GrumPHPConfig\GrumPHP;

use GrumPHP\Extension\ExtensionInterface;
use Iterator;

/**
 * Replaces the task "phplint" of GrumPHP by PhpLintTask (same name and options).
 */
final class ExtensionLoader implements ExtensionInterface
{
    public function imports(): Iterator
    {
        yield __DIR__ . '/Services.yaml';
    }
}
