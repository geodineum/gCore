<?php
declare(strict_types=1);

// Standalone CLI regression tests for 2026-12-06 audit findings #12 (session-bound CSRF)
// and #13 (revokeAPIKey HDEL persistence) in gCore SecurityManager.

require_once dirname(__DIR__, 2) . '/gNode-Client/vendor/autoload.php';
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/Modules/Core/Interfaces/ModuleInterface.php';
require_once dirname(__DIR__) . '/Modules/Managers/Base/SecurityManager/SecurityManager.php';

class InMemoryValKeyStorage implements \gCore\gNode\Storage\StorageInterface
{
    public array $kv = [];
    public array $hashes = [];

    public function isConnected(): bool { return true; }
    public function ping(): bool { return true; }
    public function incr(string $key) { return $this->kv[$key] = ($this->kv[$key] ?? 0) + 1; }
    public function pfAdd(string $key, array $elements): bool { return true; }
    public function get(string $key) { return $this->kv[$key] ?? null; }
    public function set(string $key, $value, ?int $expiration = null): bool { $this->kv[$key] = $value; return true; }
    public function delete(string $key): bool { unset($this->kv[$key]); return true; }
    public function exists(string $key): bool { return array_key_exists($key, $this->kv); }
    public function hGet(string $key, string $field) { return $this->hashes[$key][$field] ?? null; }
    public function hSet(string $key, string $field, $value): bool { $this->hashes[$key][$field] = (string) $value; return true; }
    public function hGetAll(string $key): array { return $this->hashes[$key] ?? []; }
    public function hDel(string $key, string $field): bool {
        if (!isset($this->hashes[$key][$field])) { return false; }
        unset($this->hashes[$key][$field]);
        return true;
    }
    public function eval(string $script, array $keys, array $args) { return null; }
    public function evalSha(string $sha, array $keys, array $args) { return null; }
    public function scriptLoad(string $script): string { return ''; }
    public function fcall(string $function, array $keys, array $args) {
        return match ($function) {
            'GNODE_CACHE_GET' => $this->kv[$args[0]] ?? false,
            'GNODE_CACHE_SET' => (function () use ($args) { $this->kv[$args[0]] = $args[1]; return true; })(),
            'GNODE_CACHE_DEL' => (function () use ($args) { unset($this->kv[$args[0]]); return 1; })(),
            'GNODE_HASH_HSET' => (function () use ($keys, $args) { $this->hashes[$keys[0]][$args[0]] = (string) $args[1]; return 1; })(),
            'GNODE_HASH_HGET' => $this->hashes[$keys[0]][$args[0]] ?? false,
            'GNODE_HASH_HGETALL' => $this->hashes[$keys[0]] ?? [],
            'GNODE_HASH_HDEL' => (function () use ($keys, $args) {
                $existed = isset($this->hashes[$keys[0]][$args[0]]);
                unset($this->hashes[$keys[0]][$args[0]]);
                return $existed ? 1 : 0;
            })(),
            default => null,
        };
    }
    public function fcallRo(string $function, array $keys, array $args) { return $this->fcall($function, $keys, $args); }
    public function xGroupCreate(string $key, string $group, string $id, bool $mkStream = false): bool { return true; }
    public function xAdd(string $key, string $id, array $fields): string { return '1-0'; }
    public function xRead(array $streams, int $count = 1, ?int $block = null): array { return []; }
    public function xReadGroup(string $group, string $consumer, array $streams, int $count = 1, ?int $block = null, bool $noAck = false): array { return []; }
    public function xAck(string $key, string $group, array $ids): int { return 0; }
    public function xPending(string $key, string $group, string $start = '-', string $end = '+', int $count = 10, ?string $consumer = null): array { return []; }
    public function xClaim(string $key, string $group, string $consumer, int $minIdleTime, array $ids, array $options = []): array { return []; }
    public function xDel(string $key, array $ids): int { return 0; }
    public function xRange(string $key, string $start = '-', string $end = '+', ?int $count = null): array { return []; }
    public function xRevRange(string $key, string $end = '+', string $start = '-', ?int $count = null): array { return []; }
    public function xTrim(string $key, int $maxlen, bool $approximate = false): int { return 0; }
    public function xInfo(string $subcommand, string $key, ?string $group = null): array { return []; }
    public function xGroupDestroy(string $key, string $group): bool { return true; }
    public function close(): void {}
}

$pass = 0; $fail = 0;
$check = static function (string $name, bool $ok, string $detail = '') use (&$pass, &$fail): void {
    if ($ok) { $pass++; echo "  ok   $name\n"; }
    else { $fail++; echo "  FAIL $name" . ($detail !== '' ? ": $detail" : '') . "\n"; }
};

