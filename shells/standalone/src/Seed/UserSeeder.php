<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Shell\Standalone\Seed;

use Middag\Demo\Helpdesk\Security\AccessCapability;
use Middag\Demo\Helpdesk\Security\SuperviseCapability;
use Middag\Demo\Helpdesk\Shell\Standalone\Config\DemoEnv;
use Middag\Demo\Helpdesk\Shell\Standalone\Entity\User;
use Middag\Demo\Helpdesk\Shell\Standalone\Persistence\UserRepository;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;

/**
 * Creates the standalone logins with the composition's hasher. The password
 * comes from `DEMO_USER_PASSWORD` and defaults to the documented demo password
 * of the local harness. Not shipped: hosts create users with their own tools.
 */
final readonly class UserSeeder
{
    public const string SUPERVISOR_EMAIL = 'demo@middag.io';

    public const string AGENT_EMAIL = 'agent@middag.io';

    public const string PLAIN_EMAIL = 'plain@middag.io';

    /** The documented password of the local demo when DEMO_USER_PASSWORD is not set. */
    public const string DEFAULT_PASSWORD = 'middag';

    public function __construct(
        private UserRepository $users,
        private PasswordHasherInterface $hasher,
    ) {}

    /**
     * Create the missing logins and reset each seeded login's capability keys.
     * A login that exists keeps its password.
     *
     * @return list<string> the emails created
     */
    public function seed(): array
    {
        $password = DemoEnv::get('DEMO_USER_PASSWORD', self::DEFAULT_PASSWORD) ?? self::DEFAULT_PASSWORD;
        $created = [];
        $hash = null;

        foreach ($this->logins() as $email => [$name, $capabilities]) {
            $user = $this->users->findByEmail($email);

            if ($user instanceof User) {
                if ($user->capabilities !== $capabilities) {
                    $this->users->save($user->withCapabilities($capabilities));
                }

                continue;
            }

            $hash ??= $this->hasher->hash($password);
            $this->users->save(new User(null, $email, $name, $hash, $capabilities, time()));
            $created[] = $email;
        }

        return $created;
    }

    /**
     * email => [name, capability keys]: the supervisor holds both domain
     * capabilities, the agent only access, the plain login none.
     *
     * @return array<string, array{string, list<string>}>
     */
    private function logins(): array
    {
        return [
            self::SUPERVISOR_EMAIL => ['Demo User', [AccessCapability::KEY, SuperviseCapability::KEY]],
            self::AGENT_EMAIL => ['Agent User', [AccessCapability::KEY]],
            self::PLAIN_EMAIL => ['Plain User', []],
        ];
    }
}
