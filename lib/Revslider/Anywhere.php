<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.
/**
 * Revslider_Anywhere — this site's OWN connection to its owner's SR Anywhere account.
 *
 * The site owner signs up with SR Anywhere themselves and connects THIS site to THEIR account, exactly as
 * SR's own WordPress/Drupal/TYPO3 connectors do. WebTigers is never in between: no shared account, no proxy,
 * no relay — the site calls SR Anywhere's connector API directly with the owner's grant, and visitors load
 * modules straight from SR's delivery host. The connection only READS (`modules:read`): it lists the owner's
 * modules so an admin can pick one instead of copying keys. Placing a module never needs it.
 *
 * Two ways to connect (SR's connector contract):
 *   - OAuth 2.1 with PKCE, a public client that registers itself (dynamic client registration) — one click,
 *     needs an https return address;
 *   - a pasted connection key (`sra_con_…`), made in SR Anywhere → Settings → Connections.
 *
 * Storage: ONE config row per site (the caller's org tier, TIGER-511), the whole record sealed with
 * Tiger_Crypto. Without a crypto key the module refuses to connect rather than store a token in clear.
 *
 * Transport is one seam (`$transport`) so tests run without the network.
 *
 * @api
 */
class Revslider_Anywhere
{
    const API      = 'https://anywhere.sliderrevolution.com';
    const PORTAL   = 'https://anywhere.sliderrevolution.com/portal/';
    /** Where a new owner makes their (free) account — linked from the admin page, opens in a new tab. */
    const SIGNUP   = 'https://anywhere.sliderrevolution.com/portal/login?signup=1&plan=free';
    const PRICING  = 'https://anywhere.sliderrevolution.com/pricing';
    const SCOPE    = 'modules:read offline_access';

    const CONFIG_CONNECTION = 'tiger.revslider.connection';   // sealed JSON record
    const CONFIG_CLIENT     = 'tiger.revslider.oauth_client'; // public client registration (not a secret)

    /** A connection key made in SR Anywhere → Settings → Connections. */
    const CONNECTION_KEY_PATTERN = '/^sra_con_[a-z0-9]{16,64}$/';
    /** A module's / page's id in the connector API. */
    const MODULE_ID_PATTERN = '/^[a-z]{1,4}_[A-Za-z0-9_-]{1,64}$/';

    /** @var callable|null fn(string $method, string $url, array $headers, ?string $body): array{0:int,1:string} */
    public static $transport = null;

    /** @var string|null org override (tests / CLI); null = the caller's org */
    public static $orgId = null;

    // ------------------------------------------------------------------ the connection record

    /** @return array{0:string,1:string} [scope, scopeId] for this site's settings */
    protected static function _scope()
    {
        return Tiger_Model_Config::settingScope(self::$orgId);
    }

    /** @return array|null the decrypted connection record, or null when not connected / unreadable */
    public static function connection()
    {
        [$scope, $sid] = self::_scope();
        $blob = (new Tiger_Model_Config())->get($scope, $sid, self::CONFIG_CONNECTION);
        if (!is_string($blob) || $blob === '') { return null; }
        try {
            $rec = json_decode(Tiger_Crypto::decrypt($blob), true);
        } catch (Throwable $e) {
            return null;   // a rotated-away key or a damaged row reads as "not connected"
        }
        return (is_array($rec) && !empty($rec['token'])) ? $rec : null;
    }

    /** @return bool */
    public static function isConnected()
    {
        return self::connection() !== null;
    }

    /** Whether this server can keep a token safely. */
    public static function canStore()
    {
        return class_exists('Tiger_Crypto') && Tiger_Crypto::isConfigured();
    }

    /** @param array $rec */
    protected static function _store(array $rec)
    {
        if (!self::canStore()) {
            throw new RuntimeException('revslider.error.no_crypto');
        }
        [$scope, $sid] = self::_scope();
        (new Tiger_Model_Config())->set($scope, $sid, self::CONFIG_CONNECTION, (string) Tiger_Crypto::encrypt(json_encode($rec)));
    }

