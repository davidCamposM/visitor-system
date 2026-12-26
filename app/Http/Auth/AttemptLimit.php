<?php

namespace App\Http\Auth;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;

/**
 * Cuántos intentos se aceptan en un plazo, y cuánto se espera al llegar al último: $pause segundos, o lo que
 * le quede al plazo.
 *
 * No usa el contador de Laravel (RateLimiter), que pierde cuentas si varios intentos llegan en el mismo
 * instante. Aquí cada uno recibe un número distinto: la caché suma de a uno.
 */
final readonly class AttemptLimit
{
    public function __construct(
        private Repository $cache,
        private string $key,
        private int $max,
        private int $period,
        private ?int $pause = null,
    ) {}

    /**
     * Anota un intento. Dice cuántos quedan después de él, o null si ya no se acepta.
     */
    public function take(): ?int
    {
        $this->cache->add($this->endKey(), $this->endOf($this->period), $this->period);
        $this->cache->add($this->key, 0, $this->period);

        // false: el plazo terminó justo entre una línea y otra. Se responde como si no quedaran.
        $taken = $this->cache->increment($this->key);

        if ($taken === false || $taken > $this->max) {
            return null;
        }

        if ($taken === $this->max && $this->pause !== null) {
            $this->cache->put($this->endKey(), $this->endOf($this->pause), $this->pause);
            $this->cache->put($this->key, $this->max, $this->pause);
        }

        return $this->max - $taken;
    }

    /**
     * Cuánto falta para aceptar otro intento: 0 si se acepta ahora.
     */
    public function secondsToWait(): int
    {
        if ($this->cache->get($this->key, 0) < $this->max) {
            return 0;
        }

        return max(1, $this->cache->get($this->endKey(), 0) - Carbon::now()->getTimestamp());
    }

    /**
     * El intento no era una falla: deja su lugar.
     */
    public function giveBack(): void
    {
        $this->cache->decrement($this->key);
    }

    public function forget(): void
    {
        $this->cache->forget($this->endKey());
        $this->cache->forget($this->key);
    }

    private function endKey(): string
    {
        return "{$this->key}:end";
    }

    private function endOf(int $seconds): int
    {
        return Carbon::now()->getTimestamp() + $seconds;
    }
}
