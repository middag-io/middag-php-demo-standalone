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
 * Repository of the tags, over the active-record models of `helpdesk_tags`
 * and of the `helpdesk_ticket_tags` pivot.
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

    protected function table(): string
    {
        return 'helpdesk_tags';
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
