# `SiteOverviewRecord`

`Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status\SiteOverviewRecord`

the migrations of a site at a glance, read once: those of the installation, of the network and of the site in counts, as they stand while a process of the site reads them. what the last check of the site found, those above it left out, is its summary (`StatusSummaryRecord`)

`final readonly class SiteOverviewRecord`

## properties

- `readonly int $siteId`
- `readonly int $outstandingCount`: the migrations a migrate run would apply, the failed ones among them
- `readonly int $failedCount`: the migrations whose last attempt failed
- `readonly int $invalidCount`: the applied migrations a migrate run refuses their extension over
- `readonly int $refusalCount`: the extensions and migrations a migrate run would refuse, which hold back a migration of the installation, of the network or of the site
