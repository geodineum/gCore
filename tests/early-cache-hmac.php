<?php
declare(strict_types=1);
// php tests/early-cache-hmac.php — gCore's early page cache serves a payload only when gTemplate's HMAC (secret in
// wp_options) checks out and the payload names this page's cache path; ?x[]=1 no longer ends the request in a TypeError.
$pass = 0; $fail = 0;
function ok(string $w, bool $c): void { global $pass, $fail; $c ? $pass++ : $fail++; printf("  %-4s %s\n", $c ? 'ok' : 'FAIL', $w); }
$GLOBALS['secret'] = str_repeat('k', 64);
function get_option($name, $default = false) { return $name === 'gtemplate_page_cache_hmac_secret' ? $GLOBALS['secret'] : $default; }
require __DIR__ . '/../gcore-mu/early-page-cache.php';   // under the CLI it returns before serving; its functions are defined

$sign = fn (string $html, int $at, string $path): array => ['html' => $html, 'cached_at' => $at, 'url' => $path,
    'hmac' => hash_hmac('sha256', $at . '|' . $path . '|' . $html, $GLOBALS['secret'])];
$good = $sign('<html>page</html>', 1700000000, '/page');
ok('a payload gTemplate signed for this page is served', gcore_early_cache_verified($good, '/page'));
ok('the same HTML with one byte changed is not', !gcore_early_cache_verified(['html' => '<html>pagE</html>'] + $good, '/page'));
ok('a payload written with no HMAC (a plain cache write) is not', !gcore_early_cache_verified(['html' => '<html>x</html>', 'cached_at' => 1, 'url' => '/page'], '/page'));
ok('a valid payload copied under another page\'s key is not', !gcore_early_cache_verified($good, '/other'));
$GLOBALS['secret'] = '';
ok('without the secret nothing is served early (WordPress renders)', !gcore_early_cache_verified($good, '/page'));
$GLOBALS['secret'] = str_repeat('k', 64);

$_SERVER['REQUEST_URI'] = '/shop?b=2&utm_source=x&a=1&x[]=1';
$_GET = ['b' => '2', 'utm_source' => 'x', 'a' => '1', 'x' => ['1']];
$p = null; $err = null;
try { $p = gcore_early_cache_get_path(); } catch (\Throwable $e) { $err = get_class($e); }
ok('an array in the query no longer throws', $err === null);
ok('the path: sorted query, tracking and array values left out', $p === '/shop?a=1&b=2');
$_SERVER['GCORE_SITE_ID'] = 'site_a';
ok('the key hashes that path', gcore_early_cache_get_key() === '{site_a}:cache:page:' . md5('/shop?a=1&b=2'));
echo "== {$pass} ok, {$fail} failed\n"; exit($fail > 0 ? 1 : 0);
