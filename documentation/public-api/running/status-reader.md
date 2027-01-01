# `StatusReader`

`Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status\StatusReader`

where the migrations of the extensions stand, for code outside the core: of this process's own site, of any site of the network, of the installation and the network alone, or in counts. a read records nothing and is no job.

`final readonly class StatusReader`

every call sees the network of this process alone.

`status()` is of the site whose plugins and theme this process loaded. `switch_to_blog()` loads none, so until `restore_current_blog()` it throws a `LogicException`: code that goes over the sites reads each by its id (`siteStatus()`)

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

where each migration stands on the installation, on the network and on a site of this network, as a process of that site reads them, a window at a time, and how many the filter keeps: `status()` for any site, whichever site code switched this process to. a site other than this process's own is asked in a process of its own, so each call takes as long as that site does to answer: the counts of many sites are read by `summaries()`. the extensions, the filter, the sort and the window are those of `status()`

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

### `summaries()`

```php
summaries(list<int>|null $siteIds = null): array<int, StatusSummaryRecord>
```

what each site found when it last checked itself, by site id, of every site or of those named, as the sites of a page of `Core::sites()`, each with whether that check is stale as the call reads it; a site never checked has none, or one that tells only why no process of it could be asked

parameters:

- `$siteIds`, `list<int>|null`: the sites, every one where null

returns `array<int, `[`StatusSummaryRecord`](../running/status-summary-record.md)`>`

throws:

- `InvalidArgumentException`: when an id is below 1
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

the migrations of the installation, of the network and of a site of this network in counts, as a process of that site reads them, as `wp mihratsiia migration site-overview get` and the relationship `migrationOverview` of a site of the REST API read them: `siteStatus()` without the migrations themselves. a site other than this process's own is asked in a process of its own, so each call takes as long as that site does to answer: the counts of many sites, as old as their checks, are read by `summaries()`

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

whether a migrate run would apply a migration of the extension on the installation, on the network or on the site, or one of the three jumped over a migration the extension removed since (`Extension::withRemovedMigrations()`)

throws:

- `InvalidArgumentException`: when an id breaks its rule (`ExtensionId`, `SiteId`)
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, the extension is not registered, a directory of it or its baseline cannot be read, its code is not installed where wordpress loads it from, or code other than the owner the ledger keeps for its id registers it
- [`InvalidMigrationFileException`](../exceptions/invalid-migration-file-exception.md): when a file is misnamed, or a name is in two directories of the extension
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`
- [`DatabaseException`](../exceptions/database-exception.md)
