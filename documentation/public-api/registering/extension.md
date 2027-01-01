# `Extension`

`Polunich\Mihratsiia\Core\Migration\Domain\Extensions\Extension`

a plugin or theme that brings migrations: a directory per target kind, and where it is active. the id names its migrations among those of every extension (`MigrationId`), so it never changes once one of them was applied

`final readonly class Extension`

`after` orders extensions that both take part in a migrate run; it does not require the other extension, whose absence leaves this one free to run, as wordpress's own `Requires Plugins` is the place to require a plugin. an extension that moves here from a runner of its own brings an adapter for its files and a baseline of what that runner applied (`withAdapter()`, `withBaseline()`). one that no longer ships a migration declares it removed (`withRemovedMigrations()`), since a file gone without a word refuses the extension wherever the migration was applied; one whose migration needs that of another declares the dependency (`withDependencies()`, `withDependents()`). its migrations wait for an operator, unless it asks for them to be applied as they come (`withAutomaticMigration()`)

## methods

### `mustUsePlugin()`

```php
Extension::mustUsePlugin(string $id, string $pluginFile, string|null $installation = null, string|null $network = null, string|null $site = null, list<string> $after = []): Extension
```

a must-use plugin, active on every site

parameters:

- `$id`, `string`: the id the extension registers under, by the rule of `ExtensionId`
- `$pluginFile`, `string`: the file of the must-use plugin that calls this factory, `__FILE__`, at any depth below the directory of must-use plugins
- `$installation`, `string|null`: the directory of the migrations that apply once for the installation; null for none
- `$network`, `string|null`: the directory of the migrations that apply once for each network; null for none
- `$site`, `string|null`: the directory of the migrations that apply on each site the extension is active on; null for none
- `$after`, `list<string>`: the ids of the extensions this one runs after

