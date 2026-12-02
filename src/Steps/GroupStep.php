<?php

declare(strict_types=1);

namespace Grazulex\LaravelFlowpipe\Steps;

use Closure;
use Grazulex\LaravelFlowpipe\Contracts\FlowStep;
use Grazulex\LaravelFlowpipe\Support\FlowGroupRegistry;
use InvalidArgumentException;

/**
 * Step that executes a group of steps
 */
final class GroupStep implements FlowStep
{
    public function __construct(
        private string $groupName
    ) {}

    public function handle(mixed $payload, Closure $next): mixed
    {
        $steps = FlowGroupRegistry::get($this->groupName);

        if ($steps === []) {
            throw new InvalidArgumentException("Group '{$this->groupName}' not found or is empty");
        }

        // Chain the steps like the main flow does: a step that does not call
        // $next stops the group and the rest of the flow.
        $pipeline = array_reduce(
            array_reverse($steps),
            fn (Closure $carry, FlowStep|Closure $step): Closure => fn (mixed $data): mixed => $step instanceof Closure
                ? $step($data, $carry)
                : $step->handle($data, $carry),
            $next
        );

        return $pipeline($payload);
    }
}
