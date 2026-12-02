<?php

declare(strict_types=1);

namespace Grazulex\LaravelFlowpipe\Tracer;

use Grazulex\LaravelFlowpipe\Contracts\Tracer;
use Illuminate\Support\Facades\DB;
use stdClass;

final class DatabaseTracer implements Tracer
{
    /**
     * Payload keys whose values are not stored, when flowpipe.tracing.redact is not set.
     *
     * @var array<int, string>
     */
    public const DEFAULT_REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'secret',
        'client_secret',
        'token',
        'access_token',
        'refresh_token',
        'api_token',
        'api_key',
        'apikey',
        'authorization',
        'cookie',
        'card_number',
        'cvv',
        'cvc',
        'pin',
        'otp',
        'ssn',
    ];

    private const REDACTED = '[REDACTED]';

    private string $tableName;

    private string $executionId;

    public function __construct(string $tableName = 'flowpipe_traces')
    {
        $this->tableName = $tableName;
        $this->executionId = uniqid('exec_', true);
    }

    public static function createTable(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('flowpipe_traces')) {
            DB::getSchemaBuilder()->create('flowpipe_traces', function ($table): void {
                $table->id();
                $table->string('execution_id');
                $table->string('step_name');
                $table->text('payload_before')->nullable();
                $table->text('payload_after')->nullable();
                $table->float('duration_ms');
                $table->bigInteger('memory_usage');
                $table->timestamp('executed_at');
                $table->timestamps();

                $table->index(['execution_id', 'executed_at']);
            });
        }
    }

    public static function cleanup(int $daysOld = 30): int
    {
        return DB::table('flowpipe_traces')
            ->where('created_at', '<', now()->subDays($daysOld))
            ->delete();
    }

    public function trace(string $stepName, mixed $before, mixed $result, ?float $durationMs = null): void
    {
        DB::table($this->tableName)->insert([
            'execution_id' => $this->executionId,
            'step_name' => $stepName,
            'payload_before' => $this->serializePayload($before),
            'payload_after' => $this->serializePayload($result),
            'duration_ms' => $durationMs ?? 0.0,
            'memory_usage' => memory_get_usage(true),
            'executed_at' => now(),
            'created_at' => now(),
        ]);
    }

    public function getExecutionId(): string
    {
        return $this->executionId;
    }

    public function getExecutionTraces(): array
    {
        return DB::table($this->tableName)
            ->where('execution_id', $this->executionId)
            ->orderBy('created_at')
            ->get()
            ->toArray();
    }

    private function serializePayload(mixed $payload): string
    {
        if (is_scalar($payload)) {
            return (string) $payload;
        }

        $json = json_encode($payload, JSON_THROW_ON_ERROR);

        $keys = $this->redactedKeys();

        if ($keys === []) {
            return $json;
        }

        $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);

        return json_encode($this->redact($data, $keys), JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, true>
     */
    private function redactedKeys(): array
    {
        $configured = config('flowpipe.tracing.redact');
        $keys = is_array($configured) ? $configured : self::DEFAULT_REDACTED_KEYS;

        $normalized = [];

        foreach ($keys as $key) {
            if (is_string($key) && $key !== '') {
                $normalized[mb_strtolower($key)] = true;
            }
        }

        return $normalized;
    }

    /**
     * Replace the values of sensitive keys, at any depth.
     *
     * @param  array<string, true>  $keys
     */
    private function redact(mixed $data, array $keys): mixed
    {
        if ($data instanceof stdClass) {
            foreach (get_object_vars($data) as $key => $value) {
                $data->{$key} = isset($keys[mb_strtolower((string) $key)]) ? self::REDACTED : $this->redact($value, $keys);
            }

            return $data;
        }

        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = is_string($key) && isset($keys[mb_strtolower($key)]) ? self::REDACTED : $this->redact($value, $keys);
            }
        }

        return $data;
    }
}