    /** Forget the connection on this site (placed modules keep playing — they never needed it). */
    protected static function _forget()
    {
        [$scope, $sid] = self::_scope();
        (new Tiger_Model_Config())->forget($scope, $sid, self::CONFIG_CONNECTION);
    }

    // ------------------------------------------------------------------ connect / disconnect

    /**
     * Connect with a pasted connection key: checked against SR Anywhere before anything is stored.
     *
     * @param string $key
     * @return array{ok:bool, error?:string, account?:array}
     */
    public static function connectWithKey($key)
    {
        $key = trim((string) $key);
        if (preg_match(self::CONNECTION_KEY_PATTERN, $key) !== 1) {
            return ['ok' => false, 'error' => 'revslider.error.key_shape'];
        }
        if (!self::canStore()) { return ['ok' => false, 'error' => 'revslider.error.no_crypto']; }
        [$status, $account] = self::_get($key, '/api/connect/account');
        if ($status === 401 || $status === 403) { return ['ok' => false, 'error' => 'revslider.error.key_refused']; }
        if ($status !== 200 || !is_array($account)) { return ['ok' => false, 'error' => 'revslider.error.unreachable']; }

        self::_store(self::_record(['kind' => 'key', 'token' => $key], $account));
        return ['ok' => true, 'account' => self::account($account)];
    }

    /**
     * Start the OAuth flow: register this site's public client once, then the authorize URL. The caller keeps
     * `state` + `verifier` in the admin's session and redirects to `url`.
     *
     * @param string $redirectUri the https return address (`…/revslider/admin/callback`)
     * @return array{ok:bool, error?:string, url?:string, state?:string, verifier?:string}
     */
    public static function startOauth($redirectUri)
    {
        if (!self::oauthAvailable($redirectUri)) { return ['ok' => false, 'error' => 'revslider.error.needs_https']; }
        if (!self::canStore()) { return ['ok' => false, 'error' => 'revslider.error.no_crypto']; }
        $client = self::_client($redirectUri);
        if ($client === null) { return ['ok' => false, 'error' => 'revslider.error.unreachable']; }

        $state    = self::_b64(random_bytes(24));
        $verifier = self::_b64(random_bytes(48));
        $url = self::API . '/api/oauth/authorize?' . http_build_query([
            'response_type'         => 'code',
            'client_id'             => $client['client_id'],
            'redirect_uri'          => $redirectUri,
            'scope'                 => self::SCOPE,
            'state'                 => $state,
            'code_challenge'        => self::_b64(hash('sha256', $verifier, true)),
            'code_challenge_method' => 'S256',
            'resource'              => self::API . '/api/connect',
        ], '', '&', PHP_QUERY_RFC3986);
        return ['ok' => true, 'url' => $url, 'state' => $state, 'verifier' => $verifier];
    }

    /**
     * Finish the OAuth flow: exchange the code (PKCE) and keep the tokens.
     *
     * @return array{ok:bool, error?:string}
     */
    public static function finishOauth($code, $verifier, $redirectUri)
    {
        $client = self::_client($redirectUri, false);
        if ($client === null || (string) $code === '' || (string) $verifier === '') {
            return ['ok' => false, 'error' => 'revslider.error.expired'];
        }
        [$status, $tokens] = self::_token([
            'grant_type'    => 'authorization_code',
            'code'          => (string) $code,
            'redirect_uri'  => $redirectUri,
            'client_id'     => $client['client_id'],
            'code_verifier' => (string) $verifier,
            'resource'      => self::API . '/api/connect',
        ]);
        if ($status !== 200 || empty($tokens['access_token']) || empty($tokens['refresh_token'])) {
            if (($tokens['error'] ?? '') === 'invalid_client') { self::_forgetClient(); }
            return ['ok' => false, 'error' => 'revslider.error.code_refused'];
        }
        [$s, $account] = self::_get((string) $tokens['access_token'], '/api/connect/account');
        if ($s !== 200 || !is_array($account)) { return ['ok' => false, 'error' => 'revslider.error.unreachable']; }

        self::_store(self::_record([
            'kind'       => 'oauth',
            'token'      => (string) $tokens['access_token'],
            'refresh'    => (string) $tokens['refresh_token'],
            'expires_at' => time() + max(60, (int) ($tokens['expires_in'] ?? 3600)),
            'client_id'  => $client['client_id'],
        ], $account));
        return ['ok' => true];
    }

