# `Migrator`

`Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Migrator`

the runs on the migrations of the extensions, for code outside the core. each run is a job, so the history shows it as asked from PHP by the current user; reading the status records nothing.

`final readonly class Migrator`

- `check()`, `migrate()`, `repair()`, `rollBack()`, `handOver()` and `forget()` work on the installation, on the network and on this process's own site, with the extensions registered in this process: each performs its job at once, within the limits of this process, and hands back what it did
- `startCheck()`, `startMigrateRun()` and `startRepair()` start a job of any sites and hand it back at once, with none of them served: `JobControl` performs it, in this process or in any other. each site is served by a process that loads the code of that site
- `startNetworkMigrateRun()` and `startNetworkRepair()` start one of the installation and the network alone in the same way, over the sites the core chooses: those that register what is to be done there (`networkStatus()`)

every call sees the network of this process alone: its sites, its jobs and its runs.

`status()` and the calls that perform their job at once are of the site whose plugins and theme this process loaded. `switch_to_blog()` loads none, so until `restore_current_blog()` they throw a `LogicException`, all but `forget()`, which is of every site. code that goes over the sites reads each by its id (`siteStatus()`) and starts a job of them (`startMigrateRun()`, `JobControl::perform()`)

## methods

### `status()`

```php
status(list<string>|null $extensions = null, array<string, mixed>|null $filter = null, list<string> $sort = [], int $offset = 0, int|null $limit = null): StatusRecord
```

where each migration stands on the installation, on the network and on this site, a window at a time, and how many the filter keeps, as `wp mihratsiia migration status` and the migrations of a site of the REST API read them. the filter is written as `Core::sites()` takes one, as `['state' => ['@in' => ['pending', 'failed']]]`, and the sort names the fields to sort on, each descending where it starts with `-`, as `['-startTime']`; the migrations the sort leaves equal, every one without a sort, stay in the order they would run

parameters:

- `$extensions`, `list<string>|null`: null for every registered extension
- `$filter`, `array<string, mixed>|null`: the migrations to read, every one where null
- `$sort`, `list<string>`: the fields to sort on
- `$offset`, `int`: how many migrations to skip
- `$limit`, `int|null`: how many migrations to read at most, null for every one from the offset on

returns [`StatusRecord`](../running/status-record.md)

throws:

- `LogicException`: while code keeps this process switched to another site (`switch_to_blog()`)
- `InvalidArgumentException`: when an extension id breaks its rule (`ExtensionId`), the filter names a field or an operator the migrations do not open, the sort names a field they are not sorted on, the offset is below 0 or the limit below 1
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, or extensions run after each other in a cycle
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `siteStatus()`

```php
siteStatus(int $siteId, list<string>|null $extensions = null, array<string, mixed>|null $filter = null, list<string> $sort = [], int $offset = 0, int|null $limit = null): StatusRecord
```

where each migration stands on the installation, on the network and on a site of this network, as a process of that site reads them, a window at a time, and how many the filter keeps: `status()` for any site, whichever site code switched this process to. a site other than this process's own is asked in a process of its own, so each call takes as long as that site does to answer: the counts of many sites are read by `statusSummaries()`. the extensions, the filter, the sort and the window are those of `status()`

parameters:

- `$extensions`, `list<string>|null`: null for every extension the site registers
- `$filter`, `array<string, mixed>|null`: the migrations to read, every one where null
- `$sort`, `list<string>`: the fields to sort on
- `$offset`, `int`: how many migrations to skip
- `$limit`, `int|null`: how many migrations to read at most, null for every one from the offset on

returns [`StatusRecord`](../running/status-record.md)

throws:

- `InvalidArgumentException`: when an id breaks its rule (`SiteId`, `ExtensionId`), the filter names a field or an operator the migrations do not open, the sort names a field they are not sorted on, the offset is below 0 or the limit below 1
- [`UnreachedException`](../exceptions/unreached-exception.md): when the network has no site of the id, or no process of the site answered
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly on the site, or extensions run after each other in a cycle
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `networkStatus()`