class InMemoryStateManager implements \gCore\Modules\Core\Interfaces\Extensions\StateManagerInterface {
    public array $state = [];
    public static function getInstance(): \gCore\Modules\Core\Interfaces\ModuleInterface { return new self(); }
    public function initialize(array $config = []): void {}
    public function getMetadata(): array { return []; }
    public function getConfig(): array { return []; }
    public function updateConfig(array $config): void {}
    public function isInitialized(): bool { return true; }
    public function isEnabled(): bool { return true; }
    public function setEnabled(bool $enabled): void {}
    public function getDependencies(): array { return []; }
    public function handleError(\Throwable $e): void {}
    public function shutdown(): void {}
    public function getHealth(): array { return []; }
    public function getStatus(): array { return []; }
    public function getMetrics(): array { return []; }
    public function setState(string $key, $value, bool $skipValidation = false): bool {
        if ($value === null) { unset($this->state[$key]); } else { $this->state[$key] = $value; }
        return true;
    }
    public function getState(string $key, $default = null) { return $this->state[$key] ?? $default; }
    public function removeState(string $key): void { unset($this->state[$key]); }
    public function hasState(string $key): bool { return array_key_exists($key, $this->state); }
    public function increment(string $key, int $delta = 1, ?int $ttl = null): int { return 0; }
    public function decrement(string $key, int $delta = 1, ?int $ttl = null): int { return 0; }
    public function compareAndSwap(string $key, $expected, $new): bool { return false; }
    public function subscribe(string $key, callable $callback, ?string $observerId = null): string { return ''; }
    public function unsubscribe(string $key, string $observerId): bool { return false; }
    public function listSubscribers(string $key): array { return []; }
    public function publish(string $key, $value): void {}
    public function beginTransaction(int $timeout = 300): string { return ''; }
    public function commitTransaction(): bool { return true; }
    public function rollbackTransaction(): bool { return true; }
    public function getTransactionStatus(?string $txId = null): ?array { return null; }
    public function getHistory(?string $key = null, int $limit = 50): array { return []; }
    public function getHistoryEntry(int $index): ?array { return null; }
    public function clearHistory(?string $key = null): bool { return true; }
    public function registerValidator(string $key, callable $validator, ?string $validatorId = null): string { return ''; }
    public function removeValidator(string $key, string $validatorId): bool { return false; }
    public function addMiddleware(callable $middleware, int $priority = 100): string { return ''; }
    public function removeMiddleware(string $middlewareId): bool { return false; }
    public function restoreState(): void {}
    public function persistState(): void {}
    public function offsetExists($offset): bool { return isset($this->state[$offset]); }
    public function offsetGet($offset): mixed { return $this->state[$offset] ?? null; }
    public function offsetSet($offset, $value): void { $this->state[$offset] = $value; }
    public function offsetUnset($offset): void { unset($this->state[$offset]); }
}

$stateMgr = new InMemoryStateManager();

function freshSecurityManager(\gCore\gNode\gNodeClient $client, InMemoryStateManager $stateMgr): \gCore\Modules\Managers\Base\SecurityManager\SecurityManager {
    $ref = new ReflectionClass(\gCore\Modules\Managers\Base\SecurityManager\SecurityManager::class);
    $instProp = $ref->getProperty('instance');
    $instProp->setAccessible(true);
    $instProp->setValue(null, null);

    $sm = \gCore\Modules\Managers\Base\SecurityManager\SecurityManager::getInstance();
    $sm->initialize([
        'site_id' => 'site_test',
        'gnode_client' => $client,
    ]);
    $smProp = $ref->getProperty('stateManager');
    $smProp->setAccessible(true);
    $smProp->setValue($sm, $stateMgr);
    return $sm;
}

$storage = new InMemoryValKeyStorage();
$client = new \gCore\gNode\gNodeClient($storage, 'site_test');

// ---------------------------------------------------------------------------
// Finding #12: CSRF token bound to session, not site+action globally
// ---------------------------------------------------------------------------
$_COOKIE['gcore_csrf_sid'] = str_repeat('a', 64);
$smA = freshSecurityManager($client, $stateMgr);
$tokenA = $smA->generateCsrfToken('change_email');
$check('Session A validates its own CSRF token', $smA->validateCsrfToken($tokenA, 'change_email'));
$check('Session A rejects token for a different action', !$smA->validateCsrfToken($tokenA, 'delete_account'));

// Different session B on the exact same site + action MUST NOT validate Session A's token
$_COOKIE['gcore_csrf_sid'] = str_repeat('b', 64);
$smB = freshSecurityManager($client, $stateMgr);
$check('Session B CANNOT validate Session A CSRF token', !$smB->validateCsrfToken($tokenA, 'change_email'));

// Unbound visitor with no session cookie MUST fail closed
unset($_COOKIE['gcore_csrf_sid']);
$smAnon = freshSecurityManager($client, $stateMgr);
$check('Unbound caller without session cookie fails closed', !$smAnon->validateCsrfToken($tokenA, 'change_email'));

// Session B generating its own token MUST NOT overwrite Session A's token
$_COOKIE['gcore_csrf_sid'] = str_repeat('b', 64);
$tokenB = $smB->generateCsrfToken('change_email');
$_COOKIE['gcore_csrf_sid'] = str_repeat('a', 64);
$smA2 = freshSecurityManager($client, $stateMgr);
$check('Session A token survives after Session B generates a token for same action', $smA2->validateCsrfToken($tokenA, 'change_email'));
$check('Session A cannot validate Session B token', !$smA2->validateCsrfToken($tokenB, 'change_email'));

// ---------------------------------------------------------------------------
// Finding #13: revokeAPIKey HDELs from ValKey storage
// ---------------------------------------------------------------------------
$sm1 = freshSecurityManager($client, $stateMgr);
$created = $sm1->createAPIKey(['name' => 'ci-key', 'scopes' => ['read']]);
$apiKey = $created['key'];
$check('Created API key stored in ValKey hash', isset($storage->hashes['site_test:api_keys'][$apiKey]));

$revoked = $sm1->revokeAPIKey($apiKey);
$check('revokeAPIKey returns true', $revoked);
$check('revokeAPIKey HDELs the key from ValKey hash', !isset($storage->hashes['site_test:api_keys'][$apiKey]));

// Fresh SecurityManager loading from storage MUST NOT resurrect the revoked key
$sm2 = freshSecurityManager($client, $stateMgr);
$val = $sm2->validateAPIKey($apiKey);
$check('Fresh SecurityManager rejects revoked API key after reload', ($val['valid'] ?? true) === false);

echo "gCore Security Audit: $pass passed, $fail failed\n";
exit($fail > 0 ? 1 : 0);
