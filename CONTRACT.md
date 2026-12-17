# gCore — Integration Contract

PHP service-container framework: a singleton "manager-of-managers" that bootstraps, configures, and hands out 25 first-party managers to application/plugin builders: the 12 `Base/` managers, `CommsManager` (`Modules/Comms/`) and 12 stub-only slots. PSR-4 namespace `gCore`, ValKey-backed via gNode-Client, WordPress-aware. The build-with surface is the **manager classes** (and their `Modules/Core/Interfaces/Extensions/<Name>ManagerInterface` contracts); helpers/traits/adapters beneath them are internal plumbing.

> **Scope — Chapter 1 only.** This contract documents the CH1 build-with surface. Chapter-2 "Pro" managers (the `geodineum/gcore-<short>` packages) are **out of scope**: where a CH1 manager is a stub, this contract names that a Pro exists but does **not** document Pro methods or behavior.

> **Authoritative CH1 classifier.** A manager's CH1 status is determined by **on-disk reality** — `ls Modules/Managers/Base/` corroborated by `Modules/Managers/Stubs/register.php` (`$baseManagers` vs `$stubOnlyManagers`, loaded via composer `autoload.files` before any `getService()`). `config/services.yaml` is advisory metadata and is NOT the classifier (see §6.3). `$baseManagers` has 4 entries (State, WordPress, Asset, Comms); `$stubOnlyManagers` has 12; the other 9 `Base/` directories (Security, Error, Cache, Format, API, Cookie, Resource, Version, Capability) are core-loaded.

---

## 1. THE CONTAINER — gCore

`gCore` is not itself a manager; it is the bootstrap/lifecycle/discovery container. It implements `ModuleInterface` per v1 design but is never resolved through itself.

### 1.1 Entry points

| Symbol | Signature | Source |
|---|---|---|
| `getInstance` | `static getInstance(): self` — singleton bootstrap entry | `Modules/Core/gCore.php` |
| `initialize` | `initialize(array $config = []): void` — config → gNode-Client early init → load topology (ValKey canonical, YAML fallback) → init required services by priority → init optionally-requested services. Brief bootstrap window allows `getService()` during manager init to break recursion | `Modules/Core/gCore.php` |
| `getService` | `getService(?string $service = null, array $capabilities = []): object` — fetch manager by name/alias or by capability requirements (axis⇒word/range map on the component layer); lazy-loads; throws `InitializationException` on unknown service | `Modules/Core/gCore.php` |

### 1.2 Capability aliases — 16 aliases → 6 managers

`getService()` resolves these aliases (capability map at `gCore.php`):

| Alias(es) | Manager | Source |
|---|---|---|
| `security`, `auth`, `crypto` | SecurityManager | `gCore.php` |
| `cache`, `storage` | CacheManager | `gCore.php` |
| `template`, `rendering`, `tera` | TemplateManager | `gCore.php` alias map |
| `format`, `detection`, `conversion`, `validation` | FormatManager | `gCore.php` |
| `error`, `logging` | ErrorManager | `gCore.php` |
| `api`, `rest` | APIManager | `gCore.php` |

All other managers are reached by **class name** (`getService('CookieManager')`) or by `getInstance()`; the access path per manager is listed in §2–§3.

### 1.3 Discovery & introspection

| Method | Signature | Source |
|---|---|---|
| `findServiceByCapabilities` | `findServiceByCapabilities(array $capabilities): object` — a query over the component layer of the one topology (`geometricDiscover(…, 'component')`) if gNode-Client is available, else local capability→service map | `gCore.php` |
| `registerServiceCapabilities` | `registerServiceCapabilities(string $serviceName, array $capabilities, array $metadata = []): bool` | `gCore.php` |
| `hasService` / `isServiceActive` | `hasService(string $service): bool` / `isServiceActive(string $service): bool` | `gCore.php` |
| `getServiceStatus` / `getStatus` | `getServiceStatus(string $service): array` / `getStatus(): array` | `gCore.php` |
| `getServiceRegistry` | `getServiceRegistry(): array` | `gCore.php` |
| `getExtensionStatus` | `getExtensionStatus(): array` — per extension: `installed(bool), mode(full\|stub), class(FQCN), package` | `gCore.php` |
| `isExtensionInstalled` | `isExtensionInstalled(string $managerName): bool` | `gCore.php` |
| `getMissingExtensionPackages` | `getMissingExtensionPackages(): array` — manager name → composer install command | `gCore.php` |
| `shutdown` | `shutdown(bool $graceful = true): bool` — manager `shutdown()` in reverse priority order | `gCore.php` |
| `stopService` | `stopService(string $service): bool` | `gCore.php` |
| `isHealthy` | `isHealthy(): bool` | `gCore.php` |
| `getVersion` | `getVersion(): string` — the framework version (`0.2.0`) | `gCore.php` |
| `enableTestMode` / `isTestMode` | `enableTestMode(): void` / `isTestMode(): bool` | `gCore.php` |

### 1.4 Storage accessors & universal injection

| Method | Signature | Source |
|---|---|---|
| `getStorageAdapter` | `getStorageAdapter(): ?gNodeStorageAdapter` — the SINGLE shared adapter | `gCore.php` |
| `getStorage` | `getStorage(): ?ValKeyStorage` — raw ValKey from gNode-Client | `gCore.php` |

On every manager init, gCore performs **universal config injection** (`site_id`, `node_id`, storage config, `gnode_client`; `gCore.php`) and **unified storage injection** of the singleton `gNodeStorageAdapter` (`gCore.php`) — regardless of whether the manager requested it.

### 1.5 base-vs-stub resolution — the ExtensionResolver rule (LOAD-BEARING)

Every manager name is mapped in `register.php` and resolved through `ExtensionResolver::resolve()` (`gCore.php`). The single rule that defines "CH1 status":

```
resolve(name):
  if force-disabled (gcore_disabled_extensions option; outside WP the
     GCORE_DISABLED_EXTENSIONS env, comma list or `*`) → return stub slot
  elif class_exists(ProClass)                          → return Pro
  else                                                 → return stub slot
```

