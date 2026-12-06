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

namespace Middag\Demo\Helpdesk\Persistence\Model;

use Middag\Framework\Persistence\Scope\ScopedBy;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Active-Record ticket attachment. The file itself lives in the files area
 * (FilesystemInterface) under the path of its entity, keyed by the upload token,
 * never by the client file name.
 *
 * @property null|int $id
 * @property int      $ticket_id  helpdesk_tickets.id
 * @property int      $user_id    standalone_users.id of the uploader
 * @property string   $token      upload token (32 hex characters)
 * @property string   $name       client file name, for display and download only
 * @property string   $type       media type served on download
 * @property int      $size       bytes
 * @property string   $status     `pending` until the form sends the token back, then `attached`
 * @property int      $created_at unix timestamp
 */
#[Exclude]
#[ScopedBy(UnexpiredUploadScope::class)]
final class Attachment extends HelpdeskModel
{
    protected string $table = 'helpdesk_attachments';

    /** @var list<string> */
    protected array $fillable = ['ticket_id', 'user_id', 'token', 'name', 'type', 'size', 'status', 'created_at'];

    /**
     * The upload token is a bearer secret of the uploader: it never leaves
     * the model through toArray() or jsonSerialize().
     *
     * @var list<string>
     */
    protected array $hidden = ['token', 'user_id'];

    /** @var array<string, string> */
    protected array $casts = ['id' => 'int', 'ticket_id' => 'int', 'user_id' => 'int', 'size' => 'int', 'created_at' => 'int'];
}
