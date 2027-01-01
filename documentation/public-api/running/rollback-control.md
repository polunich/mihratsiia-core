# `RollbackControl`

`Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\RollbackControl`

rolls the migrations of the extensions back for code outside the core: one migrate run on this process's own site, or every run of a job, and tells beforehand what a rollback would undo.

`final readonly class RollbackControl`

- `rollBack()` is a job of this site, performed at once within the limits of this process, and hands back what it did
- `startJobRollback()` starts the next job that undoes the runs of another one and hands it back at once, with none of its sites served: `JobControl` performs it. it is called again until none is left
- `plan()`, `sitePlan()`, `runPlan()` and `jobPlan()` record nothing

every call sees the network of this process alone.

`rollBack()` and `plan()` are of the site whose plugins and theme this process loaded. `switch_to_blog()` loads none, so until `restore_current_blog()` they throw a `LogicException`

## methods

### `rollBack()`

```php
rollBack(int|null $runId = null, int $lockWaitSeconds = 0): RollBackReport
```

undoes one migrate run: its versioned migrations, the newest first. each is `State::RolledBack` from then, and the next migrate run applies it again. one that cannot be undone refuses the whole rollback, which then undoes none and tells why in the refusals of its report. the time limit of this process stops it between two migrations, or two steps of a `BatchedReversible` one: its report is not complete then (`isComplete()`), and a rollback of the same run (`RollBackReport::$undoneRunId`) goes on with what is left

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

### `plan()`

```php
plan(int|null $runId = null): RollbackPlan
```

what `rollBack()` would undo in this process, undoing nothing: the migrations in the order it would take them, and why it would refuse, as `wp mihratsiia migration rollback --dry-run` and the REST API read them. no lock is taken, so a run of another process may change it before a rollback reads it again

parameters:

- `$runId`, `int|null`: null for the latest migrate run that applied a versioned migration of a registered extension

returns [`RollbackPlan`](../running/rollback-plan.md)

throws:

- `LogicException`: while code keeps this process switched to another site (`switch_to_blog()`)
- `InvalidArgumentException`: when the id breaks its rule (`RunId`)
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly, or extensions run after each other in a cycle
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `sitePlan()`

```php
sitePlan(int $siteId): RollbackPlan
```

what `rollBack()` would undo on a site, of the latest migrate run there, as `plan()` tells it of this one: a process that loads the code of the site reads it, so nothing of the site has to be loaded in this one

returns [`RollbackPlan`](../running/rollback-plan.md)

throws:

- `InvalidArgumentException`: when the id breaks its rule (`SiteId`)
- [`UnreachedException`](../exceptions/unreached-exception.md): when the network has no site of the id, or no process of the site answered
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly on the site, or extensions run after each other in a cycle
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `runPlan()`

```php
runPlan(int $runId): RollbackPlan
```

what a rollback of one migrate run would undo on the site of the run, whichever site this process serves: a process that loads the code of that site reads it, as of `sitePlan()`. a run the history does not hold has nothing to undo

returns [`RollbackPlan`](../running/rollback-plan.md)

throws:

- `InvalidArgumentException`: when the id breaks its rule (`RunId`)
- [`UnreachedException`](../exceptions/unreached-exception.md): when no process of the site answered
- [`InvalidExtensionException`](../exceptions/invalid-extension-exception.md): when an extension is registered wrongly on the site, or extensions run after each other in a cycle
- [`DatabaseException`](../exceptions/database-exception.md)
- [`ListenerFailedException`](../exceptions/listener-failed-exception.md): when a listener of `mihratsiia_migration_register` threw anything other than an `InvalidExtensionException`

### `jobPlan()`

```php
jobPlan(int $jobId): JobRollbackPlan
```

what a rollback of every migrate run of a job would undo, as `wp mihratsiia migration rollback --job=<id> --dry-run` reads it: on each site the job left a migration on, and above the sites. a process of each such site reads its part, so the call takes as long as all of them do to answer. a job that left nothing, or that the network does not have, has no plan

returns [`JobRollbackPlan`](../running/job-rollback-plan.md)

throws:

- `InvalidArgumentException`: when the id is not above 0
- [`JobRollbackRefusedException`](../exceptions/job-rollback-refused-exception.md): when the job is neither completed nor stopped
- [`DatabaseException`](../exceptions/database-exception.md)

### `startJobRollback()`

```php
startJobRollback(int $jobId, int $lockWaitSeconds = 0): JobRecord|null
```

starts the next job of the rollback of a whole job, and hands it back with nothing undone yet, as `Migrator::startMigrateRun()` does: `JobControl` performs it. first come the sites the job left a migration on, then the network and the installation, in one job or several. start and perform one after another until none is left, and go on only where the last one completed with a success: a site that fails or refuses stops its job, and the next one would begin with that site again. `wp mihratsiia migration rollback --job=<id>` does so. each call reads the plan of what is left (`jobPlan()`) first, from a process of each site it is left on, and starts no job where that plan is refused: no part is undone of what cannot be undone whole

parameters:

- `$jobId`, `int`: the job whose migrate runs to undo
- `$lockWaitSeconds`, `int`: how long each call of a site is to wait for another process to let go of the lock

returns [`JobRecord`](../jobs/job-record.md)`|null`: null where nothing of the job is left to undo

throws:

- `InvalidArgumentException`: when the id is not above 0, or the wait is negative
- [`JobRollbackRefusedException`](../exceptions/job-rollback-refused-exception.md): when the job to undo is neither completed nor stopped, or the plan of what is left of it is refused, which the exception keeps
- [`ParametersTooLargeException`](../exceptions/parameters-too-large-exception.md): never: the sites past those that a job keeps are left to the next one
- [`LockUnavailableException`](../exceptions/lock-unavailable-exception.md)
- [`DatabaseException`](../exceptions/database-exception.md)
