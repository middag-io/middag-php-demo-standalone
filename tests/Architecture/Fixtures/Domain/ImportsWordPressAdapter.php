<?php

declare(strict_types=1);

namespace Middag\Demo\Helpdesk\Fixture;

use Middag\WordPress\Http\WpAuthenticator;

final class ImportsWordPressAdapter
{
    public function __construct(private WpAuthenticator $authenticator) {}
}
