# `SiteNotServedException`

`Polunich\Mihratsiia\Core\Job\Domain\Sites\SiteNotServedException`

a job of one site ended without serving it: no process of the site served it, the job stopped first, or the site is gone. the reason is the one of the site or of the job, one of those below where neither has one, or `UnreachedException::SITE_NOT_FOUND` for a site the network has not

`final class SiteNotServedException extends RuntimeException implements `[`Explained`](../exceptions/explained.md)

## constants

- `STOPPED = 'platform/job stopped by its operator'`: the operator of the job stopped it before it served the site: `job`
- `NETWORK_GONE = 'platform/network gone'`: the installation no longer has the network: `network`, its id

## properties

- `readonly `[`Reason`](../values/reason.md)` $reason`
