# `StatusRecord`

`Polunich\Mihratsiia\Core\Ledger\Presentation\PublicApi\Status\StatusRecord`

where the migrations of a window stand, read once, and, whatever the filter and the window, every refusal and what a migrate run would apply. an extension that cannot be read is missing from the migrations, and a refusal tells why

`final readonly class StatusRecord`

## properties

- `readonly `[`Page`](../jobs/page.md)`<`[`MigrationRecord`](../running/migration-record.md)`> $migrations`
- `readonly list<`[`Refusal`](../running/refusal.md)`> $refusals`: the extensions a migrate run would refuse, which hold back a migration of the status (`Refusal::$targetKinds`), the migrations whose needed one is not applied, and the sites named that the process does not serve
- `readonly list<`[`MigrationRecord`](../running/migration-record.md)`> $plannedMigrations`: what a migrate run of the extensions would apply, in its order, with each migration of another extension that one of them needs (`Extension::withDependencies()`); an outstanding migration missing here is held back by a refusal
