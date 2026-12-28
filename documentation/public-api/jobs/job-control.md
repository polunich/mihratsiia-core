# `JobControl`

`Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobControl`

reads, performs, stops and deletes the jobs of the core, as the REST API and WP-CLI do: a job is the work an operator or code asked of the sites, which the history keeps until it is deleted. code starts a job through the class of the module whose kind it is. a job started alone is performed here, by any process that knows its id: as far as the process may go (`perform()`), or one site at a time (`performStep()`)

`final readonly class JobControl`

## methods

### `jobs()`

```php
jobs(bool|null $isFinished = null, list<string> $sort = ['-id'], int $offset = 0, int|null $limit = null): Page<JobRecord>
```

the jobs the history keeps, the newest first unless sorted otherwise, and how many there are

parameters:

- `$isFinished`, `bool|null`: true for the jobs that finished alone, false for those that never did, the running and the abandoned, null for every job
- `$sort`, `list<string>`: the fields to sort on, `id`, `startTime` or `finishTime`, each descending where it starts with `-`
- `$offset`, `int`: how many jobs to skip
- `$limit`, `int|null`: how many jobs to read at most, null for every job from the offset on

returns [`Page`](../jobs/page.md)`<`[`JobRecord`](../jobs/job-record.md)`>`

throws:

- `InvalidArgumentException`: when the sort names a field the jobs are not sorted on, the offset is below 0 or the limit below 1
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)

### `job()`

```php
job(int $jobId): JobRecord|null
```

one job, null where none has the id

returns [`JobRecord`](../jobs/job-record.md)`|null`

throws:

- `InvalidArgumentException`: when the id breaks its rule: 1 or more
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)

### `sites()`

```php
sites(int $jobId, list<Conclusion|null>|null $conclusions = null, list<string> $sort = [], int $offset = 0, int|null $limit = null): Page<JobSiteRecord>
```

the sites a job reached and what it came to on each, in the order the job claimed them unless sorted otherwise, and how many there are

parameters:

- `$conclusions`, `list<`[`Conclusion`](../jobs/conclusion.md)`|null>|null`: the sites of these conclusions alone, null among them for a site whose first call runs; null for every site
- `$sort`, `list<string>`: the fields to sort on, `id` or `conclusion`, each descending where it starts with `-`
- `$offset`, `int`: how many sites to skip
- `$limit`, `int|null`: how many sites to read at most, null for every site from the offset on

returns [`Page`](../jobs/page.md)`<`[`JobSiteRecord`](../jobs/job-site-record.md)`>`

throws:

- `InvalidArgumentException`: when the id breaks its rule, the sort names a field the sites are not sorted on, the offset is below 0 or the limit below 1
- [`NotFoundException`](../exceptions/domain-not-found-exception.md): when no job has the id
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)

### `perform()`

```php
perform(int $jobId, (callable(StepRecord): void)|null $ended = null): JobRecord
```

performs a job in this process, one site after another, from where it was left: to its end in a process of WP-CLI; in a web request, at least one site, and until half the time of the request passed, which is `max_execution_time`, or the wait of the web server where that is longer or not set: the seconds `wp-config.php` sets as `MIHRATSIIA_WEB_SERVER_TIMEOUT_SECONDS`, or else 60, as web servers end a request then by default. a job that is running after has sites left: this process or any other performs it on by another call, as each run of a cron event does. a job left alone keeps its place, whatever process performed it before. each site is called once, in the order of their ids; then those whose work was not done are called again, each until it is, as long as its calls move that work on. a job that already ended is handed back as it ended

parameters:

- `$ended`, `(callable(`[`StepRecord`](../jobs/step-record.md)`): void)|null`: told of each step as it ends

returns [`JobRecord`](../jobs/job-record.md): the job as its last step left it

throws:

- `InvalidArgumentException`: when the id breaks its rule
- [`NotFoundException`](../exceptions/domain-not-found-exception.md): when no job has the id
- [`PerformedElsewhereException`](../exceptions/performed-elsewhere-exception.md): when another process performs the job, or a step of it is under way in one
- [`Explained`](../exceptions/explained.md): what the work of the job's kind explains, as an extension registered wrongly, which stopped the job
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of the core's actions threw, which stopped the job

### `performStep()`

```php
performStep(int $jobId): StepRecord
```

performs one step of a job: serves its next site within the time this process has, as a step asked of the REST API does. the caller takes the job on step by step, as many at a time as the job tells in `concurrency`, each in a process of its own. a site no process served is told in the reason and the job goes on; another process holding the lock stops the job, and so does a failure of the process that serves the site, whichever it is

returns [`StepRecord`](../jobs/step-record.md)

throws:

- `InvalidArgumentException`: when the id breaks its rule
- [`NotFoundException`](../exceptions/domain-not-found-exception.md): when no job has the id
- [`PerformedElsewhereException`](../exceptions/performed-elsewhere-exception.md): when another process performs the job, or as many steps of it as it serves at a time are under way
- [`Explained`](../exceptions/explained.md): what the work of the job's kind explains, as an extension registered wrongly, which stopped the job
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of the core's actions threw, which stopped the job

### `stop()`

```php
stop(int $jobId): JobRecord
```

stops a running job: no step of it starts any longer, and the process that performs it ends it after the step under way. a job that is not running stays as it is

returns [`JobRecord`](../jobs/job-record.md): the job as it stands after

throws:

- `InvalidArgumentException`: when the id breaks its rule
- [`NotFoundException`](../exceptions/domain-not-found-exception.md): when no job has the id
- [`DatabaseException`](../exceptions/database-exception.md)
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)

### `delete()`

```php
delete(list<int> $jobIds, int $lockWaitSeconds = 0): list<int>
```

deletes jobs, all of them or none, with the sites each reached and what every module keeps of it, as the runs it asked for. a job stays while a step of it may still write: while a process performs it, and for a while after its latest activity; and while a module still needs what it keeps of the job

parameters:

- `$jobIds`, `list<int>`: a job named twice goes once
- `$lockWaitSeconds`, `int`: how long to wait for another process to let go of the lock

returns `list<int>`: the jobs deleted, each once, in the order first named

throws:

- `InvalidArgumentException`: when an id breaks its rule, or the wait is negative
- [`DeletionRefusedException`](../exceptions/deletion-refused-exception.md): where a job of them stays, and so does every other; its reasons tell every reason one stays
- [`LockHeldException`](../exceptions/lock-held-exception.md): when another process holds the lock past the wait
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`DatabaseException`](../exceptions/database-exception.md)
- `LogicException`: when a module took the lock as it removed its rows of the jobs, which none may