    /**
     * Disconnect this site. An OAuth grant is ended at SR Anywhere too (best effort); a pasted key is removed
     * by the owner in SR Anywhere → Settings → Connections.
     *
     * @return array{ok:bool, revoked:bool}
     */
    public static function disconnect()
    {
        $rec     = self::connection();
        $revoked = false;
        if ($rec && ($rec['kind'] ?? '') === 'oauth' && !empty($rec['refresh'])) {
            [$status] = self::_send('POST', self::API . '/api/oauth/revoke', ['Accept: application/json'], http_build_query([
                'token'           => $rec['refresh'],
                'token_type_hint' => 'refresh_token',
                'client_id'       => (string) ($rec['client_id'] ?? ''),
            ]), 'application/x-www-form-urlencoded');
            $revoked = $status >= 200 && $status < 300;
        }
        self::_forget();
        return ['ok' => true, 'revoked' => $revoked];
    }

    /** OAuth needs an https return address (or a loopback host while developing). */
    public static function oauthAvailable($redirectUri)
    {
        $p = parse_url((string) $redirectUri);
        if (!is_array($p) || empty($p['host'])) { return false; }
        if (strtolower($p['scheme'] ?? '') === 'https') { return true; }
        return in_array(strtolower($p['host']), ['127.0.0.1', 'localhost', '[::1]'], true);
    }

    // ------------------------------------------------------------------ reads

    /**
     * The account summary (plan, watermark, usage) with portal links only.
     *
     * @param array|null $raw a fresh /api/connect/account answer, or null to fetch one
     * @return array|null
     */
    public static function account($raw = null)
    {
        if ($raw === null) {
            [$status, $raw] = self::_authed('/api/connect/account');
            if ($status !== 200 || !is_array($raw)) { return null; }
        }
        $links = [];
        foreach ((array) ($raw['links'] ?? []) as $name => $url) {
            if (is_string($name) && self::isPortalUrl($url)) { $links[preg_replace('/[^a-z0-9_]/', '', strtolower($name))] = $url; }
        }
        $ints = static function ($a) {
            $out = [];
            foreach ((array) $a as $k => $v) { if (is_string($k) && is_numeric($v)) { $out[$k] = (int) $v; } }
            return $out;
        };
        return [
            'plan'      => is_string($raw['plan'] ?? null) ? preg_replace('/[^a-z0-9_-]/', '', strtolower($raw['plan'])) : '',
            'status'    => is_string($raw['status'] ?? null) ? preg_replace('/[^a-z0-9_-]/', '', strtolower($raw['status'])) : '',
            'watermark' => !empty($raw['watermark']),
            'limits'    => $ints($raw['limits'] ?? []),
            'used'      => $ints($raw['used'] ?? []),
            'links'     => $links,
        ];
    }

    /**
     * The owner's modules and pages, trimmed to what the picker needs, every URL checked.
     *
     * @return array{ok:bool, error?:string, modules?:array, pages?:array}
     */
    public static function modules()
    {
        [$status, $raw] = self::_authed('/api/connect/modules');
        if ($status === 401) { return ['ok' => false, 'error' => 'revslider.error.not_connected']; }
        if ($status !== 200 || !is_array($raw)) { return ['ok' => false, 'error' => 'revslider.error.unreachable']; }
        $map = static function ($list) {
            return array_values(array_filter(array_map([self::class, 'item'], is_array($list) ? $list : [])));
        };
        return ['ok' => true, 'modules' => $map($raw['modules'] ?? []), 'pages' => $map($raw['pages'] ?? [])];
    }

