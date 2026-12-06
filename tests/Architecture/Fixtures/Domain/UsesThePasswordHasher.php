<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

namespace Middag\Demo\Helpdesk\Fixture;

use Symfony\Component\PasswordHasher\PasswordHasherInterface;

final class UsesThePasswordHasher
{
    public function __construct(private PasswordHasherInterface $hasher) {}
}
