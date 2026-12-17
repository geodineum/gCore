# gCore :: CONTRACT primer (SCN)

> one-line: SCN primer — TRUTH = code on disk, point-in-time compression. Companion: CONTRACT.md (authoritative). CH1 surface only; Pro managers = CH2 (excluded).

## ::ROLE
SPR: gCore = manager-of-managers PHP framework (WP + standalone) over gNode-Client + ValKey.
→ singleton service container bootstraps + lifecycles + discovers a roster of first-party managers.
→ stateless yet state-aware: ValKey-backed config/state, per-site isolation, graceful degradation when gNode absent.
→ ALL first-party managers = PUBLIC build-with surface ∀ manager. CH1 status splits on ON-DISK reality, not services.yaml.

## ::ANCHOR
container = gCore::getInstance() (gCore.php) → initialize() (gCore.php) → getService(name|alias|capabilities) (gCore.php; capabilities = axis⇒word/range map on component layer).
capability aliases = 16 aliases → 6 managers (gCore.php: CAPABILITY_ALIAS_MAP):
  security|auth|crypto → SecurityManager
  cache|storage → CacheManager
  template|rendering|tera → TemplateManager
  format|detection|conversion|validation → FormatManager
  error|logging → ErrorManager
  api|rest → APIManager
classifier = register.php $baseManagers vs $stubOnlyManagers (Modules/Managers/Stubs/register.php), corroborated by `ls Modules/Managers/Base/`.
  REAL BASE = Base/<Name>/<Name>.php exists; ExtensionResolver 'stub' slot IS the canonical Base class (no Pro).
  CH1 STUB = no Base/ dir; 'stub' slot = Stubs/<Name>Stub.php — NOT uniformly no-op: AnalyticsManagerStub (visitor hashing + per-day counters) and MetricsManagerStub (reads live {site}:metrics) ARE the free impl; Translate/Manifest/Topology stubs touch no state; Mollie/Planning stubs refuse every action. Pro may ship CH2 via geodineum/gcore-<short>, but seams (below) are the preferred route.
