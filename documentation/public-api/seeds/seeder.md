# `Seeder`

`Polunich\Mihratsiia\Core\Seed\Presentation\PublicApi\Seeder`

the seeds of this process, as `wp mihratsiia seed` reads, runs and creates them: files that fill the tables of an extension with data for development, a demonstration or tests. nothing runs them but a call of this class or that command

`final readonly class Seeder`

## methods

### `seeds()`

```php
seeds(list<string>|null $extensions = null): SeedList
```

the seeds of the installation, of the network and of this site, in the order a run takes them, and what it would refuse: a file that cannot take part, an extension with migrations to apply. a file is found by its name and not loaded, so what it returns is seen by a run alone

parameters:

- `$extensions`, `list<string>|null`: null for every registered extension

returns [`SeedList`](../seeds/seed-list.md)

throws:

- `LogicException`: while code keeps this process switched to another site (`switch_to_blog()`)
- `InvalidArgumentException`: when an extension id breaks its rule (`ExtensionId`)
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, or extensions run after each other in a cycle
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `run()`

```php
run(list<string>|null $extensions = null, string|null $seed = null, bool $isProductionConfirmed = false, Limits $limits = new Limits()): SeedRunRecord
```

runs the seeds on the installation, on the network and on this site, in that order, each from its start, as a job of its own: a seed is written to be safe to repeat. one that throws stops its extension and those that run after it, and the others go on. an extension with migrations to apply, or one it builds on, is refused and told in the refusals. where the time of the request ends before the seeds do, the job is left running, and `JobControl::perform()` goes on with it

parameters:

- `$extensions`, `list<string>|null`: null for every extension this site runs
- `$seed`, `string|null`: the one seed to run, by the name of its file without `.php`, of the one extension given; null for every seed
- `$isProductionConfirmed`, `bool`: whether the seeds are to be run where the environment of wordpress is `production`, as it is where the site names none (`wp_get_environment_type()`)
- `$limits`, [`Limits`](../running/limits.md)

returns [`SeedRunRecord`](../seeds/seed-run-record.md)

throws:

- `LogicException`: while code keeps this process switched to another site (`switch_to_blog()`)
- `InvalidArgumentException`: when an extension id or the name of the seed breaks its rule (`ExtensionId`, `SeedName`), or a seed is given without the one extension it is of
- [`ProductionNotConfirmedException`](../exceptions/production-not-confirmed-exception.md): on production, not confirmed
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension named does not run on this site; when an extension is registered wrongly, or extensions run after each other in a cycle
- [`LockHeldException`](../exceptions/lock-held-exception.md): when another process holds the lock past the wait
- [`SiteNotServedException`](../exceptions/site-not-served-exception.md)
- [`NotFoundException`](../exceptions/domain-not-found-exception.md): when the job was deleted before its outcomes were read
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the extensions named take more than a job keeps
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `startRun()`

```php
startRun(array<string, mixed>|null $siteFilter, list<string>|null $extensions = null, string|null $seed = null, bool $isProductionConfirmed = false, Limits $limits = new Limits()): JobRecord
```

starts a run of the seeds over the sites the filter keeps: each runs those of the installation, of the network and of itself, and a seed the job ran once on a target is not run there again for another site. a site whose seeds reached the time limit is called again by a later step of the job, until none is left on it

parameters:

- `$siteFilter`, `array<string, mixed>|null`: the sites, written as `Core::sites()` takes them; null for every site that is not blocked (`SiteRecord::$isBlocked`)
- `$extensions`, `list<string>|null`: null for every extension each site runs
- `$seed`, `string|null`: the one seed to run, by the name of its file without `.php`, of the one extension given; null for every seed
- `$isProductionConfirmed`, `bool`: whether the seeds are to be run where the environment of wordpress is `production`, as it is where the site names none (`wp_get_environment_type()`)
- `$limits`, [`Limits`](../running/limits.md): those of each call of a site, held within the ones of the process that performs the job

