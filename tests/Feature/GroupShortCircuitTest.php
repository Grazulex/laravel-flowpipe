<?php

declare(strict_types=1);

use Grazulex\LaravelFlowpipe\Flowpipe;

beforeEach(function () {
    Flowpipe::clearGroups();
});

afterEach(function () {
    Flowpipe::clearGroups();
});

test('a step that does not call $next stops the group and the rest of the flow', function () {
    $ran = [];

    Flowpipe::group('admin-only', [
        function (array $payload, Closure $next) use (&$ran) {
            $ran[] = 'check';

            return $payload['role'] === 'admin' ? $next($payload) : ['error' => 'forbidden'];
        },
        function (array $payload, Closure $next) use (&$ran) {
            $ran[] = 'purge';

            return $next($payload);
        },
    ]);

    $result = Flowpipe::make()
        ->send(['role' => 'guest'])
        ->useGroup('admin-only')
        ->through([function ($payload, Closure $next) use (&$ran) {
            $ran[] = 'after-group';

            return $next($payload);
        }])
        ->thenReturn();

    expect($result)->toBe(['error' => 'forbidden'])
        ->and($ran)->toBe(['check']);
});

test('the group runs every step and continues the flow when each step calls $next', function () {
    $ran = [];

    Flowpipe::group('admin-only', [
        function (array $payload, Closure $next) use (&$ran) {
            $ran[] = 'check';

            return $payload['role'] === 'admin' ? $next($payload) : ['error' => 'forbidden'];
        },
        function (array $payload, Closure $next) use (&$ran) {
            $ran[] = 'purge';

            return $next($payload + ['purged' => true]);
        },
    ]);

    $result = Flowpipe::make()
        ->send(['role' => 'admin'])
        ->useGroup('admin-only')
        ->through([fn ($payload, Closure $next) => $next($payload + ['after' => true])])
        ->thenReturn();

    expect($result)->toBe(['role' => 'admin', 'purged' => true, 'after' => true])
        ->and($ran)->toBe(['check', 'purge']);
});

test('a group used inside a nested flow stops that nested flow', function () {
    Flowpipe::group('stopper', [
        fn ($payload, Closure $next) => 'stopped',
        fn ($payload, Closure $next) => $next('not reached'),
    ]);

    $result = Flowpipe::make()
        ->send('start')
        ->nested(['stopper', fn ($payload, Closure $next) => $next($payload.'-nested')])
        ->through([fn ($payload, Closure $next) => $next($payload.'-outer')])
        ->thenReturn();

    expect($result)->toBe('stopped-outer');
});
