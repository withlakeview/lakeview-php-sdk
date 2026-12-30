<?php

declare(strict_types=1);

use Lakeview\Sdk\Data\WireAttributes;

$wire = new WireAttributes([
    'null' => null,
    'zero' => 0,
    'empty' => '',
    'false' => false,
    'numeric' => '12',
    'text' => 'abc',
    'list' => [1, 'b'],
]);

it('reads each wire value the way the Data classes cast it', function (string $method, string $key, mixed $expected) use ($wire): void {
    expect($wire->{$method}($key))->toBe($expected);
})->with([
    'zero string' => ['string', 'zero', '0'],
    'false string' => ['string', 'false', ''],
    'numeric int' => ['int', 'numeric', 12],
    'text int' => ['int', 'text', 0],
    'zero bool' => ['bool', 'zero', false],
    'empty bool' => ['bool', 'empty', false],
    'text bool' => ['bool', 'text', true],
    'absent nullable string' => ['nullableString', 'absent', null],
    'null nullable string' => ['nullableString', 'null', null],
    'zero nullable string' => ['nullableString', 'zero', '0'],
    'empty nullable string' => ['nullableString', 'empty', ''],
    'false nullable string' => ['nullableString', 'false', ''],
    'absent nullable int' => ['nullableInt', 'absent', null],
    'zero nullable int' => ['nullableInt', 'zero', 0],
    'empty nullable int' => ['nullableInt', 'empty', 0],
    'numeric nullable int' => ['nullableInt', 'numeric', 12],
    'absent nullable float' => ['nullableFloat', 'absent', null],
    'zero nullable float' => ['nullableFloat', 'zero', 0.0],
    'null nullable bool' => ['nullableBool', 'null', null],
    'false nullable bool' => ['nullableBool', 'false', false],
    'zero nullable bool' => ['nullableBool', 'zero', false],
    'text nullable bool' => ['nullableBool', 'text', true],
    'string or null keeps a string' => ['stringOrNull', 'text', 'abc'],
    'string or null refuses a number' => ['stringOrNull', 'zero', null],
    'string or null refuses false' => ['stringOrNull', 'false', null],
    'text array' => ['array', 'text', ['abc']],
    'list array' => ['array', 'list', [1, 'b']],
    'text nullable array' => ['nullableArray', 'text', null],
    'null nullable array' => ['nullableArray', 'null', null],
    'list nullable array' => ['nullableArray', 'list', [1, 'b']],
    'list string list' => ['stringList', 'list', ['1', 'b']],
    'text string list' => ['stringList', 'text', ['abc']],
]);

it('reads a nested object, and an empty one when the wire sent no array', function (): void {
    $wire = new WireAttributes(['cost' => ['amount' => '3'], 'text' => 'abc']);

    expect($wire->object('cost')->nullableInt('amount'))->toBe(3)
        ->and($wire->object('text')->nullableInt('amount'))->toBeNull()
        ->and($wire->object('absent')->nullableInt('amount'))->toBeNull();
});

it('hands a value over uncast, and null for an absent one', function () use ($wire): void {
    expect($wire->raw('numeric'))->toBe('12')
        ->and($wire->raw('absent'))->toBeNull();
});
