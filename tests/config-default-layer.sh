#!/bin/bash
# ManagerConfigTrait against gNode's gnode_gcore_config.lua on a throwaway ValKey (never the live port): a site whose
# ACL does not cover the shared {default}:gcore:config layer still gets its own settings (the whole read used to fail
# and the trait answered [] in silence), a site that may read it gets both merged, and a read that really fails is
# said once in the PHP error log.
#   bash tests/config-default-layer.sh [gNode root, default ../gNode]
set -uo pipefail
HERE="$(cd "$(dirname "$0")/.." && pwd)"; GNODE="${1:-$HERE/../gNode}"; LUA="$GNODE/daemon/functions/gnode_gcore_config.lua"
[[ -r "$LUA" ]] || { echo "no $LUA"; exit 2; }
P=${GCORE_TEST_PORT:-34881}; [[ $P != 47445 ]] || { echo "never the live port" >&2; exit 2; }
W="$(mktemp -d)"; trap 'valkey-cli -p $P -a admin --no-auth-warning SHUTDOWN NOSAVE >/dev/null 2>&1; rm -rf "$W"' EXIT
valkey-server --port $P --bind 127.0.0.1 --dir "$W" --save '' --requirepass admin --daemonize yes --logfile "$W/v.log" >/dev/null
until valkey-cli -p $P -a admin --no-auth-warning PING 2>/dev/null | grep -q PONG; do sleep 0.05; done
A() { valkey-cli -p $P -a admin --no-auth-warning "$@"; }
A -x FUNCTION LOAD REPLACE < "$LUA" >/dev/null || { echo "load failed"; exit 1; }
A HSET '{default}:gcore:config:CacheManager' default_ttl 3600 prefix shared_ >/dev/null
A HSET '{site_t}:gcore:config:CacheManager' prefix site_t_ >/dev/null
A ACL SETUSER tenant on '>pw' resetkeys '~{site_t}:*' '+@all' >/dev/null
A ACL SETUSER wpsite on '>pw' resetkeys '~{site_t}:*' '%R~{default}:gcore:config:*' '+@all' >/dev/null
A ACL SETUSER nofn on '>pw' resetkeys '~{site_t}:*' '+@all' '-fcall' >/dev/null
cat > "$W/t.php" <<'PHP'
<?php
require $argv[1] . '/Modules/Core/Shared/ManagerConfigTrait.php';
final class S { public $r; function __construct(int $p, string $u) { $this->r = new Redis(); $this->r->connect('127.0.0.1', $p); $this->r->auth([$u, 'pw']); }
    function fcall(string $f, array $k, array $a) { return $this->r->rawCommand('FCALL', $f, count($k), ...$k, ...$a); }
    function lastError(): string { $e = $this->r->getLastError(); return is_string($e) ? $e : ''; } function clearLastError(): void { $this->r->clearLastError(); } }
final class M { use gCore\Modules\Core\Shared\ManagerConfigTrait;
    function load($s) { return $this->gcoreLoadConfig($s, 'site_t', 'CacheManager'); }
    function get($s, $k, $d = null) { return $this->gcoreGetConfig($s, 'site_t', 'CacheManager', $k, $d); }
    function shared($s, bool $say) { return $this->gcoreGetSecret($s, 'default', 'MollieManager', 'api_key_test', null, $say); } }
$m = new M(); $p = (int)$argv[2];
foreach (['tenant', 'wpsite', 'nofn'] as $u) { $s = new S($p, $u);
    echo $u, ' load=', json_encode($m->load($s)), ' prefix=', json_encode($m->get($s, 'prefix')), ' ttl=', json_encode($m->get($s, 'default_ttl', 'caller')), "\n"; }
$m->load(new S($p, 'nofn'));
echo 'quiet ', json_encode($m->shared(new S($p, 'tenant'), false)), "\n";
PHP
out=$(php -d error_log="$W/php.log" -d log_errors=1 "$W/t.php" "$HERE" $P 2>&1)
pass=0; fail=0; ok() { pass=$((pass+1)); echo "ok   $*"; }; bad() { fail=$((fail+1)); echo "FAIL $*"; }
line() { grep "^$1 " <<<"$out"; }
[[ $(line tenant) == 'tenant load={"prefix":"site_t_"} prefix="site_t_" ttl="caller"' ]] \
    && ok "a site without the shared layer gets its own settings, not []" || bad "tenant: $(line tenant)"
grep -q '"default_ttl":3600' <<<"$(line wpsite)" && grep -q '"prefix":"site_t_"' <<<"$(line wpsite)" && grep -q 'ttl=3600' <<<"$(line wpsite)" \
    && ok "a site that may read it gets the shared defaults under its own" || bad "wpsite: $(line wpsite)"
[[ $(line nofn) == 'nofn load=[] prefix=null ttl="caller"' ]] && ok "a call that is refused falls back to the built-in defaults" || bad "nofn: $(line nofn)"
n=$(grep -c 'GCORE_MGR_CONFIG_HGETALL site_t/CacheManager failed' "$W/php.log" 2>/dev/null)
[[ $n == 1 ]] && ok "and says so in the PHP error log, once: $(grep -m1 HGETALL "$W/php.log" | sed 's/^\[[^]]*\] //' | cut -c1-110)" || bad "logged $n times: $(cat "$W/php.log" 2>/dev/null)"
[[ $(line quiet) == 'quiet null' ]] && ok "a read refused on purpose (a site looking under {default}) answers nothing" || bad "quiet: $(line quiet)"
! grep -q 'default/MollieManager' "$W/php.log" && ok "and is not logged" || bad "logged: $(grep default/MollieManager "$W/php.log")"
n=$(grep -c '\[gCore\]' "$W/php.log" 2>/dev/null)
[[ $n == 2 ]] && ok "only the refused caller's two reads are logged (a site without the shared layer is not a failure)" || bad "$n log lines: $(cat "$W/php.log")"
grep -q 'GCORE_MGR_CONFIG_GET site_t/CacheManager failed' "$W/php.log" && ok "a refused single read is said too" || bad "GET failure not logged"
grep -q 'HGETALL site_t/CacheManager failed (NOPERM' "$W/php.log" && ok "with ValKey's own reason, read through lastError() and never the raw connection" || bad "no reason: $(grep -m1 HGETALL "$W/php.log")"
echo "== $pass ok, $fail failed"; exit $(( fail > 0 ))
