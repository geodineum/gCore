<?php
// FormatManager reads its own site's configuration: gCore hands a manager its site in $config['site_id'] and no
// metadata, and FormatManager used to read {default}'s instead (refused by every site's ACL, a line per process).
//   php tests/format-manager-site.php
declare(strict_types=1);
$root = dirname(__DIR__);
foreach (['Modules/Core/Interfaces/ModuleInterface.php', 'Modules/Core/Utils/SelfContainedErrorHandler.php', 'Modules/Core/Shared/ManagerConfigTrait.php', 'Modules/Managers/Base/FormatManager/FormatManager.php'] as $f) {
    require_once $root . '/' . $f;
}
$ok = 0; $bad = 0;
function ok(string $what, bool $c): void { global $ok, $bad; $c ? $ok++ : $bad++; echo ($c ? '  ok   ' : '  FAIL ') . $what . "\n"; }
final class Seen { public array $asked = [];
    public function fcall(string $f, array $k, array $a) { $this->asked[] = $f . ' ' . ($a[0] ?? '') . '/' . ($a[1] ?? ''); return []; }
    public function lastError(): string { return ''; } public function clearLastError(): void {} }
$s = new Seen();
$fresh = static fn () => (new ReflectionClass(\gCore\Modules\Managers\Base\FormatManager\FormatManager::class))->newInstanceWithoutConstructor();
$fm = $fresh();
$fm->initialize(['site_id' => 'site_t', 'node_id' => 'n2', 'storage' => $s]);
ok('the configuration is read for the site gCore names', in_array('GCORE_MGR_CONFIG_HGETALL site_t/FormatManager', $s->asked, true));
ok('and never for {default}', !preg_grep('#\sdefault/#', $s->asked));
$s2 = new Seen();
$fm2 = $fresh();
$fm2->initialize(['site_id' => 'site_t', 'storage' => $s2], ['site_id' => 'site_m']);
ok('metadata given beside it still decides', in_array('GCORE_MGR_CONFIG_HGETALL site_m/FormatManager', $s2->asked, true));
echo "== $ok ok, $bad failed\n";
exit($bad ? 1 : 0);
