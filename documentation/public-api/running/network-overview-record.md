# `NetworkOverviewRecord`

`Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status\NetworkOverviewRecord`

the migrations of the network at a glance, read once: what the last checks of its sites found, in counts of sites and as old as the checks, beside the migrations of the installation and of the network in counts, as they stand while it is read, whichever site registers them

`final readonly class NetworkOverviewRecord`

## properties

- `readonly int $siteCount`: every site of the network that is not blocked, those never checked included
- `readonly int $blockedSiteCount`: the sites wordpress blocks, archived, spam or deleted (`SiteRecord::$isBlocked`): no other count holds them
- `readonly int $neverCheckedSiteCount`: the sites no process of which ever checked them
- `readonly int $staleSiteCount`: the checked sites whose check is stale, so what it counts there may be out of date (`StatusSummaryRecord::$isStale`)
- `readonly int $outstandingSiteCount`: the sites with a migration a migrate run would apply
- `readonly int $failedSiteCount`: the sites with a failed migration
- `readonly int $invalidSiteCount`: the sites with an applied migration a migrate run refuses its extension over
- `readonly int $refusedSiteCount`: the sites with an extension or a migration refused, which holds back a migration of the site
- `readonly int $unreachedSiteCount`: the sites no process of which could be asked, not checked since
- `readonly DateTimeImmutable|null $oldestCheckTime`: the check time of the site checked longest ago; null while no site was checked
- `readonly int $networkOutstandingCount`: the migrations of the installation and of the network a migrate run would apply
- `readonly int $networkFailedCount`: the failed migrations of the installation and of the network
- `readonly int $networkInvalidCount`: the applied migrations of the installation and of the network a migrate run refuses their extension over
- `readonly int $networkRefusalCount`: the extensions every site that registers them refuses to run, and the migrations refused because one they need is not applied, which hold back a migration of the installation or of the network