```php
networkStatus(list<string>|null $extensions = null, array<string, mixed>|null $filter = null, list<string> $sort = [], int $offset = 0, int|null $limit = null): StatusRecord
```

where each migration of the installation and of the network stands, whichever site registers it, a window at a time, as `wp mihratsiia migration status --network-only` and the route `migrationNetworkOverview/migrations` of the REST API read them. each is told once, with the site that registers it (`MigrationRecord::$registeringSiteId`), and an extension is refused where every site that registers it refuses it. no other site is asked: what a site registers is what its last check kept. the filter, the sort and the window are those of `status()`

parameters:

- `$extensions`, `list<string>|null`: null for every extension a site registers
- `$filter`, `array<string, mixed>|null`: the migrations to read, every one where null
- `$sort`, `list<string>`: the fields to sort on
- `$offset`, `int`: how many migrations to skip
- `$limit`, `int|null`: how many migrations to read at most, null for every one from the offset on

returns [`StatusRecord`](../running/status-record.md)

throws:

- `InvalidArgumentException`: when an extension id breaks its rule (`ExtensionId`), the filter names a field or an operator the migrations do not open, the sort names a field they are not sorted on, the offset is below 0 or the limit below 1
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, or extensions run after each other in a cycle
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `check()`

```php
check(): StatusSummaryRecord
```

checks this site: reads each migration of the site, those above it left out, and keeps the counts the summaries of the sites list (`statusSummaries()`), as a check job of the REST API and WP-CLI does. a check holds no lock and writes nothing to the ledger

returns [`StatusSummaryRecord`](../running/status-summary-record.md): what the check found and kept

throws:

- `LogicException`: while code keeps this process switched to another site (`switch_to_blog()`)
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, or extensions run after each other in a cycle
- [`LockHeldException`](../exceptions/lock-held-exception.md): never: a check holds no lock
- [`SiteNotServedException`](../exceptions/site-not-served-exception.md)
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): never: a check names one site
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `migrate()`

```php
migrate(list<string>|null $extensions = null, Limits $limits = new Limits()): MigrateReport
```

applies what is outstanding on the installation, on the network and on this site, in that order. a migrate run that reaches the time limit, its own or the one of this process, starts no further migration, and its job calls the site no second time: the report is not complete, and the next migrate run goes on

parameters:

- `$extensions`, `list<string>|null`: null for every registered extension
- `$limits`, [`Limits`](../running/limits.md)

returns [`MigrateReport`](../running/migrate-report.md)

throws:

- `LogicException`: while code keeps this process switched to another site (`switch_to_blog()`)
- `InvalidArgumentException`: when an extension id breaks its rule (`ExtensionId`)
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, or extensions run after each other in a cycle
- [`LockHeldException`](../exceptions/lock-held-exception.md): when another process holds the lock past the wait
- [`SiteNotServedException`](../exceptions/site-not-served-exception.md)
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the extensions named take more than a job keeps
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` or of the migrate run's events threw, which ended it

### `rollBack()`

```php
rollBack(int|null $runId = null, int $lockWaitSeconds = 0): RollBackReport
```

undoes one migrate run: its versioned migrations, the newest first. one that cannot be undone refuses the whole rollback, which then undoes none and tells why in the refusals of its report

parameters:

- `$runId`, `int|null`: null for the latest migrate run that applied a versioned migration of a registered extension
- `$lockWaitSeconds`, `int`: how long to wait for another process to let go of the lock

returns [`RollBackReport`](../running/roll-back-report.md)

throws:

- `LogicException`: while code keeps this process switched to another site (`switch_to_blog()`)
- `InvalidArgumentException`: when the id breaks its rule (`RunId`), or the wait is negative
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, or extensions run after each other in a cycle
- [`LockHeldException`](../exceptions/lock-held-exception.md): when another process holds the lock past the wait
- [`SiteNotServedException`](../exceptions/site-not-served-exception.md)
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): never: a rollback names no extensions
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` or of the rollback's events threw, which ended it

### `repair()`

