# `JobRecord`

`Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobRecord`

a job as the history keeps it, read once: what it asks of each site, where it stands, what it came to and who started it, as the REST API and WP-CLI show it. a module tells what it keeps of the job through a class of its own, as the ledger tells what the runs of a job came to

`final readonly class JobRecord`

## properties

- `readonly int $id`
- `readonly int $networkId`: the network whose sites it runs over; 1 on a single site
- `readonly array<string, mixed> $parameters`: what the job asks of each site, as the REST API writes it: its `kind`, as `<module>/<kind>`, and the members of the kind
- `readonly array<string, mixed>|null $siteFilter`: the sites the job covers, as the REST API writes the filter of its sites list; null for every site that is not blocked
- `readonly `[`Domain\State`](../jobs/domain-state.md)` $state`
- `readonly `[`Conclusion`](../jobs/conclusion.md)` $conclusion`
- `readonly int $concurrency`: how many steps of it may be under way at a time
- `readonly int $siteCount`: the sites its filter kept when it started
- `readonly int $finishedCount`: the sites whose last call ended them
- `readonly int $completedCount`
- `readonly int $unreachedCount`
- `readonly int $incompleteCount`: the sites left with work not done, which the job does not call again
- `readonly `[`EntryPoint`](../jobs/entry-point.md)` $entryPoint`
- `readonly `[`Trigger`](../jobs/trigger.md)`|null $trigger`: what made the core start it on its own; null where an operator or code asked
- `readonly int $userId`: who started it, 0 for no one
- `readonly string|null $userName`: the name wordpress shows for who started it; null for no one and for a user deleted since
- `readonly `[`StopCause`](../jobs/stop-cause.md)`|null $stopCause`
- `readonly `[`Reason`](../values/reason.md)`|null $stopReason`: what failed, or who holds the lock, where the cause does not tell it all
- `readonly DateTimeImmutable $startTime`
- `readonly DateTimeImmutable $activityTime`: when a step last recorded something
- `readonly DateTimeImmutable|null $finishTime`
