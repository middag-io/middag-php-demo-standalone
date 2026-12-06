<?php

declare(strict_types=1);

namespace Middag\Demo\Helpdesk\Shell\Standalone;

final class Thing
{
    public function make(): object
    {
        return new class {};
    }
}
