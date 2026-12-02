<?php

declare(strict_types=1);

use Grazulex\LaravelFlowpipe\Flowpipe;
use Grazulex\LaravelFlowpipe\Steps\RateLimitStep;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    RateLimiter::clear('login:jane@example.com');
    RateLimiter::clear('report:global');
});

function rateLimitedLogin(string $password, Closure $check): mixed
{
    return Flowpipe::make()
        ->send(['email' => 'jane@example.com', 'password' => $password])
        ->rateLimit('login', 3, 1, fn (array $payload): string => $payload['email'])
        ->through([$check])
        ->thenReturn();
}

test('attempts that end with an exception are counted', function () {
    $checked = 0;
    $check = function (array $payload, Closure $next) use (&$checked) {
        $checked++;
        throw new RuntimeException('Invalid credentials');
    };

    for ($i = 0; $i < 3; $i++) {
        expect(fn () => rateLimitedLogin("guess-{$i}", $check))->toThrow(RuntimeException::class, 'Invalid credentials');
    }

    expect(fn () => rateLimitedLogin('guess-4', $check))->toThrow(ThrottleRequestsException::class);
    expect($checked)->toBe(3);
});

test('successful attempts are counted and the limit is enforced', function () {
    $checked = 0;
    $check = function (array $payload, Closure $next) use (&$checked) {
        $checked++;

        return $next('ok');
    };

    expect(rateLimitedLogin('a', $check))->toBe('ok')
        ->and(rateLimitedLogin('b', $check))->toBe('ok')
        ->and(rateLimitedLogin('c', $check))->toBe('ok');

    expect(fn () => rateLimitedLogin('d', $check))->toThrow(ThrottleRequestsException::class, 'Rate limit exceeded');
    expect($checked)->toBe(3);
});

test('an attempt started while another one is running is counted', function () {
    $checked = 0;
    $nested = null;

    $step = new RateLimitStep('report', 1, 1, fn (): string => 'global');

    $run = function () use ($step, &$checked, &$nested) {
        return $step->handle('payload', function ($payload) use (&$checked, &$nested) {
            $checked++;
            if ($nested !== null) {
                $inner = $nested;
                $nested = null;
                $inner();
            }

            return $payload;
        });
    };

    $nested = $run;

    expect($run)->toThrow(ThrottleRequestsException::class);
    expect($checked)->toBe(1);
});

test('the counter is reset after the decay period', function () {
    $step = new RateLimitStep('report', 1, 1, fn (): string => 'global');

    expect($step->handle('x', fn ($p) => $p))->toBe('x');
    expect(fn () => $step->handle('x', fn ($p) => $p))->toThrow(ThrottleRequestsException::class);

    $this->travel(61)->seconds();

    expect($step->handle('x', fn ($p) => $p))->toBe('x');
});
