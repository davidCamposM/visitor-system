<?php

namespace App\Http\Auth;

use App\Models\User;
use Illuminate\Contracts\Cookie\QueueingFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Los navegadores donde una persona ya entró a su cuenta. No sirve para entrar: solo separa sus intentos de
 * los de quien falla a propósito en otro lugar (LoginAttempts).
 *
 * Es una cookie cifrada por Laravel: nadie puede inventar una ni ver a quién recuerda.
 */
class KnownBrowser
{
    private const COOKIE = 'known_browser';

    private const MINUTES = 180 * 24 * 60;

    /**
     * En un computador compartido, las últimas cuentas que entraron. Con más, la cookie sería muy grande.
     */
    private const MAX_ACCOUNTS = 5;

    public function __construct(private readonly QueueingFactory $cookies) {}

    /**
     * El número de este navegador para esa cuenta, o null si no es conocido.
     */
    public function idFor(Request $request, User $account): ?string
    {
        [$id, $stamp] = $this->accounts($request)[$account->id] ?? [null, null];

        return $stamp === $this->stamp($account) ? $id : null;
    }

    public function remember(Request $request, User $account): void
    {
        $accounts = $this->accounts($request);
        unset($accounts[$account->id]);

        $accounts = [$account->id => [Str::random(16), $this->stamp($account)]] + $accounts;

        $this->cookies->queue(
            self::COOKIE,
            json_encode(array_slice($accounts, 0, self::MAX_ACCOUNTS, preserve_keys: true), JSON_THROW_ON_ERROR),
            self::MINUTES,
        );
    }

    /**
     * Las cuentas que recuerda, de la más reciente a la más antigua: su número y su marca.
     *
     * @return array<int, array{string, string}>
     */
    private function accounts(Request $request): array
    {
        $cookie = $request->cookie(self::COOKIE);
        $accounts = is_string($cookie) ? json_decode($cookie, true) : null;

        return is_array($accounts) ? $accounts : [];
    }

    /**
     * Cambia con la contraseña: con una nueva, los navegadores anteriores dejan de ser conocidos.
     */
    private function stamp(User $account): string
    {
        return substr(hash('sha256', $account->password), 0, 16);
    }
}
