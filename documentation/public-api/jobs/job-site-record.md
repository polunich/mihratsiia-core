# `JobSiteRecord`

`Polunich\Mihratsiia\Core\Job\Presentation\PublicApi\JobSiteRecord`

a site one job reached and what the job came to there, read once, as the REST API and WP-CLI show it

`final readonly class JobSiteRecord`

## properties

- `readonly int $jobId`
- `readonly int $siteId`
- `readonly `[`JobSiteState`](../jobs/job-site-state.md)` $state`
- `readonly `[`Conclusion`](../jobs/conclusion.md)`|null $conclusion`: what the site came to when its last call ended; null while its first call runs
- `readonly int $callCount`: how often the job called the site: a site whose work was not done is called again, as long as its calls move that work on
- `readonly `[`Reason`](../values/reason.md)`|null $reason`: why no process of the site served the call, why the call failed, or why the site was left incomplete
- `readonly DateTimeImmutable $startTime`
- `readonly DateTimeImmutable|null $finishTime`: when the last call of the site ended it; null while it is to be called again
