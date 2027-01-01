# `StatusSummaryRecord`

`Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status\StatusSummaryRecord`

what a process of a site found when it last checked the migrations of the site, those above it left out, read once, as the REST API and WP-CLI tell it beside the site. the counts are as old as `checkTime`, and stay where a later attempt to ask the site failed, which `error` tells; `isStale` tells where they may be out of date

`final readonly class StatusSummaryRecord`

## properties

- `readonly int $siteId`
- `readonly int|null $outstandingCount`: the migrations a migrate run would apply, the failed ones among them; null while the site was never checked, as the other counts are
- `readonly int|null $failedCount`: the migrations whose last attempt failed
- `readonly int|null $invalidCount`: the applied migrations a migrate run refuses their extension over
- `readonly int|null $refusalCount`: the extensions and migrations a migrate run would refuse, which hold back a migration of the site
- `readonly DateTimeImmutable|null $checkTime`: when the site was checked last; null while it never was
- `readonly `[`Reason`](../values/reason.md)`|null $error`: why no process of the site could be asked the last time; null where one was
- `readonly bool|null $isStale`: whether the check is stale, so the counts may be out of date: the plugins or the theme of the site changed since; what it read of an extension differs since, as a migration file of the site, whether its code is installed, runs on the network or can be read, and why a run refuses it; or the code of an extension changed and a site checked since registers it in a form this site does not hold. a check of the site clears it; null while the site was never checked
