<?php

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

it('generates UUID version 7 identifiers', function () {
    $uuid = (string) Str::uuid7();

    expect($uuid)->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/');
});

it('generates UUID v7 for models using HasUuids', function () {
    $model = new class extends Model
    {
        use HasUuids;
    };

    expect($model->newUniqueId())->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-/');
});

it('uses the Europe/Paris business timezone', function () {
    expect(config('app.timezone'))->toBe('Europe/Paris');
});
