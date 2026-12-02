<?php

declare(strict_types=1);

use Grazulex\LaravelFlowpipe\Flowpipe;
use Grazulex\LaravelFlowpipe\Tracer\DatabaseTracer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config(['database.default' => 'testing']);
    DatabaseTracer::createTable();
});

afterEach(function () {
    Schema::dropIfExists('flowpipe_traces');
});

function traceOnce(mixed $payload): object
{
    Flowpipe::database()
        ->send($payload)
        ->through([fn ($p, $next) => $next($p)])
        ->thenReturn();

    return DB::table('flowpipe_traces')->latest('id')->first();
}

test('sensitive keys are redacted at any depth', function () {
    $row = traceOnce([
        'email' => 'jane@example.com',
        'Password' => 'Hunter2!',
        'payment' => ['card_number' => '4111111111111111', 'amount' => 10],
        'items' => [['sku' => 'A1', 'api_key' => 'k-123']],
    ]);

    expect(json_decode($row->payload_before, true))->toBe([
        'email' => 'jane@example.com',
        'Password' => '[REDACTED]',
        'payment' => ['card_number' => '[REDACTED]', 'amount' => 10],
        'items' => [['sku' => 'A1', 'api_key' => '[REDACTED]']],
    ])
        ->and($row->payload_after)->not->toContain('Hunter2!')
        ->and($row->payload_after)->not->toContain('4111111111111111');
});

test('objects are redacted through their JSON form', function () {
    $payload = new class implements JsonSerializable
    {
        public function jsonSerialize(): array
        {
            return ['user' => ['token' => 'abc', 'name' => 'Jane'], 'meta' => new stdClass()];
        }
    };

    $row = traceOnce($payload);

    expect($row->payload_before)->toBe('{"user":{"token":"[REDACTED]","name":"Jane"},"meta":{}}');
});

test('the list of keys can be configured', function () {
    config(['flowpipe.tracing.redact' => ['iban']]);

    $row = traceOnce(['iban' => 'BE00', 'password' => 'kept']);

    expect(json_decode($row->payload_before, true))->toBe(['iban' => '[REDACTED]', 'password' => 'kept']);
});

test('an empty list stores payloads as they are', function () {
    config(['flowpipe.tracing.redact' => []]);

    $row = traceOnce(['password' => 'kept', 'list' => [1, 2.5, null, true]]);

    expect($row->payload_before)->toBe('{"password":"kept","list":[1,2.5,null,true]}');
});

test('scalar payloads are stored unchanged', function () {
    expect(traceOnce('hello')->payload_before)->toBe('hello');
});
