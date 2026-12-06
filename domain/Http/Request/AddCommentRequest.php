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

namespace Middag\Demo\Helpdesk\Http\Request;

use Middag\Demo\Helpdesk\Form\CommentForm;
use Middag\Framework\Http\Request\AbstractFormRequest;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Validated request for a ticket comment: a non-blank body of at most
 * CommentForm::MAX_LENGTH characters. A failure answers 422 to a JSON client and the field error to an
 * Inertia visit, before the controller runs.
 */
final class AddCommentRequest extends AbstractFormRequest
{
    /** @return array<string, array<Constraint>|Constraint> */
    public function rules(): array
    {
        return [
            'body' => [new Assert\NotBlank(), new Assert\Type('string'), new Assert\Length(max: CommentForm::MAX_LENGTH)],
        ];
    }
}