```php
repair(list<string>|null $extensions = null, string|null $migration = null, int $lockWaitSeconds = 0): RepairReport
```

makes the ledger agree with the migration files, running no migration: the checksum of an applied versioned migration whose file was edited is realigned, an applied migration whose file is gone is marked deleted, and the rows of sites and networks that no longer exist are forgotten, whichever extensions are named

parameters:

- `$extensions`, `list<string>|null`: null for every registered extension
- `$migration`, `string|null`: one migration's name, null for every migration of the extensions
- `$lockWaitSeconds`, `int`: how long to wait for another process to let go of the lock

returns [`RepairReport`](../running/repair-report.md)

throws:

- `LogicException`: while code keeps this process switched to another site (`switch_to_blog()`)
- `InvalidArgumentException`: when an extension id or the name breaks its rule (`ExtensionId`, `MigrationName`), or the wait is negative
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, or extensions run after each other in a cycle
- [`LockHeldException`](../exceptions/lock-held-exception.md): when another process holds the lock past the wait
- [`SiteNotServedException`](../exceptions/site-not-served-exception.md)
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the extensions named take more than a job keeps
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` or of the repair's events threw, which ended it

### `startCheck()`

```php
startCheck(array<string, mixed>|null $siteFilter): JobRecord
```

starts a check of the sites the filter keeps, as a client of the REST API does: each reads its migrations and keeps the counts the summaries of the sites list (`statusSummaries()`)

parameters:

- `$siteFilter`, `array<string, mixed>|null`: the sites, written as `Core::sites()` takes them; null for every site that is not blocked (`SiteRecord::$isBlocked`)

returns [`JobRecord`](../jobs/job-record.md): the job, started and not performed (`JobControl`)

throws:

- `InvalidArgumentException`: when the filter names a field or an operator the sites do not open
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the filter takes more than a job keeps
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)

### `startMigrateRun()`

```php
startMigrateRun(array<string, mixed>|null $siteFilter, list<string>|null $extensions = null, Limits $limits = new Limits()): JobRecord
```

starts a migrate run on the sites the filter keeps, as a client of the REST API does: each applies what is outstanding on the installation, on the network and on itself. a site whose migrate run reached its time limit is called again by a later step of the job, until nothing is left on it

parameters:

- `$siteFilter`, `array<string, mixed>|null`: the sites, written as `Core::sites()` takes them; null for every site that is not blocked (`SiteRecord::$isBlocked`)
- `$extensions`, `list<string>|null`: null for every extension each site registers
- `$limits`, [`Limits`](../running/limits.md): those of each call of a site, held within the ones of the process that performs the job

returns [`JobRecord`](../jobs/job-record.md): the job, started and not performed (`JobControl`)

throws:

- `InvalidArgumentException`: when the filter names a field or an operator the sites do not open, or an extension id breaks its rule (`ExtensionId`)
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the filter and the extensions take more than a job keeps
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)

### `startRepair()`

```php
startRepair(array<string, mixed>|null $siteFilter, list<string>|null $extensions = null, string|null $migration = null, int $lockWaitSeconds = 0): JobRecord
```

starts a repair of the sites the filter keeps, as a client of the REST API does: on each the ledger is made to agree with the migration files, as `repair()` does on this site

parameters:

- `$siteFilter`, `array<string, mixed>|null`: the sites, written as `Core::sites()` takes them; null for every site that is not blocked (`SiteRecord::$isBlocked`)
- `$extensions`, `list<string>|null`: null for every extension each site registers
- `$migration`, `string|null`: one migration's name, null for every migration of the extensions
- `$lockWaitSeconds`, `int`: how long each call of a site waits for another process to let go of the lock, held within the wait of the process that performs the job

returns [`JobRecord`](../jobs/job-record.md): the job, started and not performed (`JobControl`)

throws:

- `InvalidArgumentException`: when the filter names a field or an operator the sites do not open, an extension id or the name breaks its rule (`ExtensionId`, `MigrationName`), or the wait is negative
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the filter and the extensions take more than a job keeps
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)

### `startNetworkMigrateRun()`

```php
startNetworkMigrateRun(list<string>|null $extensions = null, Limits $limits = new Limits()): JobRecord
```

starts a migrate run of the installation and the network alone, as a client of the REST API and `wp mihratsiia migration migrate --network-only` do. the core chooses the sites: each extension with a migration outstanding on either is run on the lowest site that registers it and does not refuse it, one no process of which answered last, and the job tells the sites in its filter. the migrations of the sites stay as they are

parameters:

- `$extensions`, `list<string>|null`: null for every extension a site registers
- `$limits`, [`Limits`](../running/limits.md): those of each call of a site, held within the ones of the process that performs the job

returns [`JobRecord`](../jobs/job-record.md): the job, started and not performed (`JobControl`); of no site where nothing is outstanding

throws:

- `InvalidArgumentException`: when an extension id breaks its rule (`ExtensionId`)
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, or extensions run after each other in a cycle
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the sites and the extensions take more than a job keeps
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `startNetworkRepair()`

```php
startNetworkRepair(list<string>|null $extensions = null, string|null $migration = null, int $lockWaitSeconds = 0): JobRecord
```

starts a repair of the installation and the network alone, as a client of the REST API and `wp mihratsiia migration repair --network-only` do. the core chooses the sites: each extension with an applied migration of either whose file changed or is gone is repaired on the lowest site that registers it, and the job tells the sites in its filter

parameters:

- `$extensions`, `list<string>|null`: null for every extension a site registers
- `$migration`, `string|null`: one migration's name, null for every migration of the extensions
- `$lockWaitSeconds`, `int`: how long each call of a site waits for another process to let go of the lock, held within the wait of the process that performs the job

returns [`JobRecord`](../jobs/job-record.md): the job, started and not performed (`JobControl`); of no site where nothing is to be repaired

throws:

- `InvalidArgumentException`: when an extension id or the name breaks its rule (`ExtensionId`, `MigrationName`), or the wait is negative
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, or extensions run after each other in a cycle
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the sites and the extensions take more than a job keeps
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `statusSummaries()`

```php
statusSummaries(list<int>|null $siteIds = null): array<int, StatusSummaryRecord>
```

what each site found when it last checked itself, by site id, of every site or of those named, as the sites of a page of `Core::sites()`, each with whether that check is stale as the call reads it; a site never checked has none, or one that tells only why no process of it could be asked

parameters:

- `$siteIds`, `list<int>|null`: the sites, every one where null

returns `array<int, `[`StatusSummaryRecord`](../running/status-summary-record.md)`>`

throws:

- `InvalidArgumentException`: when an id is below 1
- [`DatabaseException`](../exceptions/database-exception.md)

### `jobCounts()`

```php
jobCounts(list<int> $jobIds): array<int, RunCounts>
```

what the runs of each job named came to, summed over its sites, by job id, as the REST API and WP-CLI tell it beside the job; a job none of whose runs ran, a check among them, has none

returns `array<int, `[`RunCounts`](../jobs/run-counts.md)`>`

throws:

- `InvalidArgumentException`: when an id breaks its rule: 1 or more
- [`DatabaseException`](../exceptions/database-exception.md)

### `jobSiteCounts()`

```php
jobSiteCounts(int $jobId, list<int> $siteIds): array<int, RunCounts>
```

what the runs of a job came to on each site named, by site id; a site none of them ran on has none

returns `array<int, `[`RunCounts`](../jobs/run-counts.md)`>`

throws:

- `InvalidArgumentException`: when an id breaks its rule (`SiteId`): 1 or more
- [`DatabaseException`](../exceptions/database-exception.md)

### `networkOverview()`

```php
networkOverview(): NetworkOverviewRecord
```

the summaries of every site counted, beside the migrations of the installation and of the network in counts, whichever site registers them, read by this call, as `wp mihratsiia migration network-overview get` and the route `migrationNetworkOverview` of the REST API read them

returns [`NetworkOverviewRecord`](../running/network-overview-record.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, or extensions run after each other in a cycle
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `siteOverview()`

```php
siteOverview(int $siteId): SiteOverviewRecord
```

the migrations of the installation, of the network and of a site of this network in counts, as a process of that site reads them, as `wp mihratsiia migration site-overview get` and the relationship `migrationOverview` of a site of the REST API read them: `siteStatus()` without the migrations themselves. a site other than this process's own is asked in a process of its own, so each call takes as long as that site does to answer: the counts of many sites, as old as their checks, are read by `statusSummaries()`

returns [`SiteOverviewRecord`](../running/site-overview-record.md)

throws:

- `InvalidArgumentException`: when the id breaks its rule (`SiteId`)
- [`UnreachedException`](../exceptions/unreached-exception.md): when the network has no site of the id, or no process of the site answered
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly on the site, or extensions run after each other in a cycle
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `hasOutstanding()`

```php
hasOutstanding(string $extension, int $siteId): bool
```

whether a migrate run would apply a migration of the extension on the installation, on the network or on the site

throws:

- `InvalidArgumentException`: when an id breaks its rule (`ExtensionId`, `SiteId`)
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, the extension is not registered, a directory of it or its baseline cannot be read, its code is not installed where wordpress loads it from, or code other than the owner the ledger keeps for its id registers it
- [`InvalidMigrationFileException`](../exceptions/invalid-migration-file-exception.md): when a file is misnamed, or a name is in two directories of the extension
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`
- [`DatabaseException`](../exceptions/database-exception.md)

