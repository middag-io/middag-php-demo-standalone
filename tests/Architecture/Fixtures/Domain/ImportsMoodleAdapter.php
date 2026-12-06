<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

namespace Middag\Demo\Helpdesk\Fixture;

use Middag\Moodle\Http\MoodleAuthenticator;

final class ImportsMoodleAdapter
{
    public function __construct(private MoodleAuthenticator $authenticator) {}
}