returns [`JobRecord`](../jobs/job-record.md): the job, started and not performed (`JobControl`)

throws:

- `InvalidArgumentException`: when the filter names a field or an operator the sites do not open, an extension id or the name of the seed breaks its rule (`ExtensionId`, `SeedName`), or a seed is given without the one extension it is of
- [`ProductionNotConfirmedException`](../exceptions/production-not-confirmed-exception.md): on production, not confirmed
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension named runs on none of the sites, as their last checks tell (`Migrator::startCheck()`), which the command alone renews first; when an extension is registered wrongly, or extensions run after each other in a cycle
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): when the filter and the extensions take more than a job keeps
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `outcomes()`

```php
outcomes(int $jobId, list<State>|null $states = null, list<string> $sort = [], int $offset = 0, int|null $limit = null): Page<SeedOutcomeRecord>
```

what each seed came to on each target in a job, in the order they began unless sorted otherwise, and how many there are; a job of another kind has none

parameters:

- `$states`, `list<`[`State`](../seeds/outcomes-state.md)`>|null`: the outcomes in these states alone, null for every outcome
- `$sort`, `list<string>`: the fields to sort on, `id` or `state`, each descending where it starts with `-`
- `$offset`, `int`: how many outcomes to skip
- `$limit`, `int|null`: how many outcomes to read at most, null for every outcome from the offset on

returns [`Page`](../jobs/page.md)`<`[`SeedOutcomeRecord`](../seeds/seed-outcome-record.md)`>`

throws:

- `InvalidArgumentException`: when the id breaks its rule, the sort names a field the outcomes are not sorted on, the offset is below 0 or the limit below 1
- [`NotFoundException`](../exceptions/domain-not-found-exception.md): when no job has the id
- [`DatabaseException`](../exceptions/database-exception.md)

### `refusals()`

```php
refusals(int $jobId, int|null $siteId = null, list<string> $sort = [], int $offset = 0, int|null $limit = null): Page<SeedRefusalRecord>
```

the extensions whose seeds a job did not run, and why, in the order they were refused unless sorted otherwise, and how many there are. each site of the job tells them for itself, in its last call; a job of another kind has none

parameters:

- `$siteId`, `int|null`: the refusals of this site alone, null for those of every site; a site the job did not reach has none
- `$sort`, `list<string>`: the fields to sort on, `id` alone, descending where it starts with `-`
- `$offset`, `int`: how many refusals to skip
- `$limit`, `int|null`: how many refusals to read at most, null for every refusal from the offset on

returns [`Page`](../jobs/page.md)`<`[`SeedRefusalRecord`](../seeds/seed-refusal-record.md)`>`

throws:

- `InvalidArgumentException`: when an id breaks its rule, the sort names a field the refusals are not sorted on, the offset is below 0 or the limit below 1
- [`NotFoundException`](../exceptions/domain-not-found-exception.md): when no job has the id
- [`DatabaseException`](../exceptions/database-exception.md)

### `createSeed()`

```php
createSeed(string $extension, string $name, TargetKind|null $targetKind = null): CreatedSeedFile
```

creates the file of a new seed in the directory the extension registers for the kind of target, making the directory where it is missing, and runs nothing

parameters:

- `$name`, `string`: the file name without `.php` (`SeedName`): the seeds of a target run in the order of their names
- `$targetKind`, [`TargetKind`](../values/target-kind.md)`|null`: what it fills, null for the one kind the extension registers a directory of seeds for

returns [`CreatedSeedFile`](../seeds/created-seed-file.md)

throws:

- `InvalidArgumentException`: when the extension id or the name breaks its rule (`ExtensionId`, `SeedName`)
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, or the extension is not registered
- [`InvalidSeedFileException`](../exceptions/invalid-seed-file-exception.md): when the extension registers no directory of seeds for the kind, or several where none is given, or one that is there and cannot be read; when a seed of it has the name, or the file cannot be written
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`
