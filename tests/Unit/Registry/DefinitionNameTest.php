<?php

declare(strict_types=1);

use Grazulex\LaravelFlowpipe\Registry\FlowDefinitionRegistry;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    $this->registryBase = sys_get_temp_dir().'/flowpipe-names-'.uniqid();
    File::ensureDirectoryExists($this->registryBase.'/definitions/groups');
    File::ensureDirectoryExists($this->registryBase.'/definitions/billing');
    File::ensureDirectoryExists($this->registryBase.'/private');

    File::put($this->registryBase.'/private/secrets.yaml', "password: s3cr3t\n");
    File::put($this->registryBase.'/definitions/checkout.yaml', "flow: checkout\nsteps: []\n");
    File::put($this->registryBase.'/definitions/billing/invoice.yaml', "flow: invoice\nsteps: []\n");
    File::put($this->registryBase.'/definitions/groups/notify.yaml', "group: notify\nsteps: []\n");

    $this->registry = new FlowDefinitionRegistry($this->registryBase.'/definitions');
});

afterEach(function () {
    File::deleteDirectory($this->registryBase);
});

test('flow names cannot leave the definitions directory', function (string $name) {
    expect(fn () => $this->registry->get($name))->toThrow(RuntimeException::class, 'Invalid flow definition name');
})->with([
    '../private/secrets',
    'billing/../../private/secrets',
    '..\\private\\secrets',
    '/etc/hosts',
    "checkout\0",
    '',
]);

test('group names cannot leave the groups directory', function (string $name) {
    expect(fn () => $this->registry->getGroup($name))->toThrow(RuntimeException::class, 'Invalid group definition name');
})->with([
    '../../private/secrets',
    '../checkout',
]);

test('regular names and sub-directories still load', function () {
    expect($this->registry->get('checkout'))->toBe(['flow' => 'checkout', 'steps' => []])
        ->and($this->registry->get('billing/invoice'))->toBe(['flow' => 'invoice', 'steps' => []])
        ->and($this->registry->getGroup('notify'))->toBe(['group' => 'notify', 'steps' => []]);
});

test('an unknown name is still reported as not found', function () {
    expect(fn () => $this->registry->get('missing'))->toThrow(RuntimeException::class, 'Flow definition [missing] not found.');
});
