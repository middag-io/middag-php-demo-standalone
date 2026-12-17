<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;
use PhpCsFixer\Runner\Parallel\ParallelConfigFactory;

$currentYear = date('Y');
$header = <<<"EOF"
middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.

@author      MIDDAG <opensource@middag.io>
@copyright   {$currentYear} MIDDAG (https://middag.io)
@license     Apache-2.0
EOF;

$finder = Finder::create()
    ->in([
        __DIR__ . '/bin/lib',
        __DIR__ . '/domain',
        __DIR__ . '/shells',
        __DIR__ . '/tests',
    ])
    // shells/moodle follows Moodle's GPL boilerplate and coding style and shells/wordpress
    // has its own configuration, .php-cs-fixer.wordpress.php, with the GPL-2.0-or-later header (DEMO-003), not the Apache-2.0 header this
    // configuration writes.
    ->exclude(['standalone/var', 'standalone/coverage', 'Architecture/Fixtures', 'moodle', 'wordpress'])
    ->append([__DIR__ . '/shells/standalone/bin/console', __DIR__ . '/shells/standalone/bin/debug.php']);

$cacheDir = __DIR__ . '/.cache';
if (!is_dir($cacheDir) && (!mkdir($cacheDir, 0755, true) && !is_dir($cacheDir))) {
    throw new RuntimeException(sprintf('Directory "%s" was not created', $cacheDir));
}

return (new Config())
    ->setCacheFile($cacheDir . '/php-cs-fixer.cache')
    ->setRiskyAllowed(true)
    ->setParallelConfig(ParallelConfigFactory::detect())
    ->setRules([
        '@PSR12' => true,
        '@PhpCsFixer' => true,

        // Emit PHPUnit metadata as attributes, not doc-comments — PHPUnit 11
        // deprecates doc-comment metadata.
        'php_unit_attributes' => true,

        // A test class without a #[CoversClass] is not a test that covers
        // nothing. `php_unit_test_class_requires_covers`, which `@PhpCsFixer`
        // turns on, was writing #[CoversNothing] over every test class of the
        // demo, and PHPUnit throws away the whole coverage of a test marked
        // that way: the measured line coverage was 1.4% instead of 92.9%. The
        // demo states what it covers in COVERAGE.md, the @api ledger, not in a
        // per-class attribute.
        'php_unit_test_class_requires_covers' => false,

        'header_comment' => [
            'header' => $header,
            'comment_type' => 'PHPDoc',
            'location' => 'after_declare_strict',
            'separate' => 'both',
        ],

        'class_attributes_separation' => [
            'elements' => [
                'const' => 'one',
                'property' => 'one',
                'method' => 'one',
                'trait_import' => 'one',
                'case' => 'one',
            ],
        ],

        'concat_space' => ['spacing' => 'one'],
        'global_namespace_import' => true,

        'is_null' => false,
        'heredoc_to_nowdoc' => false,
        'multiline_whitespace_before_semicolons' => ['strategy' => 'no_multi_line'],
        'native_function_invocation' => false,
        'no_blank_lines_after_phpdoc' => false,
        'phpdoc_no_package' => false,
        'yoda_style' => false,

        'comment_to_phpdoc' => ['ignored_tags' => ['var']],
        'no_superfluous_phpdoc_tags' => false,
    ])
    ->setFinder($finder);
