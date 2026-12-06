<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Persistence;

use Middag\Demo\Helpdesk\Persistence\Model\Comment;
use Middag\Demo\Helpdesk\Persistence\Model\Tag;
use Middag\Demo\Helpdesk\Persistence\Model\Ticket;
use Middag\Framework\Persistence\Contract\EntityTypeRegistryInterface;
use Middag\Framework\Persistence\Loader\EntityTypeRegistrar;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * The entity types the help-desk models declare with `#[EntityType]`. A
 * composition passes its registry to configure() (a container configurator in
 * the standalone shell).
 */
#[Exclude]
final class HelpdeskEntityTypes
{
    public const array MODELS = [Ticket::class, Comment::class, Tag::class];

    private function __construct() {}

    public static function configure(EntityTypeRegistryInterface $registry): void
    {
        (new EntityTypeRegistrar($registry))->register(self::MODELS);
    }
}
