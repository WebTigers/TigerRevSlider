<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace TigerRevSlider\Tests\Integration;

use Revslider_Anywhere as Anywhere;
use TigerRevSlider\Tests\Support\IntegrationTestCase;
use Zend_Registry;

/**
 * The site's own connection to its owner's SR Anywhere account.
 *
 *   - a connection key is checked with SR Anywhere BEFORE anything is stored, and stored sealed at the
 *     caller's org — never in clear, never at another org;
 *   - OAuth registers a public client once, builds a PKCE authorize URL scoped read-only to the connector
 *     API, and on return exchanges the code for tokens;
 *   - an expired access token is refreshed once; an ended grant forgets the connection;
 *   - every call to SR carries the owner's token as a Bearer and goes only to SR's API host;
 *   - with no crypto key the module refuses to connect rather than store a token in clear.
 */
final class ConnectionTest extends IntegrationTestCase
{
    private const ORG   = '01999999-0000-7000-8000-00000000a001';
    private const OTHER = '01999999-0000-7000-8000-00000000a002';
    private const KEY   = 'sra_con_abcdefghij0123456789';
    private const CB    = 'https://site.example/revslider/admin/callback';

    private const ACCOUNT = ['account' => ['id' => 'acc_1', 'owner' => 'owner@site.example'], 'plan' => 'free',
        'status' => 'active', 'watermark' => true, 'limits' => ['modules' => 3, 'domains' => 1], 'used' => ['modules' => 1],
        'links' => ['modules' => 'https://anywhere.sliderrevolution.com/portal/modules', 'evil' => 'https://evil.example/']];

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(self::ORG);
    }

    public function testAConnectionKeyIsVerifiedThenSealedAtTheOrg(): void
    {
        $this->routes['GET /api/connect/account'] = [200, self::ACCOUNT];

        $out = Anywhere::connectWithKey(self::KEY);

        $this->assertTrue($out['ok']);
        $this->assertSame(['modules' => 'https://anywhere.sliderrevolution.com/portal/modules'], $out['account']['links'], 'foreign links dropped');
        $this->assertContains('Authorization: Bearer ' . self::KEY, $this->calls[0]['headers']);
        $this->assertStringStartsWith('https://anywhere.sliderrevolution.com/', $this->calls[0]['url']);

        $raw = $this->stored('org', self::ORG, Anywhere::CONFIG_CONNECTION);
        $this->assertNotNull($raw, 'stored at the caller org');
        $this->assertStringNotContainsString('sra_con_', $raw, 'never stored in clear');
        $this->assertNull($this->stored('global', '', Anywhere::CONFIG_CONNECTION));
        $this->assertSame(self::KEY, Anywhere::connection()['token']);
        $this->assertSame('owner@site.example', Anywhere::connection()['owner']);

        // Another org sees no connection.
        $this->login(self::OTHER);
        $this->assertFalse(Anywhere::isConnected());
    }

    public function testARefusedOrMalformedKeyStoresNothing(): void
    {
        $this->assertSame('revslider.error.key_shape', Anywhere::connectWithKey('not-a-key')['error']);
        $this->assertSame([], $this->calls, 'a malformed key never reaches SR');

        $this->routes['GET /api/connect/account'] = [401, ['error' => ['message' => 'nope']]];
        $this->assertSame('revslider.error.key_refused', Anywhere::connectWithKey(self::KEY)['error']);

        $this->routes['GET /api/connect/account'] = [0, ''];
        $this->assertSame('revslider.error.unreachable', Anywhere::connectWithKey(self::KEY)['error']);

        $this->assertNull($this->stored('org', self::ORG, Anywhere::CONFIG_CONNECTION));
    }

    public function testWithoutACryptoKeyNothingIsStored(): void
    {
        Zend_Registry::getInstance()->offsetUnset('Zend_Config');
        $this->routes['GET /api/connect/account'] = [200, self::ACCOUNT];

        $this->assertSame('revslider.error.no_crypto', Anywhere::connectWithKey(self::KEY)['error']);
        $this->assertSame([], $this->calls);
        $this->assertNull($this->stored('org', self::ORG, Anywhere::CONFIG_CONNECTION));
    }

    public function testModulesAreReadWithTheConnectionAndSanitised(): void
    {
        $this->routes['GET /api/connect/account'] = [200, self::ACCOUNT];
        Anywhere::connectWithKey(self::KEY);
        $this->routes['GET /api/connect/modules'] = [200, [
            'modules' => [
                ['id' => 'm_one', 'name' => 'Hero', 'status' => 'published', 'embedKey' => 'ek_hero12345'],
                ['id' => 'bad id!', 'name' => 'dropped'],
            ],
            'pages' => [['id' => 'grp_site', 'name' => 'Site', 'kind' => 'page', 'status' => 'published', 'embedKey' => 'gk_site12345']],
        ]];

        $out = Anywhere::modules();

        $this->assertTrue($out['ok']);
        $this->assertCount(1, $out['modules']);
        $this->assertSame('[revslider key="ek_hero12345"]', $out['modules'][0]['shortcode']);
        $this->assertSame('page', $out['pages'][0]['kind']);
        $this->assertContains('Authorization: Bearer ' . self::KEY, end($this->calls)['headers']);
    }

    public function testNotConnectedMeansNoCall(): void
    {
        $this->assertSame('revslider.error.not_connected', Anywhere::modules()['error']);
        $this->assertSame([], $this->calls);
    }

    public function testOauthRegistersOnceAndBuildsAReadOnlyPkceRequest(): void
    {
        $this->routes['POST /api/oauth/register'] = [201, ['client_id' => 'cli_123']];

        $first  = Anywhere::startOauth(self::CB);
        $second = Anywhere::startOauth(self::CB);

        $this->assertTrue($first['ok']);
        $this->assertSame(['POST /api/oauth/register'], $this->callPaths(), 'the client is registered once');
        $reg = json_decode($this->calls[0]['body'], true);
        $this->assertSame([self::CB], $reg['redirect_uris']);
        $this->assertSame('none', $reg['token_endpoint_auth_method']);

        parse_str((string) parse_url($first['url'], PHP_URL_QUERY), $q);
        $this->assertStringStartsWith('https://anywhere.sliderrevolution.com/api/oauth/authorize?', $first['url']);
        $this->assertSame('cli_123', $q['client_id']);
        $this->assertSame('modules:read offline_access', $q['scope']);
        $this->assertSame('S256', $q['code_challenge_method']);
        $this->assertSame(rtrim(strtr(base64_encode(hash('sha256', $first['verifier'], true)), '+/', '-_'), '='), $q['code_challenge']);
        $this->assertSame('https://anywhere.sliderrevolution.com/api/connect', $q['resource']);
        $this->assertNotSame($first['state'], $second['state']);
    }

    public function testOauthRefusesAPlainHttpReturnAddress(): void
    {
        $this->assertSame('revslider.error.needs_https', Anywhere::startOauth('http://site.example/cb')['error']);
        $this->assertSame([], $this->calls);
    }

    public function testFinishingOauthStoresTokensAndRefreshesWhenExpired(): void
    {
        $this->routes['POST /api/oauth/register'] = [201, ['client_id' => 'cli_123']];
        $start = Anywhere::startOauth(self::CB);

        $this->routes['POST /api/oauth/token'] = function ($body) use ($start) {
            parse_str((string) $body, $f);
            if ($f['grant_type'] === 'authorization_code') {
                $ok = $f['code'] === 'code_1' && $f['code_verifier'] === $start['verifier'] && $f['client_id'] === 'cli_123';
                return $ok ? [200, ['access_token' => 'at_1', 'refresh_token' => 'rt_1', 'expires_in' => 3600]] : [400, ['error' => 'invalid_grant']];
            }
            return $f['refresh_token'] === 'rt_1' ? [200, ['access_token' => 'at_2', 'refresh_token' => 'rt_2', 'expires_in' => 3600]] : [400, ['error' => 'invalid_grant']];
        };
        $this->routes['GET /api/connect/account'] = [200, self::ACCOUNT];

        $this->assertTrue(Anywhere::finishOauth('code_1', $start['verifier'], self::CB)['ok']);
        $rec = Anywhere::connection();
        $this->assertSame('oauth', $rec['kind']);
        $this->assertSame('at_1', $rec['token']);

        // Force expiry: the next read refreshes first, then uses the new token.
        $rec['expires_at'] = time() - 5;
        $m = new \ReflectionMethod(Anywhere::class, '_store');
        $m->invoke(null, $rec);
        $this->routes['GET /api/connect/modules'] = [200, ['modules' => [], 'pages' => []]];
        $this->calls = [];

        $this->assertTrue(Anywhere::modules()['ok']);
        $this->assertSame(['POST /api/oauth/token', 'GET /api/connect/modules'], $this->callPaths());
        $this->assertContains('Authorization: Bearer at_2', $this->calls[1]['headers']);
        $this->assertSame('rt_2', Anywhere::connection()['refresh']);
    }

    public function testAWrongVerifierIsRefused(): void
    {
        $this->routes['POST /api/oauth/register'] = [201, ['client_id' => 'cli_123']];
        Anywhere::startOauth(self::CB);
        $this->routes['POST /api/oauth/token'] = [400, ['error' => 'invalid_grant']];

        $this->assertSame('revslider.error.code_refused', Anywhere::finishOauth('code_1', 'wrong', self::CB)['error']);
        $this->assertFalse(Anywhere::isConnected());
    }

    public function testAnEndedGrantForgetsTheConnection(): void
    {
        $this->routes['POST /api/oauth/register'] = [201, ['client_id' => 'cli_123']];
        $start = Anywhere::startOauth(self::CB);
        $this->routes['POST /api/oauth/token']    = [200, ['access_token' => 'at_1', 'refresh_token' => 'rt_1', 'expires_in' => 3600]];
        $this->routes['GET /api/connect/account'] = [200, self::ACCOUNT];
        Anywhere::finishOauth('code_1', $start['verifier'], self::CB);

        $this->routes['GET /api/connect/modules'] = [401, ['error' => 'expired']];
        $this->routes['POST /api/oauth/token']    = [400, ['error' => 'invalid_grant']];

        $this->assertSame('revslider.error.not_connected', Anywhere::modules()['error']);
        $this->assertFalse(Anywhere::isConnected());
    }

    public function testDisconnectRevokesAnOauthGrantAndForgets(): void
    {
        $this->routes['POST /api/oauth/register'] = [201, ['client_id' => 'cli_123']];
        $start = Anywhere::startOauth(self::CB);
        $this->routes['POST /api/oauth/token']    = [200, ['access_token' => 'at_1', 'refresh_token' => 'rt_1', 'expires_in' => 3600]];
        $this->routes['GET /api/connect/account'] = [200, self::ACCOUNT];
        Anywhere::finishOauth('code_1', $start['verifier'], self::CB);
        $this->routes['POST /api/oauth/revoke'] = [200, []];
        $this->calls = [];

        $out = Anywhere::disconnect();

        $this->assertTrue($out['revoked']);
        parse_str((string) $this->calls[0]['body'], $f);
        $this->assertSame('rt_1', $f['token']);
        $this->assertFalse(Anywhere::isConnected());
    }

    public function testDisconnectingAKeyNeedsNoCall(): void
    {
        $this->routes['GET /api/connect/account'] = [200, self::ACCOUNT];
        Anywhere::connectWithKey(self::KEY);
        $this->calls = [];

        $this->assertFalse(Anywhere::disconnect()['revoked']);
        $this->assertSame([], $this->calls);
        $this->assertFalse(Anywhere::isConnected());
    }
}
