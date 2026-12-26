<?php

namespace App\Http\Auth;

/**
 * Los límites que valen para un intento de entrar: los de la cuenta y, si el navegador no es conocido, el de
 * su dirección de internet.
 */
final readonly class LoginLimits
{
    /**
     * @param  non-empty-list<AttemptLimit>  $account
     */
    public function __construct(private array $account, private ?AttemptLimit $address = null) {}

    /**
     * Anota el intento en cada límite. Dice cuántos quedan en el más exigente, o null si alguno no lo acepta;
     * los que siguen no se gastan.
     */
    public function take(): ?int
    {
        if ($this->secondsToWait() > 0) {
            return null;
        }

        $left = [];

        foreach ($this->all() as $limit) {
            $left[] = $remaining = $limit->take();

            if ($remaining === null) {
                return null;
            }
        }

        return min($left);
    }

    /**
     * Cuánto falta para aceptar otro intento: 0 si se acepta ahora.
     */
    public function secondsToWait(): int
    {
        return max(array_map(fn (AttemptLimit $limit) => $limit->secondsToWait(), $this->all()));
    }

    /**
     * Si lo que se espera es por la dirección, y no por la cuenta.
     */
    public function waitsForAddress(): bool
    {
        return $this->address !== null && $this->address->secondsToWait() === $this->secondsToWait();
    }

    public function isKnownBrowser(): bool
    {
        return $this->address === null;
    }

    /**
     * La contraseña era la correcta: la cuenta parte de cero y la dirección no suma una falla.
     */
    public function forget(): void
    {
        $this->address?->giveBack();

        foreach ($this->account as $limit) {
            $limit->forget();
        }
    }

    /**
     * Primero la dirección: si está en espera, el intento no gasta los de la cuenta.
     *
     * @return non-empty-list<AttemptLimit>
     */
    private function all(): array
    {
        return $this->address === null ? $this->account : [$this->address, ...$this->account];
    }
}
