<?php

namespace Tests\Unit;

use App\Http\Auth\AttemptLimit;
use App\Http\Auth\LoginLimits;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/**
 * El contador de intentos por sí solo, también cuando varios llegan en el mismo instante.
 */
class AttemptLimitTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-03-02 09:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_it_says_how_many_attempts_are_left_and_then_none(): void
    {
        $limit = $this->limit(max: 3);

        $this->assertSame([2, 1, 0, null, null], array_map(fn () => $limit->take(), range(1, 5)));
    }

    /**
     * Después de olvidarlo, el plazo empieza de nuevo con el primer intento.
     */
    public function test_forgetting_starts_a_new_period(): void
    {
        $limit = $this->limit(max: 1, period: 3600);
        $limit->take();
        Carbon::setTestNow(Carbon::now()->addMinutes(50));

        $limit->forget();
        $this->assertSame(0, $limit->secondsToWait());

        $limit->take();
        $this->assertSame(3600, $limit->secondsToWait());
    }

    /**
     * Si al anotar el intento el plazo recién terminó, no se deja pasar sin contarlo.
     */
    public function test_an_attempt_that_could_not_be_counted_is_not_accepted(): void
    {
        $cache = new class(new ArrayStore) extends Repository
        {
            public function increment($key, $value = 1): int|bool
            {
                return false;
            }
        };

        $this->assertNull($this->limit(max: 3, cache: $cache)->take());
    }

    /**
     * La dirección tenía lugar al mirar, pero otros intentos lo ocuparon en el mismo instante: este no se
     * acepta ni gasta los de la cuenta.
     */
    public function test_attempts_at_the_same_instant_do_not_use_up_the_account(): void
    {
        $crowded = new class(new ArrayStore) extends Repository
        {
            public function increment($key, $value = 1): int|bool
            {
                return parent::increment($key, $key === 'address' ? 40 : $value);
            }
        };
        $account = $this->limit(max: 5, cache: $crowded);

        $this->assertNull(new LoginLimits([$account], $this->limit(max: 30, cache: $crowded, key: 'address'))->take());
        $this->assertSame(4, $account->take());
    }

    private function limit(int $max, int $period = 60, ?Repository $cache = null, string $key = 'account'): AttemptLimit
    {
        return new AttemptLimit($cache ?? new Repository(new ArrayStore), $key, $max, $period);
    }
}