- For **`$baseManagers`** the "stub slot" **IS the canonical Base class** (`Base/<Name>/<Name>.php`). No Pro package planned ⇒ absence of a Pro yields the **full Base impl**, never a degraded stub.
- For **`$stubOnlyManagers`** the "stub slot" is `Stubs/<Name>Stub.php`. A stub is not uniformly a no-op; completeness varies per manager and must not be assumed. `AnalyticsManagerStub` does privacy-first visitor hashing and per-day unique/pageview counters, and `MetricsManagerStub` reads the live `{site}:metrics` hash — both are the free implementation, not a placeholder. `TranslateManagerStub`, `ManifestManagerStub` and `TopologyManagerStub` touch no state. `MollieManagerStub` and `PlanningManagerStub` refuse every action. A Pro may ship in CH2 as `geodineum/gcore-<short>`, but see §1.6: substitution is not the preferred way to add optional capability.

Pro-class convention (`register.php`): class `gCore\<Short>\<Short>ManagerPro`, package `geodineum/gcore-<short>`, where `<Short>` = name minus `Manager`. Evidence: `Modules/Core/Utils/ExtensionResolver.php`; `Modules/Managers/Stubs/register.php`.

> **register.php nuance.** `$baseManagers` lists `StateManager`, `WordPressManager` and `AssetManager` (in `Base/`) and `CommsManager` (`Modules/Comms/`). The other 9 `Base/` directories are core-loaded (not extension-resolved; `ExtensionResolver::resolve()` returns the name unchanged) but are equally REAL BASE on disk. The classifier is the class that exists, not list membership.

---

### 1.6 Seams — the preferred way to add optional capability (LOAD-BEARING)

`gCore\Modules\Core\Seams`. A **seam** is a named point in the free code where
an optional implementation may add to or transform what happens. **Unfilled, a
seam does nothing and the free behaviour is what the site gets.**

Seams exist because substitution (§1.5) requires a paid implementation to
re-implement a free manager in order to extend it, so an `\Error` inside the
paid class removes the free behaviour too.

```
Seams::apply(name, value, ...args) → value      transform; unfilled ⇒ value unchanged
Seams::signal(name, ...args)       → void       event;     unfilled ⇒ nothing happens
Seams::fill(name, callable, prio)  → bool       offer a filler; false if refused
Seams::filled(name)                → bool       is anything filling it
Seams::block(name)                 → void       refuse every filler for a seam in this process
Seams::state()                     → name⇒count what is ACTUALLY filled
```

Three rules are load-bearing:

1. **Invocation is guarded by the invoker, never trusted to the filler.** A
   filler that throws anything (`\Throwable`, so `\Error` included) is logged at
   error level and skipped; the value it was handed continues to the next filler.
   A broken filler costs its own contribution and nothing else.
2. **An undeclared seam name is refused and logged, never silently accepted.** A
   filler registered against a typo would be indistinguishable from one that
   works and is never reached.
3. **Null fallback means UNCHANGED, not quietly worse.** `money.exact` yields
   `null` when unfilled and a caller needing an exact amount must fail closed
   rather than compute with floats.

`Seams::CATALOGUE` is the declared surface — a capability absent from it cannot
be offered, because nothing in the framework would call it. `Seams::state()` is
the measured one (`-1` for a blocked seam), and it is what a probe reads; a
package's own account of what it fills is not evidence. `block()` and the
filler registry are per-process static state; `Seams::reset()` is a test seam.

| Seam | Kind | Arguments | Unfilled |
|---|---|---|---|
| `analytics.event` | signal | `(string $event, array $context)` | nothing; the free per-day counters are already written |
| `metrics.decorate` | transform | `(array $metrics, string $siteId)` | the metrics hash unchanged |
| `translate.alternates` | transform | `(array $alternates, int $postId)` | empty list, so no hreflang tags |
| `money.exact` | transform | `(?string $amount, string $op, array $operands)` | `null` |

**Pro registration.** A package declares `extra.gcore.bootstrap` in its
`composer.json` (a callable). `bootstrap.php`'s Pro overlay collects these while
reading each manifest for PSR-4 and invokes each **inside `catch (\Throwable)`**
after the overlay autoloader is registered. A package that fatals while
registering leaves its seams unfilled and logs one line; the site is unaffected.
The overlay reads `gCore-*/composer.json` under the first existing of `GCORE_PRO_DIR`,
`<gCore parent>/pro/gCore`, `/opt/geodineum/pro/gCore`.

Evidence: `Modules/Core/Seams.php`; `bootstrap.php` (Pro overlay);
`tests/seams-check.php` (14 assertions, `php tests/seams-check.php`).

---

## 2. BUILD-WITH — REAL BASE managers (CH1 = full impl; Base class is canonical, no Pro)

12 `Base/` managers (§2.1–§2.12) plus CommsManager (§2.13). All implement `ModuleInterface` (§6.4).

### 2.1 SecurityManager
- **Access:** `getService('security'|'auth'|'crypto'|'SecurityManager')`; `getInstance()`. Source: `gCore.php`; `Base/SecurityManager/SecurityManager.php`; `services.yaml` (category=core, priority=1).
- **Role:** role/capability management, CSRF/JWT/API-key auth, tiered distributed rate-limiting.
- **Key public methods:** `defineRole(string $role, array $permissions): bool`; `assignRole(string $user, string $role): bool`; `hasPermission(string $user, string $permission): bool`; `hasCapability(string $user, string $capability): bool`; `getUserCapabilities(string $user): array`; `generateCsrfToken(string $action='default', int $ttl=3600): string`; `validateCsrfToken(string $token, string $action='default'): bool`; `generateJWT(array $payload, array $options=[]): string`; `validateJWT(string $token, array $options=[]): array`; `createAPIKey(array $data=[]): array`; `validateAPIKey(string $apiKey, array $options=[]): array`; `revokeAPIKey(string $apiKey): bool`; `validateAPIRequest($request, array $options=[]): array`; `setgNodeClient($client): void`.
- **CH1:** REAL BASE — full impl. JWT/API-key validation complete (HS256/384/512, timing-safe, claim checks). Rate limiting degrades across tiers: gNode-Client FCALL → gNode `luaIncrBy` → StateManager counter → in-memory per-process. **In-memory-roles limitation by design** (roles/permissions not persisted beyond session + temporary distributed state); this is a documented Base limitation, **not** a Pro-gated stub. Do not expect a SecurityManager Pro (see §6.3).

