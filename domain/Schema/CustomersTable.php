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

namespace Middag\Demo\Helpdesk\Schema;

use Middag\Demo\Helpdesk\Entity\Customer;
use Middag\Framework\Database\Attribute\Column;
use Middag\Framework\Database\Attribute\Table;
use Symfony\Component\DependencyInjection\Attribute\Exclude;

/**
 * Schema descriptor for the Data-Mapper `helpdesk_customers` table (help-desk demo).
 *
 * A customer who files tickets. Reached via
 * {@see Customer} + CustomerMapper + CustomerRepository.
 */
#[Exclude]
#[Table('helpdesk_customers')]
#[Column('id', 'bigint', notnull: true, sequence: true)]
#[Column('name', 'varchar', length: 120, notnull: true)]
#[Column('email', 'varchar', length: 160, notnull: true)]
#[Column('phone', 'varchar', length: 40)]
#[Column('company', 'varchar', length: 120)]
#[Column('created_at', 'bigint', notnull: true, default: 0)]
final class CustomersTable {}
