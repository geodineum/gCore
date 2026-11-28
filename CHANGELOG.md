# Changelog

All notable changes to this project are documented here. The format follows Keep a Changelog.

## [0.2.0] — unreleased

### Added

- `CapabilityManager`: per-recipient capability links with hash-only storage, a short typed code in place of the link, and sessions.
- `MollieManager` and `PlanningManager` slots (stubs that refuse every action), with the `gcore/v1/mollie/webhook` and `gcore/v1/planning/<action>` routes.
- Seams: named extension points in the free code (`analytics.event`, `metrics.decorate`, `translate.alternates`, `money.exact`).
- `GCORE_DISABLED_EXTENSIONS` pins the free path outside WordPress.
- Early page cache replays only the render's `Content-Security-Policy` and `Strict-Transport-Security` headers; a request carrying `?alpha` or a session cookie bypasses it.

### Changed

- `CommsManager` resolves to the in-tree `gCore\Modules\Comms\CommsManager`; the unreferenced `CommsManagerStub` is no longer used.
- An uncaught exception is logged to the PHP error log and answered 500.
- Requires PHP 8.1; ext-redis 5.2 or newer.
- `SecurityManager` no longer carries a `require_2fa` default.

### Removed

- `InstallManager`, `HtaccessManager`, `IPBlockManager`, `BackupManager`, `ValKeyConnectionPool` and the ValKey and HSM backends of `SecretsManager`: nothing called them.

### Fixed: Comms settings kept what the page does not show

- The wp-admin Comms page saved only its own sections and replaced the record, so an autosave erased `addressed` (the types COMMS may send to one person: the sign-in mail, the morning digest). Sections the form does not send are now kept.
- The page shows and edits the addressed types and the daily cap.

### Breaking: the one topology

- Reads the constellation by shape and discovers services by name on the one topology.
- Registration config is a shape plus axis words; capability-space geometry wording and the template-discovery wrappers over retired client methods are removed.
- Requires gNode-Client 0.2.0 and a daemon on the one topology.

