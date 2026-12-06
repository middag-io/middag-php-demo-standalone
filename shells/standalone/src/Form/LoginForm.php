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

namespace Middag\Demo\Helpdesk\Shell\Standalone\Form;

use Middag\Framework\Form\AbstractForm;
use Middag\Framework\Form\FieldFactory;
use Middag\Ui\Block\Contract\LayoutElementInterface;
use Middag\Ui\Form\Contract\FieldInterface;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Login form — two fields declared with the Field DSL and rendered through the
 * framework form pipeline (AbstractForm → InertiaRenderer), exactly like
 * {@see TicketForm}. The renderer emits the canonical @middag-io/react
 * FormFieldNode schema for the middag-io/ui form_panel block, so the login
 * screen never hand-builds wire arrays.
 *
 * Field names must be snake_case (AbstractField rejects the reserved
 * id/submit/cancel/save/_token); `email`/`password` are allowed.
 *
 * The email is at most 254 characters and the password at most Symfony's
 * bound for a plain password, counted in bytes, so a long input is a 422 and
 * never reaches the hasher.
 */
final class LoginForm extends AbstractForm
{
    public const int MAX_EMAIL_LENGTH = 254;

    /** @return array<int, FieldInterface|LayoutElementInterface> */
    public function schema(): array
    {
        return [
            FieldFactory::email('email')->label('Email')->required()
                ->rule(new Assert\Length(max: self::MAX_EMAIL_LENGTH)),
            FieldFactory::password('password')->label('Password')->required()
                ->rule(new Assert\Length(max: PasswordHasherInterface::MAX_PASSWORD_LENGTH, countUnit: Assert\Length::COUNT_BYTES)),
        ];
    }
}
