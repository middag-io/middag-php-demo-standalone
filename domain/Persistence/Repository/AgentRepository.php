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

namespace Middag\Demo\Helpdesk\Persistence\Repository;

use Middag\Demo\Helpdesk\Entity\Agent;
use Middag\Demo\Helpdesk\Persistence\Mapper\AgentMapper;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Framework\Persistence\Contract\MapperInterface;
use Middag\Framework\Persistence\Repository\AbstractRepository;
use Middag\Framework\Shared\Enum\Operator;

/**
 * Data-Mapper repository over `agents`.
 *
 * Inherits find()/findAll()/save()/delete(); adds custom finders through the
 * immutable QueryBuilder query() seam — the data-mapper read path that mirrors
 * the active-record scopes on {@see Ticket}.
 *
 * @extends AbstractRepository<Agent>
 */
final class AgentRepository extends AbstractRepository
{
    /** The name of an agent whose user's data was deleted. */
    public const string DELETED_NAME = '[deleted]';

    /** @return list<Agent> */
    public function latest(): array
    {
        return $this->hydrate($this->query()->orderBy('name', 'asc')->get());
    }

    /** @return list<Agent> */
    public function byRole(string $role): array
    {
        return $this->hydrate(
            $this->query()->where('role', Operator::Eq, $role)->orderBy('name', 'asc')->get(),
        );
    }

    public function countActive(): int
    {
        return $this->query()->where('active', Operator::Eq, 1)->count();
    }

    /**
     * The site user of the agent, or 0 for no agent, an unknown one or an
     * agent without a user.
     */
    public function userIdOf(?int $agentId): int
    {
        if ($agentId === null) {
            return 0;
        }

        $agent = $this->find($agentId);

        return $agent instanceof Agent ? $agent->userId : 0;
    }

    /**
     * Unlink the user from every agent, for the host's privacy request: the
     * agent row stays, so its tickets keep their assignment, but its name and
     * email are the deleted user's identity and go too. Returns how many
     * agents changed.
     */
    public function unlinkUser(int $userId): int
    {
        return $this->query()->where('user_id', Operator::Eq, $userId)->update(['user_id' => 0, 'name' => self::DELETED_NAME, 'email' => '']);
    }

    /**
     * The agents linked to this user, by name.
     *
     * @return list<Agent>
     */
    public function linkedTo(int $userId): array
    {
        return $this->hydrate($this->query()->where('user_id', Operator::Eq, $userId)->orderBy('name', 'asc')->get());
    }

    /**
     * The users linked to an agent, in ascending order.
     *
     * @return list<int>
     */
    public function linkedUserIds(): array
    {
        $ids = array_map(static fn (array $row): int => (int) $row['user_id'], $this->query()->select('user_id')->distinct()->where('user_id', Operator::Gt, 0)->get());
        $ids = array_values(array_unique($ids));
        sort($ids);

        return $ids;
    }

    protected function table(): string
    {
        return 'agents';
    }

    /** @return MapperInterface<Agent> */
    protected function mapper(): MapperInterface
    {
        return new AgentMapper();
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     *
     * @return list<Agent>
     */
    private function hydrate(array $rows): array
    {
        return array_map(fn (array $row): Agent => $this->mapper()->dbToDomain($row, []), array_values($rows));
    }
}
