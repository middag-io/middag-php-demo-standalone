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

use Closure;
use InvalidArgumentException;
use Middag\Demo\Helpdesk\Entity\Comment;
use Middag\Demo\Helpdesk\Entity\Tag;
use Middag\Demo\Helpdesk\Entity\Ticket;
use Middag\Demo\Helpdesk\Persistence\Mapper\CommentMapper;
use Middag\Demo\Helpdesk\Persistence\Mapper\TagMapper;
use Middag\Demo\Helpdesk\Persistence\Mapper\TicketMapper;
use Middag\Demo\Helpdesk\Persistence\Model\Comment as CommentModel;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket as TicketModel;
use Middag\Framework\Persistence\Contract\MapperInterface;
use Middag\Framework\Persistence\Query\QueryBuilder;
use Middag\Framework\Shared\Enum\Operator;

/**
 * Repository of the tickets, over the active-record model of
 * `tickets`.
 *
 * Writes go through the model, so its cancelable `saving` guard refuses a
 * status or priority outside the closed lists: {@see store()} returns null
 * then. Reads return entities; the relations the model declares (comments,
 * opening comment, tags) come back as entities of their own.
 *
 * @extends ModelRepository<Ticket>
 */
final class TicketRepository extends ModelRepository
{
    /** The subject of a ticket whose opener's data was deleted. */
    public const string DELETED_SUBJECT = '[deleted]';

    /** The columns an escalation marks, one per reason. */
    public const array MARK_COLUMNS = ['escalated_at', 'sla_breached_at'];

    /**
     * Every ticket, newest first.
     *
     * @return list<Ticket>
     */
    public function latest(): array
    {
        return $this->toEntities($this->modelQuery()->orderBy('created_at', 'desc')->get());
    }

    /**
     * Every ticket, highest id first.
     *
     * @return list<Ticket>
     */
    public function newestIdFirst(): array
    {
        return $this->toEntities($this->modelQuery()->orderBy('id', 'desc')->get());
    }

    /**
     * The tickets assigned to an agent, newest first.
     *
     * @return list<Ticket>
     */
    public function assignedTo(int $agentId): array
    {
        return $this->toEntities($this->modelQuery()->where('agent_id', $agentId)->orderBy('created_at', 'desc')->get());
    }

    /**
     * One page of the queue: the filters (column => allowed values), a search
     * on subject and tags, the sort column and direction. The caller
     * validates every value against its closed lists first.
     *
     * @param array<string, list<string>> $filters
     *
     * @return array{tickets: list<Ticket>, total: int}
     */
    public function queuePage(array $filters, string $search, string $sortColumn, string $direction, int $page, int $perPage): array
    {
        $query = $this->modelQuery();
        foreach ($filters as $column => $values) {
            $query->whereIn($column, $values);
        }
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(static fn (QueryBuilder $q): QueryBuilder => $q->where('subject', Operator::Like, $like)->orWhere('tags', Operator::Like, $like));
        }

        $result = $query->orderBy($sortColumn, $direction)->orderBy('id', $direction)->paginate($page, $perPage);

