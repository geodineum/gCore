<?php
declare(strict_types=1);
// php tests/cookie-consent-per-visitor.php — one visitor's consent is that visitor's alone. CookieManager kept consent
// under one key per site and node, so the last visitor's choice became every visitor's (an anonymous POST
// /cookie-consent with "accept all" turned analytics and marketing on for everyone).
define('ABSPATH', __DIR__ . '/');
define('MONTH_IN_SECONDS', 2592000);
define('YEAR_IN_SECONDS', 31536000);
require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/Modules/Core/Interfaces/ModuleInterface.php';
require_once dirname(__DIR__) . '/Modules/Managers/Base/CookieManager/CookieManager.php';
use gCore\Modules\Managers\Base\CookieManager\CookieManager;

/** One cache shared by every request, as ValKey is. */
final class SharedCache {
    public static array $kv = [];
    public function get($k) { return self::$kv[$k] ?? null; }
    public function set($k, $v, $ttl = 0) { self::$kv[$k] = $v; return true; }
}
$pass = 0; $fail = 0;
function ok(string $w, bool $c): void { global $pass, $fail; $c ? $pass++ : $fail++; printf("  %-4s %s\n", $c ? 'ok' : 'FAIL', $w); }

/** A request from one visitor: a fresh manager, that visitor's cookies, the shared cache. */
function visit(array $cookies): CookieManager {
    $_COOKIE = $cookies;
    $r = new ReflectionClass(CookieManager::class);
    $m = $r->newInstanceWithoutConstructor();
    foreach (['config' => ['consent_duration' => 31536000, 'encryption_key' => null], 'cache' => new SharedCache(),
              'nodeMetadata' => ['site_id' => 'site_a', 'node_id' => 'node1']] as $p => $v) {
        $prop = $r->getProperty($p); $prop->setAccessible(true); $prop->setValue($m, $v);
    }
    $load = $r->getMethod('loadPreferences'); $load->setAccessible(true); $load->invoke($m);
    return $m;
}

$NAME = defined(CookieManager::class . '::CONSENT_COOKIE') ? CookieManager::CONSENT_COOKIE : 'gcore_consent';
$a = visit([]);
ok('a first visit has no consent beyond essential', $a->hasConsent('essential') && !$a->hasConsent('analytics'));
$a->updateConsent(['analytics' => true, 'marketing' => true, 'functional' => false]);
ok('the visitor who accepted has analytics and marketing', $a->hasConsent('analytics') && $a->hasConsent('marketing'));
$jar = $_COOKIE;
ok('their choice is in their own consent cookie', ($jar[$NAME] ?? null) === 'essential.analytics.marketing');

$b = visit([]);
ok('another visitor does not inherit it', !$b->hasConsent('analytics') && !$b->hasConsent('marketing'));
ok('nothing was written to the shared cache', SharedCache::$kv === []);

$a2 = visit($jar);
ok('the first visitor\'s next request still has it', $a2->hasConsent('analytics') && !$a2->hasConsent('functional'));
$a2->updateConsent(['analytics' => false, 'marketing' => false]);
ok('withdrawing writes the cookie down to essential', $_COOKIE[$NAME] === 'essential' && !$a2->hasConsent('analytics'));

$c = visit([$NAME => 'essential.analytics.bogus.<script>']);
ok('unknown names in the cookie are ignored', $c->hasConsent('analytics') && !$c->hasConsent('marketing'));
ok('the export holds nothing tied to an address', $c->exportPersonalData('a@example.test')['data'] === []);

echo "== {$pass} ok, {$fail} failed\n"; exit($fail > 0 ? 1 : 0);
