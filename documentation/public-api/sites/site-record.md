# `SiteRecord`

`Polunich\Mihratsiia\Core\Site\Presentation\PublicApi\SiteRecord`

a site of the network, read once, as the sites list of the REST API and `wp mihratsiia site list` show it; what a module keeps of a site is read from that module by the id of the site

`final readonly class SiteRecord`

## properties

- `readonly int $id`
- `readonly string $name`
- `readonly string $url`: the domain and the path of the site
- `readonly string $adminUrl`: the address of the site's own admin, ending in a slash, as wordpress gives it
- `readonly bool $isBlocked`: whether wordpress blocks the site: it is archived, spam or deleted, and wordpress ends each request to it that no super admin sends. a job without a filter leaves the site out
- `readonly bool $isArchived`
- `readonly bool $isSpam`
- `readonly bool $isDeleted`: whether the site is flagged for deletion, its tables still there, or was never activated