### 2.2 ErrorManager
- **Access:** `getService('error'|'logging'|'ErrorManager')`. Source: `gCore.php`; `ErrorManager.php`; `services.yaml` (category=core, priority=2).
- **Role:** PHP error/exception/shutdown capture, dedup (MD5 of message+context), rate-limit, TTL-by-level, multi-tier storage (gNode ValKey zset premium vs free-tier adapters), admin email.
- **Key public methods:** `trackError(string $level, string $message, array $context=[]): bool`; `trackSystemEvent(string $level, string $message, array $context=[]): bool`; `handleError(int $level, string $message, string $file, int $line, array $context=[]): bool`; `handleException(\Throwable $e): void`; `handleShutdown(): void`; `notifyAdmin(string $subject, string $message, array $details=[]): bool`; `getRecentErrors(int $limit=10, int $offset=0): array`; `getErrorStats(): array`; `clearErrorHistory(): bool`; `log(string $level, string $message, array $context=[]): bool`; `logCriticalError(string $message, array $context=[], bool $broadcast=true): bool`.
- **CH1:** REAL BASE. gNode broadcast methods (`broadcastErrorAlert`, `listenForErrorAlerts`, `broadcastHealthIssue`, `broadcastRecovery`, `startErrorAlertMonitoring`) **degrade to false/[] without gNode** — not a stub.

### 2.3 CacheManager
- **Access:** `getService('cache'|'storage'|'CacheManager')`; `getInstance()`. Source: `gCore.php`; `CacheManager.php`; `services.yaml` (category=core, priority=3).
- **Role:** distributed cache, multi-site isolation (gNode path: `{<site_id>}:cache:<key>` with literal braces; legacy free-tier `getKey`: `cache:{site_id}:{node_id}:{key}`), dual-mode (free-tier `StorageFactory` vs gNode FCALL).
- **Free-tier core (work without gNode):** `set/get/delete/exists(string $key, ...)`; `increment/decrement(string $key, int $by=1): int|false`; `setNx(string $key, mixed $value, int $ttl=0): bool`; `getMultiple/setMultiple/deleteMultiple(...)`; `clear(): bool`; `getKeys(string $pattern): array`; `getMetrics(): array`.
- **Extension-gated (throw `StorageException` without gNode):** `batchSet/batchGet/batchDelete`; `storeContent`/`retrieveContent`; `storeTemplate`; `storeAssetBundle`; `broadcastInvalidate`/`broadcastClearAll`/`listenForInvalidations`; `enableNativeMode`/`disableNativeMode`/`isNativeMode`; format-validation (`registerFormat`, `validateData`, `setWithValidation`, ...); and the `stream*` family (`streamAdd`, `streamReadGroup`, `streamAck`, `streamClaim`, `streamTrim`, ... via the `StreamCapabilities` trait).
- **CH1:** REAL BASE. The extension-gating is **in-tree** (methods check `useGNode` and throw), not a stub split.

### 2.4 FormatManager
- **Access:** `getService('format'|'detection'|'conversion'|'validation'|'FormatManager')`; helper `gcore_get_format_manager()`. Source: `gCore.php`; `FormatManager.php`; `services.yaml` (category=base, priority=5, `gnode_required=true`).
- **Role:** thin `ModuleInterface` wrapper over gNode-Client's FormatManager with registry caching.
- **Key public methods:** `registerFormat(string $name, array $schema, array $patterns=[], array $metadata=[]): array`; `listFormats(): array`; `getFormat(string $name): ?array`; `deleteFormat(string $name): bool`; `detectFormat(string $message): array`; `detectAndValidate(string $message): array`; `convertFormat(string $message, string $sourceFormat, string $targetFormat, array $options=[]): array`; `autoConvertFormat(string $message, string $targetFormat, array $options=[]): array`; `validateMessage(string $message, string $formatName): array`; `registerFormats/detectFormats(array): array`.
- **CH1:** REAL BASE but `gnode_required=true` — **no local fallback**. All ops throw `StorageException` if `use_gnode=false` or gNode unavailable.

### 2.5 APIManager
- **Access:** `getService('api'|'rest'|'APIManager')`; `getInstance()`. Source: `gCore.php`; `APIManager.php`; `services.yaml` (category=base, priority=6).
- **Role:** REST routing, middleware, endpoint registration, rate-limit/CORS, standalone + integrated server modes.
- **Key public methods:** `addMiddleware(string $name, callable $handler): bool`; `registerEndpoint(string $method, string $path, callable $handler, array $options=[]): bool` (throws `ValidationException` on bad method/path); `start(int $port=null, string $host=null): bool`; `processRequest(): void`.
- **CH1:** REAL BASE, full. Auth middleware requires SecurityManager (hard **503** `auth_service_unavailable` if absent); rate-limiting soft-degrades without StateManager.

### 2.6 StateManager
- **Access:** `getService('StateManager')` (no alias); `getInstance()`. Source: `register.php $baseManagers`; `StateManager.php`; `services.yaml` (category=base, priority=4, `gnode_required=false`). Implements `\ArrayAccess` + `StateManagerInterface`.
- **Role:** distributed state, transactions, observers, history, atomic counters.
- **Key public methods:** `setState(string $key, mixed $value, bool $skipValidation): bool`; `getState(string $key, mixed $default): mixed`; `removeState/hasState(string $key)`; `increment/decrement(string $key, int $delta, ?int $ttl): int`; `compareAndSwap(string $key, mixed $expected, mixed $new): bool`; `subscribe(string $key, callable $cb, ?string $id): string` / `unsubscribe` / `publish`; `beginTransaction(int $timeout): string` / `commitTransaction(): bool` / `rollbackTransaction(): bool`; `getHistory(?string $key, int $limit): array`; `registerValidator(...)`; `addMiddleware(callable $mw, int $priority): string`; `restoreState()/persistState(): void`; plus `offsetGet/Set/Exists/Unset`.
- **CH1:** REAL BASE, full. **Graceful in-memory fallback** if gNode absent. No Pro variant.

