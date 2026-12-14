<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

use Rector\CodeQuality\Rector\ClassConstFetch\VariableConstFetchToClassConstFetchRector;
use Rector\CodingStyle\Rector\ArrowFunction\ArrowFunctionDelegatingCallToFirstClassCallableRector;
use Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector;
use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Assign\RemoveUnusedVariableAssignRector;
use Rector\DeadCode\Rector\Cast\RecastingRemovalRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveNullTagValueNodeRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedConstructorParamRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPrivateMethodParameterRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPrivateMethodRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPublicMethodParameterRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessParamTagRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUselessReturnTagRector;
use Rector\DeadCode\Rector\Property\RemoveUnusedPrivatePropertyRector;
use Rector\DeadCode\Rector\Property\RemoveUselessVarTagRector;
use Rector\Php55\Rector\FuncCall\GetCalledClassToStaticClassRector;
use Rector\Php73\Rector\FuncCall\RegexDashEscapeRector;
use Rector\Php81\Rector\Array_\ArrayToFirstClassCallableRector;
use Rector\Set\ValueObject\SetList;

$cacheDir = __DIR__ . '/.cache';
if (!is_dir($cacheDir) && (!mkdir($cacheDir, 0755, true) && !is_dir($cacheDir))) {
    throw new RuntimeException(sprintf('Directory "%s" was not created', $cacheDir));
}

return RectorConfig::configure()
    ->withCache(__DIR__ . '/.cache/rector')
    ->withPaths([
        __DIR__ . '/bin/lib',
        __DIR__ . '/domain',
        __DIR__ . '/shells',
        __DIR__ . '/tests',
    ])
    ->withRootFiles()
    // Rector 2.5 flipped withImportNames() $removeUnusedImports to default true,
    // and its removal is not {@see}-docblock-aware: it strips imports referenced
    // only from docblock {@see} tags (the bootstrap/docblocks lean on these).
    // Keep it off (the pre-2.5 default) so docblock-only imports survive.
    ->withImportNames(removeUnusedImports: false)
    ->withIndent()
    ->withPhpSets()
    ->withSets([
        SetList::CODE_QUALITY,
        SetList::CODING_STYLE,
        SetList::DEAD_CODE,
        SetList::PRIVATIZATION,
        SetList::TYPE_DECLARATION,
        // The naming set is no longer shipped by rector; the early-return and
        // instanceof rules moved into CODE_QUALITY.
    ])
    // Versioned PHPUnit sets (PHPUNIT_120) were removed in rector 2.6 —
    // composer-based detection replaces them and follows the installed
    // phpunit version automatically.
    ->withComposerBased(phpunit: true)
    ->withSkip([
        // Each fixture must keep the refused code the architecture test fails on.
        __DIR__ . '/tests/Architecture/Fixtures',
        // The coverage map and manifest are data files keyed by class-name strings.
        __DIR__ . '/shells/standalone/coverage',
        __DIR__ . '/shells/standalone/var',
        // Installed when a shell runs on its own lock.
        __DIR__ . '/shells/standalone/vendor',
        __DIR__ . '/shells/wordpress/vendor',
        // The Moodle shell keeps Moodle's own style; its vendor/ is installed per shell.
        __DIR__ . '/shells/moodle',
        ArrayToFirstClassCallableRector::class,
        ArrowFunctionDelegatingCallToFirstClassCallableRector::class,
        FunctionFirstClassCallableRector::class,
        GetCalledClassToStaticClassRector::class,
        RecastingRemovalRector::class,
        RegexDashEscapeRector::class,
        RemoveEmptyClassMethodRector::class,
        RemoveNullTagValueNodeRector::class,
        RemoveUnusedConstructorParamRector::class,
        RemoveUnusedPrivateMethodParameterRector::class,
        RemoveUnusedPrivateMethodRector::class,
        RemoveUnusedPrivatePropertyRector::class,
        RemoveUnusedPublicMethodParameterRector::class,
        RemoveUnusedVariableAssignRector::class,
        RemoveUselessParamTagRector::class,
        RemoveUselessReturnTagRector::class,
        RemoveUselessVarTagRector::class,
        VariableConstFetchToClassConstFetchRector::class,
    ]);
