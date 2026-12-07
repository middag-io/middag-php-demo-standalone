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

use Middag\Demo\Helpdesk\Entity\Tag;
use Middag\Demo\Helpdesk\Persistence\Mapper\TagMapper;
use Middag\Demo\Helpdesk\Persistence\Model\Tag as TagModel;
use Middag\Demo\Helpdesk\Persistence\Model\TicketTag;
use Middag\Framework\Persistence\Contract\MapperInterface;

/**
 * Repository of the tags, over the active-record models of `tags`
 * and of the `ticket_tags` pivot.
 *
 * @extends ModelRepository<Tag>
 */
final class TagRepository extends ModelRepository
{
    /**
     * Replace the tags of a ticket with the comma-separated list: names are
     * trimmed and lower-cased, missing tags are created, the pivot rows are
     * rewritten.
     */
    public function syncTicket(int $ticketId, ?string $csv): void
    {
        $names = array_values(array_unique(array_filter(array_map(
            static fn (string $name): string => strtolower(trim($name)),
            explode(',', (string) $csv),
        ), static fn (string $name): bool => $name !== '')));

        (new TicketTag())->newQuery()->where('ticket_id', $ticketId)->delete();

        foreach ($names as $name) {
            $tag = $this->modelQuery()->where('name', $name)->first();
            if (!$tag instanceof TagModel) {
                $tag = new TagModel(['name' => $name]);
                $tag->save();
            }

            (new TicketTag(['ticket_id' => $ticketId, 'tag_id' => (int) $tag->getKey()]))->save();
        }
    }

    /**
     * The ids of the tags a ticket carries.
     *
     * @return list<int>
     */
    public function idsOfTicket(int $ticketId): array
    {
        $ids = [];
        foreach ((new TicketTag())->newQuery()->where('ticket_id', $ticketId)->get() as $pivot) {
            $ids[] = (int) $pivot->getAttribute('tag_id');
        }

        return array_values(array_unique($ids));
    }

    /**
     * Delete each of these tags that no ticket carries any more; a tag another
     * ticket carries stays. Returns the number deleted. The check and the
     * delete take no lock: a `syncTicket()` that links the same tag between
     * them leaves a pivot row whose tag is gone. That is a dangling link for
     * the tag list, not a leak, and the next sync of that ticket rewrites it.
     *
     * @param list<int> $ids
     */
    public function deleteUnused(array $ids): int
    {
        $deleted = 0;
        foreach (array_values(array_unique($ids)) as $id) {
            if ((new TicketTag())->newQuery()->where('tag_id', $id)->count() > 0) {
                continue;
            }

            $tag = $this->modelQuery()->find($id);
            if ($tag instanceof TagModel) {
                $tag->delete();
                ++$deleted;
            }
        }

        return $deleted;
    }

    protected function table(): string
    {
        return 'tags';
    }

    /** @return MapperInterface<Tag> */
    protected function mapper(): MapperInterface
    {
        return new TagMapper();
    }

    protected function newModel(): TagModel
    {
        return new TagModel();
    }
}