returns [`Extension`](../registering/extension.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an id breaks its rule, no directory is named or one is empty, or the extension runs after itself

### `plugin()`

```php
Extension::plugin(string $id, string $pluginFile, string|null $installation = null, string|null $network = null, string|null $site = null, list<string> $after = []): Extension
```

a plugin, active on the sites it is activated on, on every site where it is activated for the network, and on every site where it runs from the directory of must-use plugins

parameters:

- `$id`, `string`: the id the extension registers under, by the rule of `ExtensionId`
- `$pluginFile`, `string`: the plugin's main file, as `register_activation_hook()` takes it, in the directory of plugins or of must-use plugins
- `$installation`, `string|null`: the directory of the migrations that apply once for the installation; null for none
- `$network`, `string|null`: the directory of the migrations that apply once for each network; null for none
- `$site`, `string|null`: the directory of the migrations that apply on each site the extension is active on; null for none
- `$after`, `list<string>`: the ids of the extensions this one runs after

returns [`Extension`](../registering/extension.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an id breaks its rule, no directory is named or one is empty, or the extension runs after itself

### `theme()`

```php
Extension::theme(string $id, string $directory, string|null $installation = null, string|null $network = null, string|null $site = null, list<string> $after = []): Extension
```

a theme, active on the sites it is the theme of, or the parent of their theme

parameters:

- `$id`, `string`: the id the extension registers under, by the rule of `ExtensionId`
- `$directory`, `string`: the theme's directory name, as `get_template()` gives it
- `$installation`, `string|null`: the directory of the migrations that apply once for the installation; null for none
- `$network`, `string|null`: the directory of the migrations that apply once for each network; null for none
- `$site`, `string|null`: the directory of the migrations that apply on each site the extension is active on; null for none
- `$after`, `list<string>`: the ids of the extensions this one runs after

returns [`Extension`](../registering/extension.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an id breaks its rule, no directory is named or one is empty, or the extension runs after itself

### `withAdapter()`

```php
withAdapter(Extensions\Adapter $adapter): Extension
```

an adapter for the files of this extension alone

parameters:

- `$adapter`, [`Extensions\Adapter`](../registering/extensions-adapter.md)

returns [`Extension`](../registering/extension.md)

### `withBaseline()`

```php
withBaseline(Baselines\Baseline|HistoryTable $baseline): Extension
```

what the extension applied with a runner of its own before it came here, which is taken as applied and not run again: the table that runner kept, where a class of the runner declares it (`HistoryTable`), or code of the extension that tells it (`Baseline`)

parameters:

- `$baseline`, [`Baselines\Baseline`](../registering/baselines-baseline.md)`|`[`HistoryTable`](../registering/history-table.md)

returns [`Extension`](../registering/extension.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when the table tells of a kind of target the extension registers no directory for

### `withRemovedMigrations()`

```php
withRemovedMigrations(array<string, string> $installation = [], array<string, string> $network = [], array<string, string> $site = []): Extension
```

declares removed the migrations the extension shipped once and no longer ships, by the kind of target each applied to, as the directories are named. a migrate run marks one deleted where it was applied, and records it as replaced on a target that has nothing of the extension yet, where what the extension ships stands in for it. a target that has something of the extension without it jumped over the versions that shipped it: the extension is refused there until a version before the one that removed the migration is installed and migrated. each stays declared for as long as a target may come from a version that shipped it. a second call takes the place of the first

parameters:

- `$installation`, `array<string, string>`: by the name of a migration that applied once for the installation, the first version of the plugin or theme without it, as `version_compare()` takes it
- `$network`, `array<string, string>`: the same of the migrations that applied once for each network
- `$site`, `array<string, string>`: the same of the migrations that applied on each site

returns [`Extension`](../registering/extension.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when a name is none a migration takes, or a version does not start with a digit

### `withDependencies()`

```php
withDependencies(array<string, list<string>> $dependencies): Extension
```

the migrations that some of the extension need applied before them, those of another extension above all: its own ones run in the order of their names. a migration waits, with those after it in the extension, while one it needs is not applied on its target or on one above it; a migrate run applies the needed one first where it can, that of an extension not named to it as well, and refuses the one that waits still as it ends. a migration whose condition does not hold needs nothing. a rollback refuses to undo what an applied migration needs. `after` orders whole extensions and requires none: it gives way where a needed migration would wait for ever. a second call takes the place of the first

parameters:

- `$dependencies`, `array<string, list<string>>`: by the name of a migration of the extension, those it needs, each as `<extension id>/` and its name

returns [`Extension`](../registering/extension.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when a name is none a migration takes, or a needed one is not named so

### `withDependents()`

```php
withDependents(array<string, list<string>> $dependents): Extension
```

the migrations of other extensions that have to wait for some of this one: the other direction of `withDependencies()`, for an extension that the other one does not know of, as where a migration here copies the rows of a table that the next version of the other plugin drops. the other one waits only while the migration here is outstanding. one that was applied before it waits for nothing, which the status and the run of the migration here tell. a migration above the sites waits only in a process whose site has the code of both. a second call takes the place of the first

parameters:

- `$dependents`, `array<string, list<string>>`: by the name of a migration of the extension, those that wait for it, each as `<extension id>/` and its name

returns [`Extension`](../registering/extension.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when a name is none a migration takes, or one that waits is not named so

### `withAutomaticMigration()`

```php
withAutomaticMigration(): Extension
```

has each site apply the migrations of the extension with no operator asking for it, once its code brought one: by an event of WP-Cron, never in the request of a visitor or of a page of the admin, soon after the plugins or the theme changed there or an update of them ended, and within an hour in any case. WP-Cron runs as the site is visited, so on a network each site applies its own after its next visit, and the code of the extension bears with a table or a column that is not there yet. left to an operator are the extension on a target where a migration of it failed, broke off or was rolled back, the manual ones (`withManualMigrations()`), and the extension while one it runs after has migrations to apply that are not applied so. an operator switches it off again by the filter `mihratsiia_migration_migrates_site_automatically`

returns [`Extension`](../registering/extension.md)

### `withManualMigrations()`

```php
withManualMigrations(list<string> $names): Extension
```

the migrations of the extension that wait for an operator wherever a migrate run starts by itself, that of a new site included: the ones that take long or put a load on the database. such a run passes over them and goes on with those after them, so none is manual that the code of the release needs, as a new table or column, and a later migration that relies on one names it (`withDependencies()`) and waits with it. a site that is being created gets those of its own as well, since it has no data yet. a migrate run an operator starts takes them as any other. a name without a file refuses the extension: mistyped, it would let the migration it means run by itself. a second call takes the place of the first

parameters:

- `$names`, `list<string>`: the name of each, versioned or repeatable

returns [`Extension`](../registering/extension.md)

### `withSeeds()`

```php
withSeeds(string|null $installation = null, string|null $network = null, string|null $site = null): Extension
```

the directories of the seeds of the extension, the files that fill its tables with data for development, a demonstration or a test, by the kind of target each fills. a seed runs where a run of the seeds is asked for and nowhere else: no migrate run takes one, that of a new site included. so data that every site needs is no seed: a repeatable migration writes it. a directory that cannot be read, or a file in it that is no seed, refuses the seeds of the extension and none of its migrations. a second call takes the place of the first

parameters:

- `$installation`, `string|null`: the directory of the seeds that fill the tables of the installation; null for none
- `$network`, `string|null`: the directory of the seeds that fill those of a network; null for none
- `$site`, `string|null`: the directory of the seeds that fill those of a site; null for none

returns [`Extension`](../registering/extension.md)

throws:

- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when a directory is empty
