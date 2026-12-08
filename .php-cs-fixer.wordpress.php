<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/*
 * The style of shells/wordpress: the rules of .php-cs-fixer.dist.php with the
 * GPL-2.0-or-later header of that folder (DEMO-003) in place of the
 * Apache-2.0 one. Its vendor/ is installed per shell and never checked.
 */

use PhpCsFixer\Finder;

/** @var PhpCsFixer\Config $config */
$config = require __DIR__ . '/.php-cs-fixer.dist.php';

$currentYear = date('Y');
$header = <<<"EOF"
middag-io/demo-helpdesk-wordpress — the MIDDAG help desk as a WordPress plugin.

@author      MIDDAG <opensource@middag.io>
@copyright   {$currentYear} MIDDAG (https://middag.io)
@license     GPL-2.0-or-later
EOF;

$rules = $config->getRules();
$rules['header_comment']['header'] = $header;
// The plugin header of the main file is WordPress's, read field by field: no period added.
$rules['phpdoc_summary'] = false;

return $config
    ->setCacheFile(__DIR__ . '/.cache/php-cs-fixer-wordpress.cache')
    ->setRules($rules)
    ->setFinder(
        Finder::create()
            ->in(__DIR__ . '/shells/wordpress')
            ->exclude(['vendor'])
            ->name('*.php'),
    );
