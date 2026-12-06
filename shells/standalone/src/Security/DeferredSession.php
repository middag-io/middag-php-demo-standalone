<?php

declare(strict_types=1);

/**
 * middag-io/demo-standalone — standalone proof harness for the MIDDAG OSS stack.
 *
 * @author      MIDDAG <opensource@middag.io>
 * @copyright   2026 MIDDAG (https://middag.io)
 * @license     Apache-2.0
 */

namespace Middag\Demo\Helpdesk\Shell\Standalone\Security;

use Closure;
use LogicException;
use Symfony\Component\DependencyInjection\Attribute\Exclude;
use Symfony\Component\HttpFoundation\Session\SessionBagInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpFoundation\Session\Storage\MetadataBag;

/**
 * The composition's session, reached after the composition exists.
 *
 * `StandaloneApp::create()` takes the authenticator as an instance, but the
 * framework's `SessionAuthenticator` needs the session that the composition
 * builds inside its own container (`HttpKernelFactory::SESSION_ID`). This
 * forwarder is handed to the authenticator and to its CSRF token storage, and
 * `app.php` binds it to the composition's session right after `create()`, so
 * the authenticator, the CSRF verifier and the session listener share one
 * session. Every call before the binding fails.
 */
#[Exclude]
final class DeferredSession implements SessionInterface
{
    /** @var null|Closure(): SessionInterface */
    private ?Closure $resolver = null;

    /**
     * @param Closure(): SessionInterface $resolver
     */
    public function bind(Closure $resolver): void
    {
        $this->resolver = $resolver;
    }

    public function start(): bool
    {
        return $this->session()->start();
    }

    public function getId(): string
    {
        return $this->session()->getId();
    }

    public function setId(string $id): void
    {
        $this->session()->setId($id);
    }

    public function getName(): string
    {
        return $this->session()->getName();
    }

    public function setName(string $name): void
    {
        $this->session()->setName($name);
    }

    public function invalidate(?int $lifetime = null): bool
    {
        return $this->session()->invalidate($lifetime);
    }

    public function migrate(bool $destroy = false, ?int $lifetime = null): bool
    {
        return $this->session()->migrate($destroy, $lifetime);
    }

    public function save(): void
    {
        $this->session()->save();
    }

    public function has(string $name): bool
    {
        return $this->session()->has($name);
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return $this->session()->get($name, $default);
    }

    public function set(string $name, mixed $value): void
    {
        $this->session()->set($name, $value);
    }

    public function all(): array
    {
        return $this->session()->all();
    }

    public function replace(array $attributes): void
    {
        $this->session()->replace($attributes);
    }

    public function remove(string $name): mixed
    {
        return $this->session()->remove($name);
    }

    public function clear(): void
    {
        $this->session()->clear();
    }

    public function isStarted(): bool
    {
        return $this->session()->isStarted();
    }

    public function registerBag(SessionBagInterface $bag): void
    {
        $this->session()->registerBag($bag);
    }

    public function getBag(string $name): SessionBagInterface
    {
        return $this->session()->getBag($name);
    }

    public function getMetadataBag(): MetadataBag
    {
        return $this->session()->getMetadataBag();
    }

    private function session(): SessionInterface
    {
        if (!$this->resolver instanceof Closure) {
            throw new LogicException('The standalone session is not bound yet: app.php binds it right after StandaloneApp::create().');
        }

        return ($this->resolver)();
    }
}
