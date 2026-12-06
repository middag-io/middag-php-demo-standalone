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

namespace Middag\Demo\Helpdesk\Form;

use Middag\Framework\Form\AbstractForm;
use Middag\Framework\Form\FieldFactory;
use Middag\Ui\Block\Contract\LayoutElementInterface;
use Middag\Ui\Form\Contract\FieldInterface;

/**
 * The ticket comment form on the Activity tab: one body field, with the same
 * limit AddCommentRequest enforces on the server.
 */
final class CommentForm extends AbstractForm
{
    /** Longest accepted body, in characters. */
    public const int MAX_LENGTH = 2000;

    /** @return array<int, FieldInterface|LayoutElementInterface> */
    public function schema(): array
    {
        return [
            FieldFactory::textarea('body')->label('Comment')->rows(3)->required()->max(self::MAX_LENGTH),
        ];
    }
}
