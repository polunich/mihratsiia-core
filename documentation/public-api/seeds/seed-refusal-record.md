# `SeedRefusalRecord`

`Polunich\Mihratsiia\Core\Seed\Presentation\PublicApi\SeedRefusalRecord`

an extension whose seeds a job did not run on a site of it, and why, read once, as the REST API and WP-CLI show it

`final readonly class SeedRefusalRecord`

## properties

- `readonly int $id`: grows in the order the refusals were kept
- `readonly int $jobId`
- `readonly int $siteId`: the site whose process refused it
- `readonly `[`Refusal`](../running/refusal.md)` $refusal`