    /**
     * One list entry, sanitised: plain-text name, known status, a key only when well-formed, links only to
     * SR's portal, a thumbnail only from SR's delivery host.
     *
     * @param mixed $m
     * @return array|null
     */
    public static function item($m)
    {
        if (!is_array($m) || !is_string($m['id'] ?? null) || preg_match(self::MODULE_ID_PATTERN, $m['id']) !== 1) { return null; }
        $links = [];
        foreach (['preview', 'publish', 'edit'] as $name) {
            if (isset($m['links'][$name]) && self::isPortalUrl($m['links'][$name])) { $links[$name] = $m['links'][$name]; }
        }
        $key = (isset($m['embedKey']) && Revslider_Embed::isKey($m['embedKey'])) ? $m['embedKey'] : '';
        return [
            'id'        => $m['id'],
            'name'      => is_string($m['name'] ?? null) ? trim(strip_tags($m['name'])) : '',
            'kind'      => ($m['kind'] ?? '') === 'page' ? 'page' : 'module',
            'status'    => in_array($m['status'] ?? '', ['draft', 'changed', 'published'], true) ? $m['status'] : 'draft',
            'thumb'     => (isset($m['thumb']) && self::isDeliveryUrl($m['thumb'])) ? $m['thumb'] : '',
            'embedKey'  => $key,
            'shortcode' => Revslider_Embed::shortcode($key),
            'updatedAt' => (int) ($m['updatedAt'] ?? 0),
            'links'     => $links,
        ];
    }

    /** https on SR's portal host only (links we offer an admin). */
    public static function isPortalUrl($url)
    {
        $p = self::_cleanParts($url);
        return $p !== null && $p['scheme'] === 'https' && $p['host'] === 'anywhere.sliderrevolution.com' && $p['port'] === null;
    }

    /** https on SR's delivery host only (anything a browser loads). */
    public static function isDeliveryUrl($url)
    {
        $p = self::_cleanParts($url);
        return $p !== null && $p['scheme'] === 'https' && $p['host'] === 'embed.sliderrevolution.com' && $p['port'] === null;
    }

    // ------------------------------------------------------------------ internals

    /** A connection record from the token fields + the account answer. */
    protected static function _record(array $fields, array $account)
    {
        $who = (isset($account['account']) && is_array($account['account'])) ? $account['account'] : [];
        return $fields + [
            'account_id'   => is_string($who['id'] ?? null) ? $who['id'] : '',
            'owner'        => (is_string($who['owner'] ?? null) && filter_var($who['owner'], FILTER_VALIDATE_EMAIL)) ? $who['owner'] : '',
            'connected_at' => time(),
        ];
    }

    /** A GET with the stored connection, refreshing an OAuth token once when needed. */
    protected static function _authed($path)
    {
        $rec = self::connection();
        if ($rec === null) { return [401, null]; }
        if (($rec['kind'] ?? '') === 'oauth' && (int) ($rec['expires_at'] ?? 0) <= time() + 60) {
            $rec = self::_refresh($rec);
            if ($rec === null) { return [401, null]; }
        }
        $answer = self::_get((string) $rec['token'], $path);
        if ($answer[0] === 401 && ($rec['kind'] ?? '') === 'oauth') {
            $rec = self::_refresh($rec);
            if ($rec === null) { return [401, null]; }
            $answer = self::_get((string) $rec['token'], $path);
        }
        return $answer;
    }

    /** Refresh an OAuth grant; an ended grant forgets the connection. */
    protected static function _refresh(array $rec)
    {
        if (empty($rec['refresh'])) { return null; }
        [$status, $tokens] = self::_token([
            'grant_type'    => 'refresh_token',
            'refresh_token' => (string) $rec['refresh'],
            'client_id'     => (string) ($rec['client_id'] ?? ''),
            'resource'      => self::API . '/api/connect',
        ]);
        if ($status !== 200 || empty($tokens['access_token'])) {
            if (($tokens['error'] ?? '') === 'invalid_grant') { self::_forget(); }
            return null;
        }
        $rec['token']      = (string) $tokens['access_token'];
        $rec['refresh']    = !empty($tokens['refresh_token']) ? (string) $tokens['refresh_token'] : $rec['refresh'];
        $rec['expires_at'] = time() + max(60, (int) ($tokens['expires_in'] ?? 3600));
        self::_store($rec);
        return $rec;
    }

