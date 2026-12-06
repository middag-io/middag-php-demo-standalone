<?php

// SPDX-License-Identifier: Apache-2.0
// SPDX-FileCopyrightText: 2026 MIDDAG

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Shell\Standalone\Persistence;

use Middag\Demo\Helpdesk\Shell\Standalone\Entity\User;
use Middag\Framework\Persistence\Contract\MapperInterface;
use Middag\Framework\Persistence\Repository\AbstractRepository;

/**
 * The standalone credential store: finders over `standalone_users`.
 *
 * @extends AbstractRepository<User>
 */
final class UserRepository extends AbstractRepository
{
    public function findByEmail(string $email): ?User
    {
        $row = $this->query()->where('email', strtolower(trim($email)))->first();

        return $row === null ? null : $this->mapper()->dbToDomain($row, []);
    }

    public function findUser(int $id): ?User
    {
        $row = $this->query()->where('id', $id)->first();

        return $row === null ? null : $this->mapper()->dbToDomain($row, []);
    }

    protected function table(): string
    {
        return 'standalone_users';
    }

    /**
     * @return MapperInterface<User>
     */
    protected function mapper(): MapperInterface
    {
        return new UserMapper();
    }
}
