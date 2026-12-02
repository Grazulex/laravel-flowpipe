<?php

declare(strict_types=1);

namespace Grazulex\LaravelFlowpipe\Steps;

use Closure;
use Grazulex\LaravelFlowpipe\Contracts\FlowStep;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\RateLimiter;

final class RateLimitStep implements FlowStep
{
    public function __construct(
        private readonly string $key,
        private readonly int $maxAttempts = 60,
        private readonly int $decayMinutes = 1,
        private readonly ?Closure $keyGenerator = null
    ) {}

    public static function make(
        string $key,
        int $maxAttempts = 60,
        int $decayMinutes = 1,
        ?Closure $keyGenerator = null
    ): self {
        return new self($key, $maxAttempts, $decayMinutes, $keyGenerator);
    }

    public function handle(mixed $payload, Closure $next): mixed
    {
        $rateLimitKey = $this->generateKey($payload);

        // Count the attempt before running the rest of the flow: attempts that end
        // with an exception are counted too, and concurrent attempts cannot all
        // pass the check before any of them is counted.
        $attempts = RateLimiter::hit($rateLimitKey, $this->decayMinutes * 60);

        if ($attempts > $this->maxAttempts) {
            $seconds = RateLimiter::availableIn($rateLimitKey);
            throw new ThrottleRequestsException(
                "Rate limit exceeded. Try again in {$seconds} seconds."
            );
        }

        return $next($payload);
    }

    /**
     * Without a key generator, each distinct payload has its own counter: pass a
     * key generator (user id, IP address, e-mail…) to limit an actor rather than
     * a payload.
     */
    private function generateKey(mixed $payload): string
    {
        if ($this->keyGenerator instanceof Closure) {
            return $this->key.':'.($this->keyGenerator)($payload);
        }

        return $this->key.':'.md5(serialize($payload));
    }
}