    /** This site's registered public client (registered when missing, moved, or older than 170 days). */
    protected static function _client($redirectUri, $register = true)
    {
        [$scope, $sid] = self::_scope();
        $cfg  = new Tiger_Model_Config();
        $kept = json_decode((string) $cfg->get($scope, $sid, self::CONFIG_CLIENT), true);
        if (is_array($kept) && !empty($kept['client_id']) && ($kept['redirect_uri'] ?? '') === $redirectUri
            && time() - (int) ($kept['registered_at'] ?? 0) < 170 * 86400) {
            return $kept;
        }
        if (!$register) { return null; }
        $site = class_exists('Tiger_Model_Config') ? trim((string) Tiger_Model_Config::currentValue('tiger.site.name', '')) : '';
        $p    = parse_url($redirectUri);
        [$status, $body] = self::_json('POST', self::API . '/api/oauth/register', [
            'client_name'                => $site !== '' ? $site : (string) ($p['host'] ?? 'Tiger site'),
            'client_uri'                 => ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '') . '/',
            'redirect_uris'              => [$redirectUri],
            'token_endpoint_auth_method' => 'none',
            'grant_types'                => ['authorization_code', 'refresh_token'],
            'response_types'             => ['code'],
            'scope'                      => self::SCOPE,
        ]);
        if ($status < 200 || $status >= 300 || !is_string($body['client_id'] ?? null) || $body['client_id'] === '') { return null; }
        $client = ['client_id' => $body['client_id'], 'redirect_uri' => $redirectUri, 'registered_at' => time()];
        $cfg->set($scope, $sid, self::CONFIG_CLIENT, json_encode($client));
        return $client;
    }

    protected static function _forgetClient()
    {
        [$scope, $sid] = self::_scope();
        (new Tiger_Model_Config())->forget($scope, $sid, self::CONFIG_CLIENT);
    }

    protected static function _get($token, $path)
    {
        [$status, $body] = self::_send('GET', self::API . $path, ['Authorization: Bearer ' . $token, 'Accept: application/json'], null);
        $json = json_decode($body, true);
        return [$status, is_array($json) ? $json : null];
    }

    protected static function _token(array $form)
    {
        [$status, $body] = self::_send('POST', self::API . '/api/oauth/token', ['Accept: application/json'],
            http_build_query($form), 'application/x-www-form-urlencoded');
        $json = json_decode($body, true);
        return [$status, is_array($json) ? $json : []];
    }

    protected static function _json($method, $url, array $payload)
    {
        [$status, $body] = self::_send($method, $url, ['Accept: application/json'], json_encode($payload), 'application/json');
        $json = json_decode($body, true);
        return [$status, is_array($json) ? $json : []];
    }

    /** @return array{0:int,1:string} status (0 = unreachable) and body */
    protected static function _send($method, $url, array $headers, $body, $contentType = null)
    {
        if ($contentType !== null) { $headers[] = 'Content-Type: ' . $contentType; }
        if (self::$transport !== null) {
            $r = call_user_func(self::$transport, $method, $url, $headers, $body);
            return [(int) ($r[0] ?? 0), (string) ($r[1] ?? '')];
        }
        if (!function_exists('curl_init')) { return [0, '']; }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,   // never carry a token to another address
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
        ]);
        if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, $body); }
        $out    = curl_exec($ch);
        $status = $out === false ? 0 : (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        return [$status, $out === false ? '' : (string) $out];
    }

    protected static function _cleanParts($url)
    {
        if (!is_string($url) || $url === '' || preg_match('/[\x5c\s\x00-\x1f\x7f]/', $url)) { return null; }
        $p = parse_url($url);
        if (!is_array($p) || empty($p['host']) || empty($p['scheme']) || isset($p['user']) || isset($p['pass'])) { return null; }
        return ['scheme' => strtolower($p['scheme']), 'host' => strtolower($p['host']), 'port' => isset($p['port']) ? (int) $p['port'] : null];
    }

    protected static function _b64($raw)
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }
}
