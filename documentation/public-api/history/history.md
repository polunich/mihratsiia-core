# `History`

`Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\History`

reads the history of the runs for code outside the core, as the REST API and WP-CLI do: the runs of every site, of one site or of one job, and what each migration came to in a run. a run goes with its job, which `JobControl` deletes

`final readonly class History`

## methods

### `runs()`

```php
runs(int|null $jobId = null, int|null $siteId = null, list<Conclusion|null>|null $conclusions = null, list<string> $sort = ['-id'], int $offset = 0, int|null $limit = null): Page<RunRecord>
```

the runs the history keeps, the latest first unless sorted otherwise, and how many there are

parameters:

- `$jobId`, `int|null`: the runs of this job alone, null for every job
- `$siteId`, `int|null`: the runs a process of this site executed alone, null for every site
- `$conclusions`, `list<`[`Conclusion`](../jobs/conclusion.md)`|null>|null`: the runs of these conclusions alone, null among them for a run that did not finish; null for every run
- `$sort`, `list<string>`: the fields to sort on, `id` alone, each descending where it starts with `-`
- `$offset`, `int`: how many runs to skip
- `$limit`, `int|null`: how many runs to read at most, null for every run from the offset on

returns [`Page`](../jobs/page.md)`<`[`RunRecord`](../history/run-record.md)`>`

throws:

- `InvalidArgumentException`: when an id breaks its rule: 1 or more; the sort names a field the runs are not sorted on, the offset is below 0 or the limit below 1
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)

### `run()`

```php
run(int $runId): RunRecord|null
```

one run, null where none has the id

returns [`RunRecord`](../history/run-record.md)`|null`

throws:

- `InvalidArgumentException`: when the id breaks its rule: 1 or more
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)

### `outcomes()`

```php
outcomes(int $runId, list<string> $sort = [], int $offset = 0, int|null $limit = null): Page<OutcomeRecord>
```

what each migration came to in a run, in the order they ended unless sorted otherwise, and how many there are

parameters:

- `$sort`, `list<string>`: the fields to sort on, `id` alone, each descending where it starts with `-`
- `$offset`, `int`: how many outcomes to skip
- `$limit`, `int|null`: how many outcomes to read at most, null for every outcome from the offset on

returns [`Page`](../jobs/page.md)`<`[`OutcomeRecord`](../history/outcome-record.md)`>`

throws:

- `InvalidArgumentException`: when the id breaks its rule, the sort names a field the outcomes are not sorted on, the offset is below 0 or the limit below 1
- [`NotFoundException`](../exceptions/runs-not-found-exception.md): when no run has the id
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)

### `jobCounts()`

```php
jobCounts(list<int> $jobIds): array<int, RunCounts>
```

what the runs of each job named came to, summed over its sites, by job id, as the REST API and WP-CLI tell it beside the job; a job none of whose runs finished has none, nor has a check, which makes no run

returns `array<int, `[`RunCounts`](../jobs/run-counts.md)`>`

throws:

- `InvalidArgumentException`: when an id breaks its rule: 1 or more
- [`DatabaseException`](../exceptions/database-exception.md)

### `jobSiteCounts()`

```php
jobSiteCounts(int $jobId, list<int> $siteIds): array<int, RunCounts>
```

what the runs of a job came to on each site named, by site id; a site where none of them finished has none

returns `array<int, `[`RunCounts`](../jobs/run-counts.md)`>`

throws:

- `InvalidArgumentException`: when an id breaks its rule (`SiteId`): 1 or more
- [`DatabaseException`](../exceptions/database-exception.md)
