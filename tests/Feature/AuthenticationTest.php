<?php

declare(strict_types=1);

use Beziworld\Ups\Exceptions\ApiException;
use Beziworld\Ups\Exceptions\AuthenticationException;
use Beziworld\Ups\Facades\Ups;
use Beziworld\Ups\Tests\TestCase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('requests a client credentials token with basic auth and the merchant id', function (): void {
    $this->fakeUps();

    expect(Ups::accessToken())->toBe('token-1');

    Http::assertSent(fn(Request $request): bool => $request->url() === TestCase::HOST . '/security/v1/oauth/token'
        && $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Basic ' . base64_encode('client-id:client-secret'))
        && $request->hasHeader('x-merchant-id', 'A1B2C3')
        && $request->body() === 'grant_type=client_credentials');
});

it('caches the token between clients', function (): void {
    $this->fakeUps();

    Ups::accessToken();
    Ups::purge();
    Ups::accessToken();

    Http::assertSentCount(1);
});

it('raises an authentication exception with the UPS error codes', function (): void {
    Http::fake([TestCase::HOST . '/security/v1/oauth/token' => Http::response(['response' => ['errors' => [['code' => '10401', 'message' => 'ClientId is Invalid']]]], 401)]);

    try {
        Ups::accessToken();
        $this->fail('Expected an exception.');
    } catch (AuthenticationException $exception) {
        expect($exception->httpStatus())->toBe(401)
            ->and($exception->errors())->toBe([['code' => '10401', 'message' => 'ClientId is Invalid']])
            ->and($exception->getMessage())->toContain('10401 ClientId is Invalid');
    }
});

it('reports the token quota as a rate limit', function (): void {
    Http::fake([TestCase::HOST . '/security/v1/oauth/token' => Http::response(['response' => ['errors' => [['code' => '10429', 'message' => 'Quota Limit Exceeded']]]], 429, ['Retry-After' => '30'])]);

    try {
        Ups::accessToken();
        $this->fail('Expected an exception.');
    } catch (ApiException $exception) {
        expect($exception->isRateLimited())->toBeTrue()->and($exception->retryAfter())->toBe(30);
    }
});

it('repeats a request once with a new token after HTTP 401', function (): void {
    Http::fake([
        TestCase::HOST . '/security/v1/oauth/token' => Http::sequence()->push(['access_token' => 'old', 'expires_in' => '14399'])->push(['access_token' => 'new', 'expires_in' => '14399']),
        TestCase::API . '/shipments/v2409/void/*' => Http::sequence()
            ->push(['response' => ['errors' => [['code' => '250002', 'message' => 'Invalid Authentication Information.']]]], 401)
            ->push(TestCase::fixture('void')),
    ]);

    expect(Ups::voidShipment('1Z12345E6605272234')->voided)->toBeTrue();

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), '/void/') && $request->hasHeader('Authorization', 'Bearer new'));
});

it('sends the transaction headers with every API call', function (): void {
    $this->fakeUps([TestCase::API . '/track/*' => Http::response(TestCase::fixture('track'))]);

    Ups::track('1Z12345E6605272234');

    Http::assertSent(fn(Request $request): bool => str_contains($request->url(), '/track/v1/details/')
        && $request->hasHeader('Authorization', 'Bearer token-1')
        && strlen($request->header('transId')[0] ?? '') === 32
        && $request->hasHeader('transactionSrc', 'beziworld-laravel-ups'));
});