### `handOver()`

```php
handOver(string $extension, int $lockWaitSeconds = 0): HandOverReport
```

hands an extension id over to the code that registers it on this site, as `wp mihratsiia migration hand-over` does. the ledger keeps one owner to each extension id for the installation: the plugin, must-use plugin or theme whose code first wrote its rows. code that registers the id from another directory is refused while that owner is installed, and while it is gone, until a hand-over names the code active on this site its owner: the rows the owner applied become its own. call it only once that code is known to be the same product, moved. an id with no owner kept gets that code as its owner; an id that already belongs to it is left as it is. a refused hand-over changes nothing and tells why in the refusals of its report

parameters:

- `$lockWaitSeconds`, `int`: how long to wait for another process to let go of the lock

returns [`HandOverReport`](../running/hand-over-report.md)

throws:

- `LogicException`: while code keeps this process switched to another site (`switch_to_blog()`)
- `InvalidArgumentException`: when the extension id breaks its rule (`ExtensionId`), or the wait is negative
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly
- [`LockHeldException`](../exceptions/lock-held-exception.md): when another process holds the lock past the wait
- [`SiteNotServedException`](../exceptions/site-not-served-exception.md)
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): never: a hand-over names one extension
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` or of the hand-over's events threw, which ended it

### `forget()`

```php
forget(string $extension, string $pluginFile, int $lockWaitSeconds = 0): ForgetReport
```

forgets what the ledger keeps of an extension id as its plugin leaves: the rows of each of its migrations on the installation, on every network and on every site, then its owner: the files of the plugin leave all of them at once. a migration of the id runs again wherever code registers it later. the tables and the data the migrations wrote stay as they are: the plugin drops them itself. it is meant for the uninstall of the plugin (`register_uninstall_hook()`, `uninstall.php`), which may find the plugin still installed and its code still loaded; it is refused while code of another plugin or theme on this site registers the id, or the owner the ledger keeps is installed and is another

parameters:

- `$pluginFile`, `string`: the main file of the plugin that leaves, as `__FILE__` there names it
- `$lockWaitSeconds`, `int`: how long to wait for another process to let go of the lock

returns [`ForgetReport`](../running/forget-report.md)

throws:

- `InvalidArgumentException`: when the extension id breaks its rule (`ExtensionId`), or the wait is negative
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when the plugin file names no plugin installed, or an extension is registered wrongly
- [`LockHeldException`](../exceptions/lock-held-exception.md): when another process holds the lock past the wait
- [`SiteNotServedException`](../exceptions/site-not-served-exception.md)
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): never: a forget names one extension
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` or of the forget's events threw, which ended it
