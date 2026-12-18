<?php

use Illuminate\Support\Facades\Route;
use Symfony\Component\Yaml\Yaml;

function documentedOperations(): array
{
    $spec = Yaml::parseFile(base_path('../docs/openapi.yaml'));
    $operations = [];

    foreach ($spec['paths'] as $path => $methods) {
        foreach (array_keys($methods) as $method) {
            $operations[] = strtoupper($method).' api/v1'.$path;
        }
    }

    sort($operations);

    return $operations;
}

it('documents exactly the /api/v1 routes', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => str_starts_with($route->uri(), 'api/v1/'))
        ->flatMap(fn ($route) => collect($route->methods())
            ->reject(fn ($method) => in_array($method, ['HEAD', 'OPTIONS'], true))
            ->map(fn ($method) => $method.' '.$route->uri()))
        ->values()->all();
    sort($routes);

    expect($routes)->toBe(documentedOperations());
});