        return ['tickets' => $this->toEntities($result->items()), 'total' => $result->total()];
    }

    /**
     * How many tickets hold the status, read through the model, hydrating
     * each ticket: the active-record read path of the parity page.
     */
    public function countByStatusThroughModel(string $status): int
    {
        return \count($this->modelQuery()->where('status', $status)->get()->all());
    }

    /**
     * How many tickets hold the status, read through the query builder in one
     * aggregate: the data-mapper read path of the parity page.
     */
    public function countByStatusThroughQueryBuilder(string $status): int
    {
        return $this->query()->where('status', Operator::Eq, $status)->count();
    }

    /**
     * The ids of the tickets waiting in `pending` since before $createdBefore,
     * lowest first.
     *
     * @return list<int>
     */
    public function pendingIdsCreatedBefore(int $createdBefore): array
    {
        $tickets = $this->modelQuery()
            ->where('status', 'pending')
            ->where('created_at', '<', $createdBefore)
            ->orderBy('id')
            ->get();

        return array_map(static fn (Ticket $ticket): int => (int) $ticket->getId(), $this->toEntities($tickets));
    }

    /**
     * The open high or urgent tickets whose due time is before $now and whose
     * SLA breach was not escalated yet.
     *
     * @return list<Ticket>
     */
    public function breachedSla(int $now): array
    {
        return $this->toEntities($this->modelQuery()
            ->whereIn('priority', ['high', 'urgent'])
            ->whereNotIn('status', ['resolved', 'closed'])
            ->whereNotNull('due_at')
            ->where('due_at', '<', $now)
            ->whereNull('sla_breached_at')
            ->get());
    }

    /**
     * The comment feed of a ticket, oldest first, through the model relation.
     *
     * @return list<Comment>
     */
    public function comments(int $id): array
    {
        $ticket = $this->model($id);
        if (!$ticket instanceof TicketModel) {
            return [];
        }

        $mapper = new CommentMapper();
        $comments = [];
        foreach (CommentModel::query()->where('ticket_id', $id)->orderBy('created_at', 'asc')->get() as $comment) {
            $comments[] = $mapper->dbToDomain($this->attributes($comment), []);
        }

        return $comments;
    }

    /** The comment that opened the ticket, through the model relation. */
    public function openingComment(int $id): ?Comment
    {
        $opening = $this->model($id)?->openingComment()->getResults();

        return $opening instanceof CommentModel ? (new CommentMapper())->dbToDomain($this->attributes($opening), []) : null;
    }

    /**
     * The tags of a ticket, through the pivot relation of the model.
     *
     * @return list<Tag>
     */
    public function tags(int $id): array
    {
        $ticket = $this->model($id);
        if (!$ticket instanceof TicketModel) {
            return [];
        }

        $mapper = new TagMapper();
        $tags = [];
        foreach ($ticket->tagModels()->getResults() as $tag) {
            $tags[] = $mapper->dbToDomain($this->attributes($tag), []);
        }

        return $tags;
    }

    /**
     * Set $column to $now on the ticket only while it is still unset, and
     * return the number of rows changed: 1 for the caller that claimed the
     * mark, 0 when another one did first or the ticket is gone. The update
     * goes through the query builder on the logical table name, so the table
     * gets the host's prefix from the dialect; $column must be one of
     * MARK_COLUMNS.
     */
    public function claimMark(int $id, string $column, int $now): int
    {
        if (!\in_array($column, self::MARK_COLUMNS, true)) {
            throw new InvalidArgumentException(\sprintf('Unknown escalation mark column "%s".', $column));
        }

        return $this->query()->where('id', Operator::Eq, $id)->whereNull($column)->update([$column => $now]);
    }

    /**
     * Run $work in one transaction of the connection and return its result;
     * an exception rolls every write of $work back. The transaction lives on
     * the repository because the demo keeps the domain off the framework
     * persistence ports except through its repositories.
     *
     * @template R
     *
     * @param Closure(): R $work
     *
     * @return R
     */
    public function transaction(Closure $work): mixed
    {
        return $this->connection->transaction($work);
    }

    /**
     * The tickets this user opened, oldest first: the personal data a host's
     * privacy request reads.
     *
     * @return list<Ticket>
     */
    public function openedBy(int $userId): array
    {
        return $this->toEntities($this->modelQuery()->where('user_id', $userId)->orderBy('id', 'asc')->get());
    }

    /**
     * The tickets this user was the responsible of when their agent was
     * assigned, oldest first.
     *
     * @return list<Ticket>
     */
    public function responsibleOf(int $userId): array
    {
        return $this->toEntities($this->modelQuery()->where('assignee_user_id', $userId)->orderBy('id', 'asc')->get());
    }

    /**
     * The users who opened a ticket or are its responsible, in ascending order.
     *
     * @return list<int>
     */
    public function userIds(): array
    {
        // Two filtered reads, never the whole table.
        return $this->positiveIds([
            ...$this->query()->select('user_id')->distinct()->where('user_id', Operator::Gt, 0)->get(),
            ...$this->query()->select('assignee_user_id')->distinct()->where('assignee_user_id', Operator::Gt, 0)->get(),
        ], 'user_id', 'assignee_user_id');
    }

    /**
     * Anonymise the tickets this user opened, for the host's privacy request:
     * the ticket stays, with the comments and files of others, but loses its
     * opener, subject, description and the tags its opener typed (the tag
     * pivot of each ticket is the caller's, through TagRepository::syncTicket()).
     * Returns how many tickets changed.
     */
    public function anonymiseOpenedBy(int $userId): int
    {
        return $this->query()->where('user_id', Operator::Eq, $userId)->update(['user_id' => 0, 'subject' => self::DELETED_SUBJECT, 'body' => null, 'tags' => null]);
    }

    /**
     * Clear this user as the responsible of every ticket, for the host's
     * privacy request; the assigned agent stays. Returns how many tickets changed.
     */
    public function unassignUser(int $userId): int
    {
        return $this->query()->where('assignee_user_id', Operator::Eq, $userId)->update(['assignee_user_id' => 0]);
    }

    protected function table(): string
    {
        return 'tickets';
    }

    /** @return MapperInterface<Ticket> */
    protected function mapper(): MapperInterface
    {
        return new TicketMapper();
    }

    protected function newModel(): TicketModel
    {
        return new TicketModel();
    }

    private function model(int $id): ?TicketModel
    {
        $ticket = $this->modelQuery()->find($id);

        return $ticket instanceof TicketModel ? $ticket : null;
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<int> the positive values of $columns in $rows, unique and ascending
     */
    private function positiveIds(array $rows, string ...$columns): array
    {
        $ids = [];

        foreach ($rows as $row) {
            foreach ($columns as $column) {
                $id = (int) ($row[$column] ?? 0);
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
        }

        ksort($ids);

        return array_values($ids);
    }
}
