# `Core`

`Polunich\Mihratsiia\Core\Core`

where a plugin or a theme starts in PHP: it hands out what applies, reads and undoes the migrations, the seeder, the control of the jobs, the history of the runs, the sites and the copies of the core; it words the reasons of the core and names the capability of the operator for a screen of the migrations, and drops the tables of the core as a plugin is deleted. the classes of the core load once the core has booted, at `after_setup_theme` (`mihratsiia_core_loaded`): code that runs before calls it from a callback of that action

`final class Core`

## methods

### `migrator()`

```php
Core::migrator(): Migrator
```

the migrator of this process, for code outside the core, which cannot be handed one

returns [`Migrator`](../running/migrator.md)

### `statusReader()`

```php
Core::statusReader(): StatusReader
```

the status reader of this process, which tells code outside the core where the migrations of the extensions stand

returns [`StatusReader`](../running/status-reader.md)

### `rollbackControl()`

```php
Core::rollbackControl(): RollbackControl
```

the control of the rollbacks of this process, which undoes a migrate run or a whole job, and tells beforehand what that would undo, for code outside the core

returns [`RollbackControl`](../running/rollback-control.md)

### `seeder()`

```php
Core::seeder(): Seeder
```

the seeder of this process, which lists, runs and creates the seeds of the extensions for code outside the core: data for development, a demonstration or tests

returns [`Seeder`](../seeds/seeder.md)

### `jobControl()`

```php
Core::jobControl(): JobControl
```

the control of the jobs of this process, which performs, reads, stops and deletes the jobs of the core for code outside it

returns [`JobControl`](../jobs/job-control.md)

### `history()`

```php
Core::history(): History
```

the history of the runs of this process, which reads the runs of every site, what each migration came to in one and what the runs of a job came to, for code outside the core

returns [`History`](../history/history.md)

### `sites()`

```php
Core::sites(array<string, mixed>|null $filter = null, list<string> $sort = [], int $offset = 0, int|null $limit = null): Page<SiteRecord>
```

the sites of the network of this process, a window at a time, and how many the filter keeps, as the sites list of the REST API and `wp mihratsiia site list` read them; what a module keeps of a site is read from that module by the id of the site, as `StatusReader::summaries()` does. the filter is written as a job of the REST API writes its sites, decoded to arrays, as `['url' => ['@containsi' => 'shop']]`, and the sort names the fields to sort on, each descending where it starts with `-`, as `['-url']`; the id ends every order

parameters:

- `$filter`, `array<string, mixed>|null`: the sites to read, every site where null
- `$sort`, `list<string>`: the fields to sort on
- `$offset`, `int`: how many sites to skip
- `$limit`, `int|null`: how many sites to read at most, null for every site from the offset on

returns [`Page`](../jobs/page.md)`<`[`SiteRecord`](../sites/site-record.md)`>`

throws:

- `InvalidArgumentException`: when the filter names a field or an operator the sites do not open, the sort names a field they are not sorted on, the offset is below 0 or the limit below 1
- [`DatabaseException`](../exceptions/database-exception.md)

### `site()`

```php
Core::site(int $siteId): SiteRecord|null
```

the site of the id, null where the network of this process has none

returns [`SiteRecord`](../sites/site-record.md)`|null`

throws:

- `InvalidArgumentException`: when the id is below 1
- [`DatabaseException`](../exceptions/database-exception.md)

### `copies()`

```php
Core::copies(list<string> $sort = [], int $offset = 0, int|null $limit = null): Page<CopyRecord>
```

the copies of the core on this site, as this process sees them, in the order they registered unless sorted otherwise, a window at a time, and how many there are: each plugin and theme that installs the core through composer bundles one, and the site runs the newest it can run. composer runs the registration of a version once in a process, so a version that several plugins or themes bundle unprefixed is one copy, with the directory of the one wordpress loads first

parameters:

- `$sort`, `list<string>`: the fields to sort on, `id` alone, their place in that order, each descending where it starts with `-`
- `$offset`, `int`: how many copies to skip
- `$limit`, `int|null`: how many copies to read at most, null for every copy from the offset on

returns [`Page`](../jobs/page.md)`<`[`CopyRecord`](../running/copy-record.md)`>`

throws:

- `InvalidArgumentException`: when the sort names a field the copies are not sorted on, the offset is below 0 or the limit below 1
- [`DatabaseException`](../exceptions/database-exception.md): when the lowest version of the core the tables need cannot be read

### `wording()`

```php
Core::wording(Reason $reason): string
```

a reason in words, in the language wordpress translates the request into: the words of the module that told it, of any module

parameters:

- `$reason`, [`Reason`](../values/reason.md)

### `operatorCapability()`

```php
Core::operatorCapability(): string
```

the capability wordpress grants the operator of the migrations, by its name: `manage_network_options` on a network, which its administrators alone hold, and `manage_options` on a single site. the REST API of the core asks for it, so a screen or a notice that asks for it is shown to whom the REST API serves

### `uninstall()`

```php
Core::uninstall(string $pluginFile, int $lockWaitSeconds = 0): UninstallReport
```

drops every table of the core, with what the ledger keeps of each extension in every network of the installation, and removes the option `mihratsiia_seen_code` of each site, as the plugin that calls it is deleted: from its `uninstall.php`, which wordpress runs before it deletes the files. the tables are kept unless `wp-config.php` defines `MIHRATSIIA_ALLOW_UNINSTALL` as `true`, exactly, where the PHP error log tells of any other value; and while a plugin, must-use plugin or theme whose migrations the ledger keeps is installed, other than the one that calls it: its code would find the ledger empty and apply its migrations again. a plugin that drops its own tables forgets its extension first (`Migrator::forget()`). every copy of the core shares the tables, and they come back as soon as code of the core uses them again

parameters:

- `$pluginFile`, `string`: the main file of the plugin that is deleted, as `__FILE__` there names it
- `$lockWaitSeconds`, `int`: how long to wait for the runs of every network to end

returns [`UninstallReport`](../running/uninstall-report.md)

throws:

- `InvalidArgumentException`: when the plugin file names no plugin installed, or the wait is negative
- [`LockHeldException`](../exceptions/lock-held-exception.md): when a run of any network goes on past the wait; nothing is dropped, and the exception ends the request before wordpress deletes the files, so a later deletion tries again
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`DatabaseException`](../exceptions/database-exception.md)
