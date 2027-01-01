# `SeedRunRecord`

`Polunich\Mihratsiia\Core\Seed\Presentation\PublicApi\SeedRunRecord`

a run of seeds on the site of the process that asked for it: the job it was and how far it came

`final readonly class SeedRunRecord`

## properties

- `readonly `[`JobRecord`](../jobs/job-record.md)` $job`: its `conclusion` is an error where a seed failed and a warning where an extension was refused. its `state` is still `running` where the time of the request ended before the seeds did: `JobControl::perform()` goes on with it
- `readonly list<`[`SeedOutcomeRecord`](../seeds/seed-outcome-record.md)`> $outcomes`: in the order the seeds began
- `readonly list<`[`Refusal`](../running/refusal.md)`> $refusals`: the extensions whose seeds were not run, and why
