<?php
// SPDX-License-Identifier: BSD-3-Clause
// Copyright (c) 2026 WebTigers. Tiger™ and WebTigers™ are trademarks of WebTigers.

namespace TigerRevSlider\Tests\Support;

use PHPUnit\Framework\TestCase;
use Revslider_Anywhere;
use Tiger_Model_Config;
use Tiger_Model_Table;
use Zend_Auth;
use Zend_Auth_Storage_NonPersistent;
use Zend_Config;
use Zend_Db;
use Zend_Db_Adapter_Abstract;
use Zend_Db_Table_Abstract;
use Zend_Registry;

/**
 * Base for TigerRevSlider tests that need core's real `config` table (the connection lives in one config
 * row). The table is built once per process from tiger-core's OWN migration, after dropping any previous
 * copy. Each test runs in a transaction rolled back in tearDown. A test crypto key is set, and SR
 * Anywhere is replaced by a scripted fake (`$this->sr`) — no network.
 *
 * Self-skips when TIGER_TEST_DB_NAME is unset. NEVER point TIGER_TEST_DB_* at a real database — setUp
 * DROPS the `config` table.
 */
abstract class IntegrationTestCase extends TestCase
{
    private const CORE_MIGRATIONS = ['0009_create_config.php'];

    private static ?Zend_Db_Adapter_Abstract $sharedDb = null;
    private static bool $schemaReady = false;

    protected Zend_Db_Adapter_Abstract $db;

    /** @var array<string, array{0:int,1:mixed}> "METHOD path" => [status, body] the fake SR answers */
    protected array $routes = [];

    /** @var list<array{method:string,url:string,headers:array,body:?string}> every call the fake received */
    protected array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $name = getenv('TIGER_TEST_DB_NAME');
        if ($name === false || $name === '') {
            $this->markTestSkipped('Integration DB not configured (set TIGER_TEST_DB_NAME to run).');
        }
        $this->db = self::adapter((string) $name);
        $this->ensureSchema();

        Zend_Registry::set('Zend_Config', new Zend_Config(['tiger' => ['crypto' => ['key' => base64_encode(str_repeat('k', 32))]]]));
        Zend_Auth::getInstance()->setStorage(new Zend_Auth_Storage_NonPersistent());
        Tiger_Model_Table::setActor(null);
        Tiger_Model_Table::setOrg('');
        Tiger_Model_Config::resetCache();

        $this->routes = [];
        $this->calls  = [];
        Revslider_Anywhere::$orgId     = null;
        Revslider_Anywhere::$transport = function ($method, $url, $headers, $body) {
            $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];
            $path = (string) parse_url($url, PHP_URL_PATH);
            $r = $this->routes[$method . ' ' . $path] ?? [404, ['error' => 'not_found']];
            if (is_callable($r)) { $r = $r($body, $headers); }
            return [$r[0], is_string($r[1]) ? $r[1] : json_encode($r[1])];
        };
        $this->db->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (isset($this->db)) {
            try { $this->db->rollBack(); } catch (\Throwable $e) { /* closed */ }
        }
        Revslider_Anywhere::$transport = null;
        Revslider_Anywhere::$orgId     = null;
        Zend_Auth::getInstance()->clearIdentity();
        Zend_Registry::getInstance()->offsetExists('Zend_Config') && Zend_Registry::getInstance()->offsetUnset('Zend_Config');
        Tiger_Model_Config::resetCache();
        parent::tearDown();
    }

    /** A signed-in identity carrying an org (what settingScope reads). */
    protected function login(string $orgId, string $role = 'admin'): void
    {
        Zend_Auth::getInstance()->getStorage()->write((object) ['org_id' => $orgId, 'user_id' => 'user-1', 'role' => $role]);
    }

    /** The raw stored config value for a key at a scope (to prove what is — and isn't — written). */
    protected function stored(string $scope, string $sid, string $key): ?string
    {
        $v = $this->db->fetchOne('SELECT config_value FROM `config` WHERE scope = ? AND scope_id = ? AND config_key = ? AND deleted = 0', [$scope, $sid, $key]);
        return $v === false ? null : (string) $v;
    }

    /** The calls the fake received, as "METHOD path". */
    protected function callPaths(): array
    {
        return array_map(static fn ($c) => $c['method'] . ' ' . parse_url($c['url'], PHP_URL_PATH), $this->calls);
    }

    private static function adapter(string $name): Zend_Db_Adapter_Abstract
    {
        if (self::$sharedDb === null) {
            $cfg = [
                'dbname'   => $name,
                'username' => getenv('TIGER_TEST_DB_USER') ?: 'root',
                'password' => getenv('TIGER_TEST_DB_PASS') ?: '',
                'charset'  => 'utf8mb4',
            ];
            $socket = getenv('TIGER_TEST_DB_SOCKET');
            if ($socket) {
                $cfg['unix_socket'] = $socket;
            } else {
                $cfg['host'] = getenv('TIGER_TEST_DB_HOST') ?: '127.0.0.1';
                $cfg['port'] = (int) (getenv('TIGER_TEST_DB_PORT') ?: 3306);
            }
            self::$sharedDb = Zend_Db::factory('Pdo_Mysql', $cfg);
            Zend_Db_Table_Abstract::setDefaultAdapter(self::$sharedDb);
            Zend_Registry::set('Zend_Db', self::$sharedDb);
        }
        return self::$sharedDb;
    }

    private function ensureSchema(): void
    {
        if (self::$schemaReady) { return; }
        $migrations = [];
        foreach (self::CORE_MIGRATIONS as $file) {
            $migrations[] = require TIGER_CORE_PATH . '/migrations/' . $file;
        }
        foreach (array_reverse($migrations) as $m) {
            foreach ($m['down'] as $sql) { try { $this->db->query($sql); } catch (\Throwable $e) { /* not there */ } }
        }
        foreach ($migrations as $m) {
            foreach ($m['up'] as $sql) { $this->db->query($sql); }
        }
        self::$schemaReady = true;
    }
}