seams = gCore\Modules\Core\Seams — named points in FREE code an optional impl may fill; UNFILLED ⇒ nothing happens, free behaviour stands.
  apply(name,value,...)⇒value (transform, unfilled=identity) | signal(name,...)⇒void (event, unfilled=no-op) | fill(name,fn,prio)⇒bool | filled(name) | block(name) refuse every filler in this process | state()⇒name=>count (-1 blocked) | reset() test seam.
  CATALOGUE names: analytics.event (signal) · metrics.decorate (transform) · translate.alternates (transform) · money.exact (transform, null unfilled).
  INVOKER guards, not the filler: every filler wrapped in catch(\Throwable) because catch(\Exception) misses \Error. A throwing filler costs its own contribution only.
  undeclared name ⇒ fill() refuses + logs (a typo'd filler is indistinguishable from one never reached).
  null-fallback = UNCHANGED, not quietly worse: money.exact unfilled ⇒ null ⇒ caller MUST fail closed, never float arithmetic.
  CATALOGUE = declared surface (absent ⇒ unsellable, nothing would call it); state() = measured surface (what a probe reads).
  Pro registration = composer extra.gcore.bootstrap callable, collected by bootstrap.php's Pro overlay, invoked inside catch(\Throwable) ⇒ a package that fatals on register leaves seams unfilled + 1 log line, site unaffected.
  WHY ≠ substitution: substitution forces a paid impl to re-implement the free manager to extend it, so its \Error removes the free behaviour too.
  Pro overlay (bootstrap.php) reads gCore-*/composer.json under GCORE_PRO_DIR | <gCore parent>/pro/gCore | /opt/geodineum/pro/gCore.
≠ classifier: services.yaml is advisory metadata, NOT the authoritative classifier (see §6.3).
roster = 25 managers = 12 Base/ dirs + CommsManager (Modules/Comms/) + 12 stub-only.
  $baseManagers = State, WordPress, Asset, Comms (4); $stubOnlyManagers = 12; other 9 Base/ dirs (Security, Error, Cache, Format, API, Cookie, Resource, Version, Capability) are core-loaded.
key types: ModuleInterface (universal lifecycle ∀ manager: getInstance/initialize/getConfig/updateConfig/isInitialized/getStatus); per-manager <Name>ManagerInterface in Modules/Core/Interfaces/Extensions/ (the public per-manager contracts).

## ::ARCHITECTURE
service container init (gCore.php):
  config (config/default.yaml + runtime) → gNode-Client early init (gCore.php) → load topology (ValKey {site_id}:gcore:config:services canonical (gCore.php) | services.yaml fallback (gCore.php)) → microservice factories → bootstrapRequiredServices (priority-ascending) → optionally-requested services → universal config injection (gCore.php: site_id/node_id/storage/gnode_client) → gNodeStorageAdapter singleton injection (gCore.php).
lazy-load: getService() on uninitialized → initializeService() registers before initialize() (recursion-guard).
base-vs-stub resolution = ExtensionResolver::resolve() (ExtensionResolver.php), invoked at gCore.php:
  if force-disabled → stub ; elif class_exists(ProClass) → Pro ; else → stub.
  force-disabled source = WP option gcore_disabled_extensions | standalone env GCORE_DISABLED_EXTENSIONS (comma list, `*` = all) ⇒ a standalone app can pin the free path while a Pro package on disk is broken.
  ∀ $baseManagers: 'stub' slot = Base class ⇒ absent-Pro yields FULL Base impl (NOT degraded).
  ∀ $stubOnlyManagers: 'stub' slot = no-op Stub.
  THIS single rule defines 'CH1 status'.
design philosophy: bootstrap-once-per-request singleton; stateless components, state in ValKey; component lookup on the one topology via gNode-Client, local capability→service map otherwise (gCore.php); init order = services.yaml `priority` ASCENDING (7 required:true eager + gnode_client early, rest lazy).
dep pre-init = TopologyParser::resolveDependencies (gCore.php, sole call site) = HARDCODED 4-manager graph (Error/Cache/Security/API), [] ∀ others ⇒ services.yaml `dependencies:` is ADVISORY. NO runtime circular detection; cycle logic (graph + toposort + CircularDependencyException + strict/relaxed/auto-fix) = DependencyResolver+DependencyBundle, CLI-only (admin/cli/dependency-resolver.php).

## ::IO
builder boots: gCore::getInstance()->initialize($config) → $gCore->getService('<alias|Name>').
  getService aliases → 6 managers (see ::ANCHOR). Non-aliased Base managers → getService('<Name>Manager').
  getInstance()-only managers (no getService alias, no services.yaml row; getService throws Unknown service): VersionManager.
each manager surfaces: ModuleInterface lifecycle + getCapabilityVector() (literal PHP method returning declared capabilities) + its <Name>ManagerInterface methods.
gCore introspection: getExtensionStatus() (installed/mode full|stub/class/package), getMissingExtensionPackages(), getServiceRegistry(), getStatus(), isHealthy(), getVersion() (0.2.0), stopService(), enableTestMode()/isTestMode().
gCore ::CONTRACT also covers host surfaces (CONTRACT.md §6.5 extension cross-reference: `geodineum daemon contract <ext>`; §7 early page cache, REST, standalone helpers, CLI, env).

## ::CONTRACT
PROVIDES (build-with manager APIs, accessed via container/getInstance):
  12 Base/: SecurityManager · ErrorManager · CacheManager · FormatManager · APIManager · StateManager · WordPressManager · CookieManager · ResourceManager · AssetManager · VersionManager · CapabilityManager. Plus CommsManager (Modules/Comms/, real, in $baseManagers).
  12 CH1-STUB (interface honored, behavior degraded): TemplateManager · TopologyManager · SEOManager · OptimizationManager · ManifestManager · MetricsManager · AnalyticsManager · InferenceManager · TranslateManager · EcommerceManager · MollieManager · PlanningManager.
CONSUMES:
  gNode-Client → ValKey FCALL (GCORE_MGR_CONFIG_*, GCORE_MGR_SECRETS_*, GNODE_CACHE_*, GNODE_STREAM_*, GNODE_TRANSACTION_*, GNODE_LOCK_*) | streams | broadcast; asset/manifest FCALLs (GNODE_ASSET_*) are issued inside gNode-Client.
  ValKey → per-site keyspace {site_id}:gcore:config:<Manager>, secrets keyspace, cache/state/stream namespaces.
  WP → $wpdb (WordPressManager), hooks/admin/privacy-tools (CookieManager, VersionManager, OptimizationManager), transients (free-tier StorageFactory).
INTERNAL (plumbing classes, NOT build-with): ExtensionResolver + register.php · gNodeStorageAdapter · StorageFactory/StorageInterface/gNodeDetector · ManagerConfigTrait · StateManagerAware · ExtensionManagerErrorHandling + DependencyBundle · ConfigLoader/TopologyParser · SelfContainedErrorHandler · per-manager private helpers/value-objects · concrete WooCommerceAdapter.

## ::MANAGERS
— REAL BASE (CH1 = full impl; Base class canonical, no Pro) —
SecurityManager · public · getService(security|auth|crypto|SecurityManager) · roles/caps (in-memory CH1 by design), CSRF/JWT(HS256/384/512)/API-key, tiered rate-limit (T0 gNode FCALL→T1 luaIncrBy→T2 StateManager→T3 in-proc degraded). NOTE: self-labels 'Stub' but register.php = $baseManagers, no gcore-security ⇒ REAL BASE; do NOT promise Pro. services.yaml core p1.
ErrorManager · public · getService(error|logging|ErrorManager) · PHP error/exception/shutdown capture, dedup(MD5), rate-limit, TTL-by-level, multi-tier storage (gNode zset premium | StorageInterface free), admin email. gNode broadcast methods → false/[] without gNode (degrade, not stub). services.yaml core p2.
CacheManager · public · getService(cache|storage|CacheManager) · distributed cache, multi-site namespacing (gNode path {<site>}:cache:<key>, literal braces; legacy free-tier cache:{site_id}:{node_id}:{key}), dual-mode (free-tier StorageFactory: explicit adapter | valkey if gNode client | transient in WP | memory — no APCu/file | gNode FCALL). Extension-gated methods (streams, broadcast, content/template/asset, format-validation) throw StorageException without gNode. services.yaml core p3.
FormatManager · public · getService(format|detection|conversion|validation|FormatManager) · thin wrapper over gNode-Client FormatManager: register/detect/convert/validate + registry caching. gnode_required=true: ALL ops throw StorageException if use_gnode=false (no local fallback). services.yaml base p5.
APIManager · public · getService(api|rest|APIManager) · REST routing (exact + :param regex), middleware, endpoint registration, CORS, rate-limit (StateManagerAware soft-degrade), auth-delegate→SecurityManager. Standalone(PHP built-in server) + integrated modes. Full CH1. services.yaml base p6.
StateManager · public · getService(StateManager) (no alias) · distributed state, transactions(GNODE_TRANSACTION_*), observers, history, atomic counters, ArrayAccess. gnode_required=false: graceful in-memory cache fallback. Full CH1. services.yaml base p4.
WordPressManager · public · getService(WordPressManager) · DB cloning, DTAP env switching (wp-config swap), GDPR PII scrub. Operates on $wpdb, no gNode. Full CH1. services.yaml base p4.
CookieManager · public · getService(CookieManager) | CookieManager::getInstance() · GDPR consent, AES-256-CBC encrypt-then-MAC(HMAC-SHA256), WP privacy integration, expiry tracking. Full CH1 parity. requires ErrorManager+CacheManager (thrown in CookieManager.php). CookieManager.php; services.yaml feature p12.
ResourceManager · public · getService(ResourceManager) · asset bundling, template-fragment handling, asset caching via gNode. gNode-dependent methods throw StorageException without gNode; basic caching/optimization work without. ResourceManager.php; services.yaml feature p23.
AssetManager · public · getService(AssetManager) · CMS-agnostic asset storage, manifest-driven bundling, bundle retrieval via gNode-Client; graceful in-memory-only fallback. REAL BASE, NOT a stub. AssetManager.php.
VersionManager · public · VersionManager::getInstance() ONLY (no getService alias) · version tracking + cache invalidation, multi-tenant, gNode atomic INCR/DECR fallback to in-memory; storage fallback CacheManager→WP option→file. VersionManager.php.
CapabilityManager · public · getService(CapabilityManager) (no alias) · per-recipient capability links, hash-only: issue/rotate/issueCode/exchangeCode/verify/exchange/session/endSession/revoke. keys {<site>}:cap:<sha256 token> | :cap:subject:<scope>:<subject> | :cap:session:<sha256 sid> | :cap:code:<scope>:<subject> | :cap:secret (lock via GNODE_LOCK_ACQUIRE/RELEASE). services.yaml core p2.
CommsManager · public · getService(CommsManager) = gCore\Modules\Comms\CommsManager (in $baseManagers, no Pro planned; Stubs/CommsManagerStub is unreferenced) · site settings + getRecentMessages/getStats/getDaemonStatus on {site}:gnode:comms:{env} + testChannel XADD stamping top-level environment (non-prod gate in Geodineum-COMMS). services.yaml extension p104.

— CH1 STUB (no Base/ dir; no-op/degraded; Pro ships CH2; one-time info-level upgrade notice, only when GCORE_LOG_LEVEL is info|debug; routed via ExtensionResolver::resolve() at gCore.php) —
  document ONLY stub behavior; name Pro exists, do NOT document Pro methods.
TemplateManager · public · getService(template|rendering|tera|TemplateManager) · CH1 STUB: basic {{var}} substitution + form security (CSRF via CacheManager, honeypot, timing, XSS patterns, deepSanitize) WORK; template registration/persistence/Tera engine = no-op/null. Pro: gCore\Template\TemplateManagerPro (gcore-template).
TopologyManager · public · getService(TopologyManager) · CH1 STUB: discovery/registration return []/false; returns the one topology's site-shape axes (19 named over slots 0-19, read-only, UI-only). Pro: gCore\Topology\TopologyManagerPro.
SEOManager · public · getService(SEOManager) · CH1 STUB: in-memory meta/schema/sitemap/robots (no persistence); ALL GEO/AIO methods empty/error (need InferenceManager). Pro: gCore\SEO\SEOManagerPro.
OptimizationManager · public · getService(OptimizationManager) · CH1 STUB: full no-op/passthrough; exclusion lists in-memory only. Pro: gCore\Optimization\OptimizationManagerPro.
ManifestManager · public · getService(ManifestManager) · CH1 STUB: minimal PWA manifest + basic SW registration; icon-validation hardcoded false; install-tracking no-op. Pro: gCore\Manifest\ManifestManagerPro.
MetricsManager · public · getService(MetricsManager) · CH1 STUB: StateManager-backed counters/latency-window WORK when StateManager present, else no-op; getMetricDetails always [] (Pro-only). Pro: gCore\Metrics\MetricsManagerPro.
AnalyticsManager · public · getService(AnalyticsManager) · CH1 STUB: StateManager-backed daily visitor/pageview counters + cache-efficiency WORK when StateManager present; journeys/top-pages/resource-costs/multi-day all []. privacy-first sha256 hash, no PII. Pro: gCore\Analytics\AnalyticsManagerPro.
InferenceManager · public · getService(InferenceManager) · CH1 STUB: all ML methods success=false error 'requires gcore-inference'. Pro: gCore\Inference\InferenceManagerPro. SEOManager GEO/AIO depends on this.
TranslateManager · public · getService(TranslateManager) · CH1 STUB: returns content untranslated, single default language, all methods no-op, isAvailable()=false. Pro: gCore\Translate\TranslateManagerPro.
EcommerceManager · public · getService(EcommerceManager) · CH1 STUB: adapter auto-detect (WooCommerceAdapter shipped) + delegation for cart/product/inventory; caching/analytics/checkout-security all no-op. NO Pro package yet — stub IS the ONLY impl.
MollieManager · public · getService(MollieManager) · CH1 STUB: mode 'unconfigured', REFUSES every money-moving call; route POST gcore/v1/mollie/webhook. Pro: gCore\Mollie\MollieManagerPro. services.yaml p109.
PlanningManager · public · getService(PlanningManager) · CH1 STUB: handle() refuses every action, tick()/actions() []; route POST gcore/v1/planning/<action>. Pro: gCore\Planning\PlanningManagerPro. services.yaml p112.

— INTERNAL-LIFECYCLE/PLUMBING SET (NOT build-with) —
ExtensionResolver + register.php (THE stub↔Pro dispatcher; architecturally load-bearing) · gNodeStorageAdapter (single shared instance injected gCore.php) · StorageFactory + StorageInterface + gNodeDetector (free-tier adapter selection behind Cache/Error/State: memory|transient|valkey) · ManagerConfigTrait (config/secret layering DEFAULTS→ValKey-per-site→$config; ManagerConfigTrait.php) · StateManagerAware trait (counter/window/dedup/rate-limit helpers; used by API/Security/Resource/Metrics-stub/Analytics-stub) · ExtensionManagerErrorHandling + DependencyBundle · ConfigLoader + TopologyParser · SelfContainedErrorHandler (dependency-free early-init logging) · per-manager private helpers/value-objects (Asset convertFaceMappingToManifest/getFacePosition; State getStateHashKey/serialize/notifyObservers) · EcommerceAdapterInterface = public extension-point, concrete WooCommerceAdapter = internal.

## ::HOST
early page cache (gcore-mu/early-page-cache.php, MU stage, read-only; writer = gTemplate): GET only; skips cli/cron/ajax/xmlrpc, /wp-admin /wp-login /wp-signup /wp-cron /wp-json, cookies wordpress_logged_in* comment_author* gcore_viewkey gan_access geodine_alpha_door __Host-geodine_alpha, params preview customize_changeset_uuid wp-preview nocache alpha.
  site id = GCORE_SITE_ID ([a-z0-9_]+) else Host (no www/port, [.-]→_). key = {<site>}:cache:page:<md5(path + sorted query minus utm_source utm_medium utm_campaign fbclid gclid ref)>. FCALL GNODE_CACHE_GET [key, site] → JSON {html, cached_at, headers}.
  hit ⇒ X-Cache HIT-EARLY (HIT-EARLY-304 on matching ETag), ETag, Cache-Control public max-age=60 stale-while-revalidate=300, X-Cache-Age; replays ONLY Content-Security-Policy + Strict-Transport-Security lines from payload.headers (no CR/LF). miss/error ⇒ WordPress.
REST gcore/v1 (gcore-mu/wp-hooks.php): GET /status /health public; GET /gnode-status /services /topology /topology/schema manage_options; POST /mollie/webhook public (manager re-fetches payment); POST /planning/<action> public route, actor decided in route + re-checked by PlanningManager. wp-admin AJAX gcore_comms_{save_settings,test_channel,get_messages,get_stats,get_global_stats,get_all_messages,get_sites}.
standalone helpers (gcore-standalone.php): gcore_init gcore gcore_shutdown gcore_is_initialized gcore_is_wordpress gcore_get_gnode_client gcore_get_template_manager gcore_get_topology_manager gcore_get_format_manager; bootstrap.php: gcore_get_{error,cache,security,api}_manager.
CLI: gCoreCLI.php {help list status service topology config test schema dependency check-capabilities}; admin/cli/{capability-checker config-manager dependency-resolver schema-validator service-manager}.php; scripts/compile-config.php, scripts/gen-public-api.php, scripts/cli/gcore-contract.sh.
env: VALKEY_HOST VALKEY_PORT (def 127.0.0.1:47445) VALKEY_USER VALKEY_CREDS_PATH VALKEY_PASSWORD_FILE REDIS_HOST REDIS_PORT GCORE_SITE_ID GCORE_BASE_PATH GCORE_CONFIG_PATH GCORE_CACHE_PATH GCORE_LOG_PATH GCORE_PATH GCORE_LOG_LEVEL(def warning) GCORE_DEBUG GCORE_DISPLAY_ERRORS GCORE_DISABLED_EXTENSIONS GCORE_PRO_DIR GCORE_OPEN_BASEDIR GCORE_MIN_VERSION GEODINEUM_ENV GEODINEUM_LOG_DIR GEODINEUM_BOOTSTRAP_FILE GEODINEUM_BOOTSTRAP_DEV GNODE_TOPOLOGY_NAMESPACE; consts GCORE_FRAMEWORK_PATH GNODE_COMMS_SUPER_ADMINS.

## ::USECASES
→ boot a WP or standalone app on gNode/ValKey with one container, get auth + cache + state + REST + error-capture out of the box.
→ build REST API (APIManager) with middleware + SecurityManager auth + StateManager rate-limit.
→ multi-tenant cache/state with per-site isolation + gNode distributed coherence (or free-tier fallback).
→ GDPR cookie consent + DTAP DB clone/scrub (CookieManager, WordPressManager).
→ asset/manifest bundling + version-keyed cache busting.
→ CH1-stub managers give a stable build-with interface today; drop in CH2 Pro package later with no code change.
→ serve a cached full page before WordPress loads (gcore-mu/early-page-cache.php).

## ::LIMITATIONS
CH1 stub degradations: 12 stub managers honor interface but no-op/degrade core features (see ::MANAGERS); SEO GEO/AIO blocked (InferenceManager stub → error); Metrics/Analytics need StateManager else no-op; Mollie/Planning refuse; Ecommerce stub IS only impl (no Pro yet).
REAL-BASE in-tree limitations (NOT stubs): SecurityManager roles in-memory-only (no ValKey persistence CH1); FormatManager throws without gNode (no local fallback); CacheManager/ResourceManager extension-gated methods throw StorageException without gNode; ErrorManager broadcast → false/[] without gNode; StateManager TTL-on-counter not applied via FCALL, history = single JSON string not LIST, deletion via __DELETED__ marker; VersionManager no getService alias.
gotchas: services.yaml `class:` is VESTIGIAL for resolution — ExtensionResolver(register.php) OVERRIDES it (gCore.php); but `category`/`priority` ARE load-bearing (init order, gCore.php) + services.yaml is the compile-config→ValKey source + Tier-2 fallback (NOT dead). every services.yaml class: equals its register.php class (re-run compile-config after edits to refresh ValKey). Classify managers from register.php/on-disk, never services.yaml class. SecurityManager = REAL BASE. non-prod gate: Modules/Comms/CommsManager stamps top-level environment; Geodineum-COMMS daemon enforces dry-run.
failure modes: APIManager auth → hard 503 if SecurityManager absent (not graceful). CookieManager hard dep ErrorManager+CacheManager. singleton-only (no DI). circular topology → NOT detected at runtime (TopologyParser has no cycle check; the detecting pair is CLI-only) ⇒ a cycle presents as recursion/partial init, not an exception. one gCore instance/process (no clone/wakeup).

## ::GRAPH
DEPENDS_ON: gCore → gNode-Client → ValKey ; gCore → ConfigLoader/TopologyParser/ExtensionResolver ; ∀ ValKey-managers → gNodeStorageAdapter (singleton) ; FormatManager → gNode-Client (hard) ; CookieManager → ErrorManager + CacheManager (hard) ; APIManager → SecurityManager (hard 503) + StateManager (soft) ; SecurityManager → StateManager (T2 rate-limit) + gNode-Client (T0/T1) ; VersionManager → CacheManager ; ResourceManager → CacheManager+OptimizationManager+MetricsManager+StateManager (all soft) ; SEOManager(stub) → InferenceManager(stub) ⇒ GEO/AIO=error
PROVIDES_TO: gCore.getService → builder app/plugin code ; managers → <Name>ManagerInterface contracts (Modules/Core/Interfaces/Extensions/).
ADHERES_TO: ModuleInterface ∀ manager (universal lifecycle) ; init/priority-ascending load order (gCore.php bootstrapRequiredServices): Security(1)→Error/Capability(2)→Cache(3)→Template/State/WordPress(4)→Format/Topology(5)→API(6)→SEO(7)→Optimization(8)→Manifest(9); feature Cookie(12)/Metrics(15)/Resource(23); extension 100+ (Translate100 Inference101 Analytics102 Comms104 Mollie109 Ecommerce110 Planning112 Asset115) ; CommsManager message ⊨ Geodineum-COMMS message contract ; classifier ⊨ register.php $baseManagers/$stubOnlyManagers (services.yaml NON-authoritative, advisory metadata).
ISOLATED_FROM (CH2 Pro, EXCLUDED): all gcore-<short> Pro packages — TemplateManagerPro, TopologyManagerPro, SEOManagerPro, OptimizationManagerPro, ManifestManagerPro, MetricsManagerPro, AnalyticsManagerPro, InferenceManagerPro, TranslateManagerPro, MollieManagerPro, PlanningManagerPro, (no EcommerceManagerPro yet) ; CH2 Pro managers (out of scope) ; Pro method surfaces — named only, never documented here.

## ::LATENT
- "CH1 status = register.php on-disk classifier, NOT services.yaml (advisory metadata)"
- "ExtensionResolver one rule: $baseManagers absent-Pro ⇒ FULL Base ; $stubOnlyManagers ⇒ Stub (free behaviour varies)"
- "ALL first-party managers are PUBLIC build-with surface; stub ≠ private"
- "REAL-BASE degradations are in-tree gNode-gating/in-memory-by-design, NOT stub-vs-Pro splits"
- "getService aliases (16→6) vs getInstance()-only managers (Version)"
- "universal config + gNodeStorageAdapter singleton injection at gCore.php; ModuleInterface ∀ manager"
- "SecurityManager is REAL BASE, no Pro promised"
- "init order = `priority` ONLY; `dependencies:` advisory; TopologyParser hardcodes 4 managers; NO runtime cycle detection (DependencyResolver/DependencyBundle = CLI-only)"