### 2.7 WordPressManager
- **Access:** `getService('WordPressManager')`; `getInstance()`. Source: `register.php $baseManagers`; `WordPressManager.php`; `services.yaml` (category=base, priority=4, `gnode_required=false`). Implements `WordPressManagerInterface`.
- **Role:** DB cloning, DTAP env switching, GDPR PII scrub — operates directly on `$wpdb` (no gNode).
- **Key public methods:** `cloneDatabase(string $target_env, bool $drop_existing=false): array`; `swapDatabase(string $target_db): array`; `getProductionDbName(): string`; `getEnvironmentDbName(string $environment): string`; `scrubPII(bool $confirm=false, array $options=[]): array` (refuses production; requires explicit `$confirm`); `getScrubPreview(): array`; `isScrubSafe(): bool`; `getEnvironmentInfo(): array`.
- **CH1:** REAL BASE, full. PII scrub is irreversible (no rollback); standalone (non-WP) usage unsupported.

### 2.8 CookieManager
- **Access:** `getService('CookieManager')` or `CookieManager::getInstance()`. Source: `CookieManager.php`; `services.yaml` (category=feature, priority=12, deps `[ErrorManager, CacheManager]`).
- **Role:** GDPR cookie consent (per visitor, in the visitor's own `gcore_consent` cookie; nothing stored on the site), AES-256-CBC encrypt-then-MAC (HMAC-SHA256), WordPress privacy integration, expiry tracking.
- **Key public methods:** `setCookie(string $name, $value, array $options=[], ?string $category=null): bool`; `getCookie(string $name, $default=null): mixed`; `deleteCookie(string $name): bool`; `getCookieExpiry/extendCookieExpiry/refreshCookie/getCookiesExpiringSoon/getExpiredCookies/cleanupExpiredTracking`; `hasConsent(string $category): bool`; `updateConsent(array $preferences): bool`; `displayConsentBanner(): void`; `registerExporter/exportPersonalData/registerEraser/erasePersonalData` (GDPR privacy tools).
- **CH1:** REAL BASE, full parity. WordPress-conditional UI (banner, admin page, privacy hooks) is a no-op outside `ABSPATH`. Hard deps on ErrorManager + CacheManager (thrown from `CookieManager.php` if absent).

### 2.9 ResourceManager
- **Access:** `getService('ResourceManager')`; `getInstance()`. Source: `ResourceManager.php`; `services.yaml` (category=feature, priority=23, deps `[ErrorManager, CacheManager]`).
- **Role:** asset bundling, template-fragment handling, asset caching via gNode.
- **Key public methods:** `createAssetBundle(string $bundleId, array $assets, string $bundleType='mixed', bool $minify=true, ?int $ttl=null): array`; `loadAsset(string $assetId, bool $useCache=true): ?array`; `batchLoadAssets(array $assetIds): array`; `optimizeAsset(string $content, string $type, array $options=[]): string`; `storeTemplateFragment(...)`; `renderTemplateString(string $template, array $variables=[], array $config=[]): string`; `loadResource/preloadResources/warmupCache/...`.
- **CH1:** REAL BASE, full. gNode-dependent methods (bundling, batch, template ops, rendering) **throw `StorageException` without gNode**; basic caching/minification/type-detection work without it.

### 2.10 AssetManager
- **Access:** `getService('AssetManager')`. Source: `register.php $baseManagers` (comment `#3`); `Base/AssetManager/AssetManager.php`; implements `AssetManagerInterface`. **FULL production, NOT a stub.**
- **Role:** CMS-agnostic asset storage, manifest-driven bundling, daemon-built bundle retrieval via gNode-Client.
- **Key public methods:** `storeAsset(string $assetId, string $content, string $contentType='text/html', array $options=[]): array`; `getAsset(string $assetId): ?array`; `deleteAsset/listAssets/assetExists`; `setManifest(string $manifestId, array $manifest): array`; `getManifest/deleteManifest/listManifests`; `getBundle(string $manifestId='main', bool $decompress=true): ?array`; `getBundleStatus(string $manifestId): ?array`; `invalidateBundle(string $manifestId='main'): bool`; `syncFaceMapping(array $faceMapping): bool`.
- **CH1:** REAL BASE. Falls back to in-memory-only (per-request) when gNode-Client unavailable; bundle retrieval requires gNode.

### 2.11 VersionManager
- **Access:** `VersionManager::getInstance()` **ONLY** — the `getService` alias is **WIP/absent in CH1**; `getInstance()` is the only supported access. Source: `VersionManager.php`; `Base/VersionManager/`.
- **Role:** version tracking + cache invalidation, multi-tenant, gNode atomic INCR/DECR fallback.
- **Key public methods:** `getVersion(string $group='core'): int`; `incrementVersion(string $group='core', int $amount=1): int`; `decrementVersion(...)`; `resetVersion(string $group='core', int $resetTo=1): int`; `getHistory(?string $group=null, int $limit=50): array`; `clearHistory`; `incrementAllVersions(): void`; `registerGroup(string $group, int $initial_version=1): bool`; `getPrefix(string $group='core'): string`; `generateKey(string $key, string $group='core'): string`.
- **CH1:** REAL BASE, full. Storage fallback chain: CacheManager → WordPress options → file. gNode INCR/DECR atomic when available, in-memory arithmetic otherwise.

### 2.12 CapabilityManager
- **Access:** `getService('CapabilityManager')` (no alias). Source: `Base/CapabilityManager/CapabilityManager.php`; `services.yaml` (category=core, priority=2).
- **Role:** per-recipient capability links: a derived token, stored hash-only, scoped to a subject, optionally single-use; a link may carry a short typed code instead; an exchanged link opens a session.
- **Key public methods:** `issue(string $siteId, string $scope, string $subject, int $expiresAtMs, bool $singleUse=false): string`; `rotate(...)` (same signature); `issueCode(string $siteId, string $scope, string $subject, int $length=8): string`; `exchangeCode(string $siteId, string $scope, string $subject, string $code, ?int $sessionExpiresMs=null): ?array`; `verify(string $siteId, string $token): ?array`; `exchange(string $siteId, string $token, ?string $expectScope=null, ?int $sessionExpiresMs=null): ?array`; `session(string $siteId, string $sessionId): ?array`; `endSession(string $siteId, string $sessionId): void`; `revoke(string $siteId, string $scope, string $subject): bool`.
- **Keys (ValKey):** `{<site>}:cap:<sha256 token>` (link record), `{<site>}:cap:subject:<scope>:<subject>`, `{<site>}:cap:session:<sha256 session id>`, `{<site>}:cap:code:<scope>:<subject>`, `{<site>}:cap:secret` (lock). Secret creation takes `GNODE_LOCK_ACQUIRE` / `GNODE_LOCK_RELEASE`.
- **CH1:** REAL BASE, full. Reports not initialized when no storage resolves.

### 2.13 CommsManager
- **Access:** `getService('CommsManager')`. Source: `register.php $baseManagers`; `gCore\Modules\Comms\CommsManager` (`Modules/Comms/CommsManager.php`, implements `CommsManagerInterface`); `services.yaml` (category=extension, priority=104). No Pro is planned. `Stubs/CommsManagerStub.php` is not registered or referenced.
- **Role:** per-site notification settings plus the COMMS stream reader and test-send producer behind the wp-admin Comms page (`Modules/Comms/Admin/CommsAdmin.php`).
- **Key public methods:** `getSiteSettings(string $siteId): ?array`; `saveSiteSettings(string $siteId, array $settings): bool`; `deleteSiteSettings`; `listConfiguredSites`; `createDefaultSettings`; `getCurrentSiteId`; `isSuperAdmin` (`GNODE_COMMS_SUPER_ADMINS` constant); `canAccessSite`; `getAccessibleSites`; `getRecentMessages(string $siteId, string $environment='production', int $count=50): array`; `getAllRecentMessages`; `getMessage`; `getStats`; `getGlobalStats`; `getDaemonStatus`; `testChannel(string $siteId, string $channel): array`.
- **Wire:** reads `{<site_id>}:gnode:comms:<env>`; `testChannel` XADDs a test message to it, stamping top-level `environment` so the Geodineum-COMMS daemon applies its non-prod gate. Adheres to the COMMS message contract (Geodineum-COMMS/CONTRACT.md).
- **CH1:** REAL BASE. Programmatic bulk dispatch is not part of it.

---

## 3. BUILD-WITH — CH1-STUB managers (no `Base/` dir; no-op/degraded stub; Pro ships CH2)

12 stub-only managers. All accessed via `$gCore->getService('<Name>Manager')`, routed through `ExtensionResolver::resolve()` (`gCore.php`). All implement their `Modules/Core/Interfaces/Extensions/<Name>ManagerInterface` (except TranslateManagerStub, which implements the base `ModuleInterface`) and log a one-time info-level `error_log` upgrade notice, emitted only when `GCORE_LOG_LEVEL` is `info` or `debug` (default `warning`). Only **stub** behavior is documented; the Pro package is named for reference only.

### 3.1 TemplateManager
- **Access:** `getService('template'|'rendering'|'tera'|'TemplateManager')`. Stub: `Stubs/TemplateManagerStub.php`.
- **CH1 stub:** basic `{{ var }}` substitution (`render`, `renderString`, `escapeHtml`) **works**; form security **works** (CSRF via CacheManager, honeypot, timing, `detectXSS`, `deepSanitize`). Template registration/persistence/Tera engine are no-op/null (`registerTemplate` returns error; `getTemplate`/`listTemplates` null/empty).
- **Pro (CH2):** `gCore\Template\TemplateManagerPro` (`geodineum/gcore-template`).

### 3.2 TopologyManager
- **Access:** `getService('TopologyManager')`. Stub: `Stubs/TopologyManagerStub.php`.
- **CH1 stub:** discovery/registration return `[]`/`false`; `getDimensions()` returns the one topology's site-shape axes (19 named axes over slots 0–19, read-only) for UI only; visualization returns empty nodes/edges.
- **Pro (CH2):** `gCore\Topology\TopologyManagerPro`.

### 3.3 SEOManager
- **Access:** `getService('SEOManager')`. Stub: `Stubs/SEOManagerStub.php`.
- **CH1 stub:** in-memory meta/schema/sitemap/robots (no persistence); ALL GEO/AIO methods (`generateAIMeta`, `generateTLDR`, `extractEntities`, ...) return empty/error (need InferenceManager, also a stub in CH1 ⇒ GEO returns error).
- **Pro (CH2):** `gCore\SEO\SEOManagerPro`.

### 3.4 OptimizationManager
- **Access:** `getService('OptimizationManager')`. Stub: `Stubs/OptimizationManagerStub.php`.
- **CH1 stub:** full no-op/passthrough (lifecycle hooks no-op, `optimize*` return input unchanged); exclusion lists in-memory only; `forceCleanup()` returns a `stub_mode` result.
- **Pro (CH2):** `gCore\Optimization\OptimizationManagerPro`.

### 3.5 ManifestManager
- **Access:** `getService('ManifestManager')`. Stub: `Stubs/ManifestManagerStub.php`.
- **CH1 stub:** minimal PWA manifest + basic service-worker registration; icon validation hardcoded `valid:false`; install tracking/stats no-op; cache invalidation no-op.
- **Pro (CH2):** `gCore\Manifest\ManifestManagerPro`.

### 3.6 MetricsManager
- **Access:** `getService('MetricsManager')`. Stub: `Stubs/MetricsManagerStub.php`.
- **CH1 stub:** StateManager-backed counters + latency window **work when StateManager present** (`trackMetric`, `getCacheHitRatio`, `getLatencyStats`, `getOpsPerSecond`), else no-op. `getMetricDetails()` is **always** `[]` (Pro-only).
- **Pro (CH2):** `gCore\Metrics\MetricsManagerPro`.

### 3.7 AnalyticsManager
- **Access:** `getService('AnalyticsManager')`. Stub: `Stubs/AnalyticsManagerStub.php`.
- **CH1 stub:** StateManager-backed daily visitor/pageview counters + `getCacheEfficiency` **work when StateManager present** (privacy-first SHA-256 hash, no PII); `getVisitorJourneys`/`getTopPages`/`getVisitorResourceCosts`/`getMetricHistory` + multi-day all `[]` (today-only).
- **Pro (CH2):** `gCore\Analytics\AnalyticsManagerPro`.

### 3.8 InferenceManager
- **Access:** `getService('InferenceManager')`. Stub: `Stubs/InferenceManagerStub.php`.
- **CH1 stub:** all ML methods (`generateText`, `chat`, `generateEmbeddings`, `batchInference`, model management) return `success=false` / `[]` / `false` with error `requires gcore-inference`. SEOManager GEO/AIO depends on this.
- **Pro (CH2):** `gCore\Inference\InferenceManagerPro`.

### 3.9 TranslateManager
- **Access:** `getService('TranslateManager')`. Stub: `Stubs/TranslateManagerStub.php`.
- **CH1 stub:** returns content untranslated, single default language; `setCurrentLanguage` false, `renderLanguageSwitcher` empty, `isAvailable()` false; all methods no-op.
- **Pro (CH2):** `gCore\Translate\TranslateManagerPro`.

### 3.10 EcommerceManager
- **Access:** `getService('EcommerceManager')`; `getInstance()`. Stub: `Stubs/EcommerceManagerStub.php`.
- **CH1 stub:** adapter auto-detect (shipped `WooCommerceAdapter`) + delegation for cart/product/inventory (`getCart`, `addToCart`, `getProduct`, `getStock`, ...); caching/analytics/checkout-security all no-op (`validateCheckoutRate` always true, `trackCartEvent` no-op, `getCartAbandonmentRate` returns -1.0).
- **No Pro package yet** — the stub is the ONLY implementation (`register.php`: "EcommerceManager has no Pro package yet").

### 3.11 MollieManager
- **Access:** `getService('MollieManager')`. Stub: `Stubs/MollieManagerStub.php`; interface `Modules/Core/Interfaces/Extensions/MollieManagerInterface.php`; `services.yaml` priority 109.
- **CH1 stub:** reports mode `unconfigured` and **refuses** every money-moving call (`setApiKey`, `createPayment`, `capturePayment`, `refundPayment`, `handleWebhook`) instead of returning a plausible success; record readers return `null`/`[]`. Webhook route: §7.2.
- **Pro (CH2):** `gCore\Mollie\MollieManagerPro` (`geodineum/gcore-mollie`).

### 3.12 PlanningManager
- **Access:** `getService('PlanningManager')`. Stub: `Stubs/PlanningManagerStub.php`; interface `Modules/Core/Interfaces/Extensions/PlanningManagerInterface.php`; `services.yaml` priority 112.
- **CH1 stub:** `handle(string $siteId, string $action, array $input, array $actor): array` refuses every action; `tick()` and `actions()` return `[]`. Route: §7.2.
- **Pro (CH2):** `gCore\Planning\PlanningManagerPro` (`geodineum/gcore-planning`).

> **Public extension point:** `EcommerceAdapterInterface` (`Modules/Core/Interfaces/EcommerceAdapterInterface.php`) is the public contract for third-party platform adapters. The shipped `WooCommerceAdapter` concrete class is internal.

---

## 4. INTERNAL — Install/Deploy-time managers

None in Chapter 1.

---

## 5. INTERNAL PLUMBING (NOT build-with surface)

The manager **class** is the API; the helper/trait/adapter/value-object classes beneath it are internal. Listed once here, not per manager.

| Class / trait | Role | Source |
|---|---|---|
| `ManagerConfigTrait` | shared config/secret layering for ~all managers (`gcoreLoadConfig`/`gcoreSetConfig`/`gcoreResolveStorage`/`gcoreGetSecret` via `GCORE_MGR_CONFIG_*` / `GCORE_MGR_SECRETS_*` FCALL; DEFAULTS → ValKey per-site → `$config` merge) | `Modules/Core/Shared/ManagerConfigTrait.php` |
| `StateManagerAware` (trait) | lazy StateManager access + distributed counter/window/dedup/rate-limit helpers (used by APIManager, SecurityManager, ResourceManager, Metrics/Analytics stubs) | `Modules/Managers/Traits/StateManagerAware.php` |
| `ExtensionManagerErrorHandling` (trait) | extension-load error handling | `Modules/Core/Shared/ExtensionManagerErrorHandling.php` |
| `DependencyResolver` + `DependencyBundle` | The only real dependency machinery: dependency graph, topological load order, cycle detection with `CircularDependencyException`, strict/relaxed/auto-fix strategies. **CLI-only** — `DependencyBundle` is instantiated solely by `DependencyResolver`, which is reached solely from `admin/cli/dependency-resolver.php`. Never touched on the request path | `Modules/Core/Utils/DependencyResolver.php`; `Modules/Core/Shared/DependencyBundle.php` |
| `gNodeStorageAdapter` | wraps gNode-Client `getStorage()` with site namespacing + Lua; SINGLE shared instance injected to all managers | `Modules/Storage/gNodeStorageAdapter.php` (injected `gCore.php`) |
| `StorageFactory` + `StorageInterface` + `gNodeDetector` | free-tier adapter selection (explicit `adapter` config; else `valkey` when a gNode client is present; else `transient` in WordPress; else `memory` — APCu and file adapters are not implemented), adapter contract, gNode availability probe | `Modules/Storage/` (e.g. `CacheManager.php`) |
| `ExtensionResolver` + `register.php` | the stub↔Pro dispatcher (see §1.5); builders never call directly | `Modules/Core/Utils/ExtensionResolver.php`; `Modules/Managers/Stubs/register.php` |
| `ConfigLoader` | per-request static cache over a four-tier load with backfill: APCu (keyed on the ValKey constellation-generation counter) → ValKey → `config/compiled.php` (OPcache'd) → YAML parse | `Modules/Core/Utils/ConfigLoader.php` |
| `TopologyParser` | Dependency pre-init at `initializeService()` — **hardcoded, not YAML-driven**: `resolveDependencies()` returns edges for ErrorManager/CacheManager/SecurityManager/APIManager only and `[]` for every other service; `isServiceRequired()`/`getServiceType()`/`getServiceImplementation()` ignore `services.yaml` entirely. **No circular-dependency detection.** Single call site: `gCore.php` | `Modules/Core/Utils/TopologyParser.php` |
| `SelfContainedErrorHandler` | dependency-free logging used during early init before ErrorManager is available | `Modules/Core/Utils/SelfContainedErrorHandler.php` |
| Per-manager private helpers/value-objects | e.g. AssetManager `convertFaceMappingToManifest`/`getFacePosition`; StateManager `getStateHashKey`/`serialize`/`notifyObservers`; `WooCommerceAdapter` concrete impl | (in respective manager dirs) |

---

## 6. CONSUMES / REQUIRES & ADHERENCE

### 6.1 Consumes / requires
- **gNode-Client** (`gCore\gNode\gNodeClient`, PSR-4, separate package): injected early at `gCore.php` via `forSite(site_id, environment, overrides)`; provides ValKey storage, FCALL surface, broadcast, streams, format manager, the published axes of a shape. Optional per site — absence is a logged warning, gCore continues on YAML topology — but FormatManager (`gnode_required=true`) and all extension-gated methods fail without it.
- **ValKey** (Redis-compatible, via gNode-Client or free-tier `StorageInterface` adapter): the common backend. Per-site topology key `{site_id}:gcore:config:services`; manager config/secrets in `{site_id}:gcore:config:<Manager>` / `:secrets:<Manager>` via `GCORE_MGR_CONFIG_*` / `GCORE_MGR_SECRETS_*` Lua functions.
- **WordPress** (optional, `defined('ABSPATH')`): CookieManager/WordPressManager/VersionManager/StateManager register hooks and use `$wpdb`/options; UI and DB features no-op outside WP.

### 6.2 Dependency / init order (priority-ascending; `gCore.php` bootstrapRequiredServices)
SecurityManager(1) → ErrorManager(2)/CapabilityManager(2) → CacheManager(3) → TemplateManager(4)/StateManager(4)/WordPressManager(4) → FormatManager(5)/TopologyManager(5) → APIManager(6) → SEOManager(7) → OptimizationManager(8) → ManifestManager(9); feature tier CookieManager(12)/MetricsManager(15)/ResourceManager(23); extension tier 100+ (Translate 100, Inference 101, Analytics 102, Comms 104, Mollie 109, Ecommerce 110, Planning 112, Asset 115).

> **`priority` orders initialization; the YAML `dependencies:` arrays do not.** `bootstrapRequiredServices` sorts by `priority` ascending and instantiates only the 7 services flagged `required: true` (Security, Error, Cache, Template, SEO, Optimization, Manifest) plus the separately-initialized `gnode_client`; everything else is lazy on first `getService()`. Per-service dependency pre-init goes through `TopologyParser::resolveDependencies()`, whose graph is hardcoded for four managers only — so a `dependencies:` entry in `services.yaml` is documentation, not a load-order instruction. **Nothing detects a dependency cycle at runtime** (§5: the cycle-detecting `DependencyResolver`/`DependencyBundle` pair is CLI-only).

Key runtime edges: CookieManager → ErrorManager + CacheManager (**hard**, `gCore.php`). APIManager → SecurityManager (**hard 503** if absent) + StateManager (soft). ResourceManager → CacheManager/OptimizationManager/MetricsManager/StateManager (all optional, graceful). SecurityManager → StateManager (rate-limit tier-2) + gNode-Client (tier-0/1). VersionManager → CacheManager. SEOManager(stub) → InferenceManager(stub) ⇒ GEO returns error in CH1.

### 6.3 Adherence flags
- **`services.yaml` role.** `compile-config.php` compiles it into ValKey `{site_id}:gcore:config:services` (runtime fast-path) and it is the Tier-2 fallback (`gCore.php`); its `category`/`priority` fields are **load-bearing** — they drive init order. The `class:` field is **vestigial for resolution**: `getService` reads it but `ExtensionResolver::resolve()` (from the authoritative `register.php`) overrides it. Every manager row's `class:` equals its `register.php` class. `VersionManager` has no row, so `getService('VersionManager')` throws `Unknown service`. After editing `services.yaml`, re-run `compile-config.php` to refresh the ValKey copy.
- **SecurityManager is a REAL Base manager.** `register.php` does not list it as a stub; in-memory roles when ValKey is absent are a documented Base limitation, not a Pro gate.
- **CommsManager is a real in-tree class** (§2.13). The unreferenced `Stubs/CommsManagerStub.php` is not what `getService('CommsManager')` returns. The class stamps top-level `environment` on its test message and the Geodineum-COMMS daemon enforces the non-prod dry-run gate.

### 6.4 The universal lifecycle contract
Every manager implements **`ModuleInterface`** (`Modules/Core/Interfaces/ModuleInterface.php`): `getInstance(): self`, `initialize(array $config=[]): void`, `getConfig(): array`, `updateConfig(array $config): void`, `isInitialized(): bool`, `getStatus(): array`. This is the single build-with lifecycle contract — document/expect it once across all managers. Extension-tier managers additionally implement `Modules/Core/Interfaces/Extensions/<Name>ManagerInterface`, which **are** the public per-manager contracts. `MicroserviceInterface`/`MicroserviceFactoryInterface` (gCore health loop, `gCore.php`) are internal.

### 6.5 Extension-provided capabilities gCore consumes (cross-reference)
gCore is a **consumer** of gNode signed daemon extensions, not their owner — those extensions compile into the gNode daemon (`GNODE_EXT_DIR`) and define their own contracts (print with **`geodineum daemon contract <ext>`**). The managers that reach them:
- **TemplateManager / ResourceManager** → gNode-CMS template commands (`render_template`, `render_string`, `serve_fragment`) + content/asset commands.
- **AssetManager / ResourceManager** → gNode-Client's asset and manifest methods, which issue gNode-CMS `GNODE_ASSET_*` FCALLs + `asset_bundle` / `manifest_*` (the daemon background bundle builder).
- **CommsManager** (`Modules/Comms/CommsManager`) → the Geodineum-COMMS message contract (`{site_id}:gnode:comms:{env}`), not a gNode extension.

These are wire dependencies on the **daemon's** surface; the authoritative definitions live in each extension's `CONTRACT.md` (`geodineum daemon contract cms|broker|observe|topo|signals`) and in `gNode/COMMAND_SCHEMA.md`, never duplicated here.

---

## 7. HOST SURFACES (WordPress MU-plugin, CLI, environment)

### 7.1 Early page cache — `gcore-mu/early-page-cache.php`

Runs at MU-plugin stage and serves a cached full page before WordPress loads. Reads only; the writer is gTemplate's full-page cache, and the two must agree on key and payload.

| Aspect | Behaviour |
|---|---|
| Skipped | non-GET; CLI, cron, AJAX, XML-RPC; URIs containing `/wp-admin`, `/wp-login`, `/wp-signup`, `/wp-cron`, `/wp-json`; cookies `wordpress_logged_in*`, `comment_author*`, `gcore_viewkey`, `gan_access`, `geodine_alpha_door`, `__Host-geodine_alpha`; query params `preview`, `customize_changeset_uuid`, `wp-preview`, `nocache`, `alpha` |
| Site id | `GCORE_SITE_ID` (server variable or env, `^[a-z0-9_]+$`), else `Host` without `www.` and port, dots and hyphens → `_` |
| Key | `{<site>}:cache:page:<md5(path + sorted query without utm_source, utm_medium, utm_campaign, fbclid, gclid, ref)>` |
| Read | `FCALL GNODE_CACHE_GET [key, site]`; payload JSON `{html, cached_at, headers}` |
| Hit | `X-Cache: HIT-EARLY` (`HIT-EARLY-304` when `If-None-Match` equals the `ETag`), `ETag`, `Cache-Control: public, max-age=60, stale-while-revalidate=300`, `X-Cache-Age` |
| Replayed headers | only `Content-Security-Policy` and `Strict-Transport-Security` lines from `payload.headers` (no CR/LF); nothing else becomes a header |
| Miss / error | WordPress handles the request |

### 7.2 WordPress REST routes (`gcore-mu/wp-hooks.php`, namespace `gcore/v1`)

| Route | Method | Access |
|---|---|---|
| `/status`, `/health` | GET | public |
| `/gnode-status`, `/services`, `/topology`, `/topology/schema` | GET | `manage_options` |
| `/mollie/webhook` | POST | public callback; the manager re-fetches the payment rather than trusting the body |
| `/planning/<action>` (`[a-z][a-z._]{1,48}`) | POST | decided in the route (planner by capability, agent by capability session cookie `__Host-gcore_plan`, else public) and checked again by `PlanningManager` |

The wp-admin Comms page also registers AJAX actions `gcore_comms_save_settings`, `_test_channel`, `_get_messages`, `_get_stats`, `_get_global_stats`, `_get_all_messages`, `_get_sites` (nonce `gcore_comms_nonce`).

### 7.3 Standalone helpers (`gcore-standalone.php`)

`gcore_init(array $config = [])`, `gcore()`, `gcore_shutdown(bool $graceful = true)`, `gcore_is_initialized()`, `gcore_is_wordpress()`, `gcore_get_gnode_client()`, `gcore_get_template_manager()`, `gcore_get_topology_manager()`, `gcore_get_format_manager()`. `bootstrap.php` defines `gcore_get_error_manager()`, `gcore_get_cache_manager()`, `gcore_get_security_manager()`, `gcore_get_api_manager()`.

### 7.4 CLI

`php gCoreCLI.php <command>`: `help`, `list`, `status`, `service`, `topology`, `config`, `test`, `schema`, `dependency`, `check-capabilities`. Tools under `admin/cli/`: `capability-checker.php`, `config-manager.php`, `dependency-resolver.php`, `schema-validator.php`, `service-manager.php`. `scripts/compile-config.php` compiles `services.yaml` into ValKey and `config/compiled.php`; `scripts/gen-public-api.php` regenerates `PUBLIC_API.md`; `scripts/cli/gcore-contract.sh` prints this contract.

### 7.5 Environment

| Name | Read by | Meaning |
|---|---|---|
| `VALKEY_HOST`, `VALKEY_PORT` | `ConfigLoader`, `CacheManager`, `gNodeDetector`, MU loader | ValKey endpoint; defaults `127.0.0.1`, `47445` |
| `VALKEY_USER`, `VALKEY_CREDS_PATH`, `VALKEY_PASSWORD_FILE` | `Bootstrap/EcosystemConfigLoader.php` | credential source (user; credential file path; password file override) |
| `REDIS_HOST`, `REDIS_PORT` | `gNodeDetector` | fallback for `VALKEY_HOST` / `VALKEY_PORT` |
| `GCORE_SITE_ID` | `ConfigLoader`, early page cache, `SelfContainedErrorHandler` (also as constant) | site id; wins over any Host-derived id |
| `GCORE_BASE_PATH`, `GCORE_CONFIG_PATH`, `GCORE_CACHE_PATH`, `GCORE_LOG_PATH` | `bootstrap.php` | framework root and directories (also constants) |
| `GCORE_PATH`, `GCORE_FRAMEWORK_PATH` (constant) | `gcore-mu/gcore-loader.php` | framework location for the MU loader; it falls back to `/opt/geodineum/gCore` |
| `GCORE_LOG_LEVEL`, `GCORE_DEBUG`, `GCORE_DISPLAY_ERRORS` | `SelfContainedErrorHandler`, `gCore.php`, `ValKeyStorage`, `bootstrap.php` | logging verbosity (default `warning`); debug output; `1` shows PHP errors |
| `GCORE_DISABLED_EXTENSIONS` | `ExtensionResolver` | comma list or `*`: pin the stub slot (§1.5) |
| `GCORE_PRO_DIR` | `bootstrap.php` | Pro overlay directory (§1.6) |
| `GCORE_OPEN_BASEDIR`, `GEODINEUM_LOG_DIR`, `GEODINEUM_BOOTSTRAP_FILE`, `GEODINEUM_BOOTSTRAP_DEV` | `bootstrap.php`, `Bootstrap/EcosystemConfigLoader.php` | per-pool `open_basedir`; log directory; ecosystem config file; `1` skips its ownership/mode check |
| `GEODINEUM_ENV` | `gcore-mu/wp-hooks.php`, dashboard | environment name when `WP_ENVIRONMENT_TYPE` is unset |
| `GNODE_TOPOLOGY_NAMESPACE` | MU hooks | topology namespace; default `geodineum` |
| `GCORE_MIN_VERSION` | `gCore.php` | minimum supported version (default from config, else `0.1.0`) |
| `GNODE_COMMS_SUPER_ADMINS` | `Modules/Comms/CommsManager` | constant: users who may reach every site's Comms page |
