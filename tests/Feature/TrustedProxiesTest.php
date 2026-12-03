<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Route::get('test/ip', fn (Request $request) => $request->ip());
});

afterEach(function () {
    Request::setTrustedProxies([], -1);
});

it('takes the client IP from a proxy it trusts', function () {
    config(['trustedproxy.proxies' => '173.245.48.0/20, 10.0.0.5']);

    $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.10'])
        ->withHeader('X-Forwarded-For', '198.51.100.7')
        ->get('test/ip')
        ->assertContent('198.51.100.7');
});

it('ignores the forwarded IP from anyone else, so a script cannot dodge the limits by IP', function (?string $proxies) {
    config(['trustedproxy.proxies' => $proxies]);

    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
        ->withHeader('X-Forwarded-For', '203.0.113.1')
        ->get('test/ip')
        ->assertContent('198.51.100.9');
})->with([
    'no proxy configured' => null,
    'a request from outside the proxies' => '173.245.48.0/20',
]);
