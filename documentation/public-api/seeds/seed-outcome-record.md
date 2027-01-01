# `SeedOutcomeRecord`

`Polunich\Mihratsiia\Core\Seed\Presentation\PublicApi\SeedOutcomeRecord`

what one seed came to on one target in a job, over every call of the job, read once, as the REST API and WP-CLI show it

`final readonly class SeedOutcomeRecord`

## properties

- `readonly int $id`: grows in the order the seeds began
- `readonly int $jobId`
- `readonly `[`SeedId`](../seeds/seed-id.md)` $seedId`
- `readonly `[`Target`](../values/target.md)` $target`: what the seed filled
- `readonly `[`Outcomes\State`](../seeds/outcomes-state.md)` $state`
- `readonly DateTimeImmutable $startTime`: when the job first ran the seed
- `readonly DateTimeImmutable|null $finishTime`: when the seed completed or failed; null before
- `readonly `[`Reason`](../values/reason.md)`|null $error`: why the seed failed; null where it did not
- `readonly list<string> $messages`: the lines the seed logged
