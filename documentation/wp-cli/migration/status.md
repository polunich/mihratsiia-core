# `wp mihratsiia migration status`

shows where every migration stands, keeping nothing

a site whose process could not be read is told and left out of the list, and so is an extension that is refused: one that cannot be read, is not installed where WordPress loads it from, or has an id the ledger keeps for other code

`--network-only` lists every migration of the installation and of the network, whichever site registers its plugin or theme, and asks no other site: what a site registers is what its last check kept

`--filter` and `--sort` read a query as the migrations of a site in the REST API do. a filter is JSON: fields with their operators, as `{"state": {"@in": ["pending", "failed"]}}`, `{"extensionId": {"@eq": "shop"}}` or `{"isOutstanding": {"@eq": true}}`, a yes or no as JSON writes one; `@and` and `@or` over a list of such objects, `@not` over one. a sort names fields, comma-separated, each descending where it starts with `-`, as `-startTime`; the migrations it leaves equal, every one without a sort, stay in the order they would run

```sh
wp mihratsiia migration status [--extension=<ids>] [--all-sites] [--site-filter=<filter>] [--network-only] [--filter=<filter>] [--sort=<fields>] [--offset=<offset>] [--number=<number>] [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `[--extension=<ids>]`: comma-separated extension ids. default: every one the site registers
- `[--all-sites]`: also ask a process of each other site that is not blocked
- `[--site-filter=<filter>]`: the sites to ask, as `site list --filter` takes them
- `[--network-only]`: list the migrations of the installation and of the network alone
- `[--filter=<filter>]`: the migrations to list, as JSON
- `[--sort=<fields>]`: the fields to sort on, comma-separated
- `[--offset=<offset>]`: how many migrations to skip
  - default: `0`
- `[--number=<number>]`: how many migrations to list at most, all of them where it is not given
- `[--field=<field>]`: the one field to print, its value alone for each row
- `[--fields=<fields>]`: the fields to print, comma-separated; every field where not given
- `[--format=<format>]`: render output in a particular format
  - default: `table`
  - options: `table`, `json`, `csv`, `yaml`, `count`

## available fields

each row is one migration on one target, with these fields:

- `extension_id`, `string`: the plugin or theme the migration belongs to
- `migration_name`, `string`: the file name of the migration without `.php`
- `target`, `string`: `installation`, `network <id>` or `site <id>`, what the migration applies to
- `state`, `string`: where the migration stands on the target; `skipped` where its condition does not hold there
  - values: `pending`, `running`, `paused`, `applied`, `rolling back`, `rolled back`, `failed`, `deleted`, `replaced`, `baseline`, `outdated`, `skipped`, `missing`
- `is_outstanding`, `string`: `yes` where a migrate run would apply the migration: its file is on disk, and it is not applied, as one marked deleted whose file is back, or is repeatable and changed since, and its condition holds; `no` otherwise
  - values: `yes`, `no`
  - the values are exhaustive, as [compatibility](../../compatibility.md) tells
- `is_automatic`, `string`: `yes` where a site applies the migration with no operator asking for it: its extension switched that on, the operator left it on, and the extension does not declare the migration manual; `no` otherwise
  - values: `yes`, `no`
  - the values are exhaustive, as [compatibility](../../compatibility.md) tells
- `checksum`, `string`: whether an applied migration still matches its file; empty while no row froze the checksum, and for an outdated repeatable migration, which `state` tells
  - values: `matching`, `mismatched`, `""`
  - the values are exhaustive, as [compatibility](../../compatibility.md) tells
- `run_id`, `int|null`: the run of the last attempt at the migration on the target, a migrate run or a rollback that failed; empty for a baseline and where no row is kept
- `start_time`, `string|null`: when the last attempt at the migration began on the target, or when a baseline recorded it, as `2026-01-31T12:00:00+00:00`; empty where no row is kept
- `finish_time`, `string|null`: when the migration last finished on the target, applied, paused or failed, or when a baseline recorded it, as `2026-01-31T12:00:00+00:00`; empty while an attempt at applying it runs, and where no row is kept
- `duration_milliseconds`, `int|null`: how long the last attempt ran, in milliseconds; 0 while it runs and for a baseline, empty where no row is kept
- `error`, `string|null`: why the last attempt failed; empty where it did not fail
- `validation_error`, `string|null`: why a migrate run refuses the extension over the migration and what a repair does about it; empty where the file of an applied migration is there and unchanged
- `early_dependents`, `string`: the migrations of other extensions that were asked to wait for this one and were applied before it, on its target or below it, comma-separated, each as `<extension id>/<migration name>`; empty where there is none
- `registering_site_id`, `int`: the site whose code registers the extension as the row tells it: the site whose process read the row, and with `--network-only` the lowest that registers it and does not refuse it; a site that is blocked or did not answer the last time is taken only where there is no other

## exit status

- `0`: the status of every site the options select was read; a warning tells each extension and each migration that is refused
- `1`: the status of a site could not be read, and the rows leave it out, `--site-filter` is no filter of the sites or comes with `--all-sites`, `--network-only` comes with either, `--filter` is no JSON or names a field or an operator the migrations do not open, `--sort` names a field the migrations are not sorted on, `--offset` or `--number` is no whole number, `--field` or `--fields` names a field the rows do not have, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia migration status
wp mihratsiia migration status --all-sites --format=json
wp mihratsiia migration status --network-only
wp mihratsiia migration status --filter='{"state":{"@eq":"failed"}}'
```
