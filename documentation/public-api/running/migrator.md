# `Migrator`

`Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Migrator`

the runs on the migrations of the extensions, for code outside the core. each run is a job, so the history shows it as asked from PHP by the current user. `StatusReader` tells where the migrations stand, and `RollbackControl` undoes what a run applied.

`final readonly class Migrator`

- `check()`, `migrate()`, `repair()`, `handOver()` and `forget()` work on the installation, on the network and on this process's own site, with the extensions registered in this process: each performs its job at once, within the limits of this process, and hands back what it did
- `startCheck()`, `startMigrateRun()` and `startRepair()` start a job of any sites and hand it back at once, with none of them served: `JobControl` performs it, in this process or in any other. each site is served by a process that loads the code of that site
- `startNetworkMigrateRun()` and `startNetworkRepair()` start one of the installation and the network alone in the same way, over the sites the core chooses: those that register what is to be done there (`StatusReader::networkStatus()`)
- `createMigration()` writes the file of a new migration of an extension registered in this process, and is no job

every call sees the network of this process alone.

a start of a job answers at once and asks no site: an extension named that the last check of none of its sites found is refused. where a deploy brought the extension since, perform a job of `startCheck()` before the start, as WP-CLI does by itself.

the calls that perform their job at once are of the site whose plugins and theme this process loaded. `switch_to_blog()` loads none, so until `restore_current_blog()` they throw a `LogicException`, all but `forget()`, which is of every site: code that goes over the sites starts a job of them (`startMigrateRun()`, `JobControl::perform()`)

## methods

### `check()`

```php
check(): StatusSummaryRecord
```

checks this site: reads each migration of the site, those above it left out, and keeps the counts that the summaries of the sites list (`StatusReader::summaries()`), as a check job of the REST API and WP-CLI does. a check holds no lock and writes nothing to the ledger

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
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension named does not run on this site; when an extension is registered wrongly, or extensions run after each other in a cycle
- [`LockHeldException`](../exceptions/lock-held-exception.md): when another process holds the lock past the wait
- [`SiteNotServedException`](../exceptions/site-not-served-exception.md)
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the extensions named take more than a job keeps
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` or of the migrate run's events threw, which ended it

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
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension named is not registered on this site; when an extension is registered wrongly, or extensions run after each other in a cycle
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

starts a check of the sites the filter keeps, as a client of the REST API does: each reads its migrations and keeps the counts the summaries of the sites list (`StatusReader::summaries()`)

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
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension named runs on none of the sites, as their last checks tell (`startCheck()`); when an extension is registered wrongly, or extensions run after each other in a cycle
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the filter and the extensions take more than a job keeps
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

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
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension named is registered on none of the sites, as their last checks tell (`startCheck()`); when an extension is registered wrongly, or extensions run after each other in a cycle
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the filter and the extensions take more than a job keeps
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `startNetworkMigrateRun()`

```php
startNetworkMigrateRun(list<string>|null $extensions = null, Limits $limits = new Limits()): JobRecord
```

starts a migrate run of the installation and the network alone, as a client of the REST API and `wp mihratsiia migration migrate --network-only` do. the core chooses the sites: each extension with a migration on either that is outstanding or skipped, whose condition the run asks again, is run on the lowest site that registers it and does not refuse it, and on one that is blocked or did not answer the last time only where there is no other. the filter of the job names the sites chosen. the migrations of the sites stay as they are

parameters:

- `$extensions`, `list<string>|null`: null for every extension a site registers
- `$limits`, [`Limits`](../running/limits.md): those of each call of a site, held within the ones of the process that performs the job

returns [`JobRecord`](../jobs/job-record.md): the job, started and not performed (`JobControl`); of no site where no migration is either

throws:

- `InvalidArgumentException`: when an extension id breaks its rule (`ExtensionId`)
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension named is registered on no site, as the last checks tell; when an extension is registered wrongly, or extensions run after each other in a cycle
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
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension named is registered on no site, as the last checks tell; when an extension is registered wrongly, or extensions run after each other in a cycle
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the sites and the extensions take more than a job keeps
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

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

### `createMigration()`

```php
createMigration(string $extension, string $name, TargetKind|null $targetKind = null, MigrationCategory $category = MigrationCategory::Versioned, bool $isReversible = false): CreatedMigrationFile
```

creates the file of a new migration in the directory the extension registers for the kind of target, as `wp mihratsiia migration create` does, and runs nothing. the directory is made where it is missing.

the name of a migration is its place in the order they apply in, so the core puts the day in UTC and a number before the words, as `2026_01_31_000001_create_orders`, after every migration the extension has or declares removed (`Extension::withRemovedMigrations()`); a repeatable one is `R__` and the words.

the file is a `Migration` of the core's own, or one of the format the adapter of the extension writes, where it is a `MigrationWriter`

parameters:

- `$name`, `string`: what the migration does, as `create_orders`: its name without the date and the number
- `$targetKind`, [`TargetKind`](../values/target-kind.md)`|null`: what it applies to, null for the one kind the extension registers a directory for
- `$category`, [`MigrationCategory`](../values/migration-category.md)
- `$isReversible`, `bool`: whether it has a `down()`, which a rollback runs; a repeatable one has none

returns [`CreatedMigrationFile`](../running/created-migration-file.md)

throws:

- `InvalidArgumentException`: when the extension id or the name breaks its rule (`ExtensionId`, `MigrationName`), or a repeatable migration is to be reversible
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, the extension is not registered, it registers no directory for the kind, or several where none is given, or a directory of it is there and cannot be read
- [`InvalidMigrationFileException`](../exceptions/invalid-migration-file-exception.md): when a file of the extension is misnamed, the name is taken or declared removed, no name sorts after the last migration, or the file cannot be written
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`
