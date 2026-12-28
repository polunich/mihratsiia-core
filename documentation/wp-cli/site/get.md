# `wp mihratsiia site get`

shows one site, with what each module keeps of it

```sh
wp mihratsiia site get <site> [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `<site>`: the id of the site
- `[--field=<field>]`: the one field to print, its value alone for each row
- `[--fields=<fields>]`: the fields to print, comma-separated; every field where not given
- `[--format=<format>]`: render output in a particular format
  - default: `table`
  - options: `table`, `json`, `csv`, `yaml`

## available fields

the one row is the site, with the fields `wp mihratsiia site list` gives a site:

- `id`, `int`: the id of the site, which `wp mihratsiia site get` takes
- `name`, `string`: the name of the site
- `url`, `string`: the domain and the path of the site, which the global `--url` of WP-CLI takes
- `admin_url`, `string`: the address of the site's own admin, ending in a slash, as WordPress gives it
- `is_blocked`, `string`: `yes` where WordPress blocks the site: it is archived, spam or deleted, and WordPress ends each request to it that no super admin sends. `--all-sites` leaves the site out; `--url` and `--site-filter` reach it
  - values: `yes`, `no`
  - the values are exhaustive, as [compatibility](../../compatibility.md) tells
- `is_archived`, `string`: `yes` where the site is archived
  - values: `yes`, `no`
  - the values are exhaustive, as [compatibility](../../compatibility.md) tells
- `is_spam`, `string`: `yes` where the site is marked as spam
  - values: `yes`, `no`
  - the values are exhaustive, as [compatibility](../../compatibility.md) tells
- `is_deleted`, `string`: `yes` where the site is flagged for deletion, its tables still there, or was never activated
  - values: `yes`, `no`
  - the values are exhaustive, as [compatibility](../../compatibility.md) tells
- `outstanding_count`, `int|null`: the migrations of the site a migrate run would apply, as a process of the site last checked them: in the state `pending`, `failed`, `running` (a migrate run that died), `paused` or `outdated`, or `deleted` with the file back; `failed_count` tells the failed ones among them. empty where only why the site could not be asked is kept
- `failed_count`, `int|null`: the migrations of the site in the state `failed`; the next migrate run tries them again
- `invalid_count`, `int|null`: the applied migrations of the site whose checksum is `mismatched`; a migrate run refuses their extension until a repair
- `refusal_count`, `int|null`: the extensions a migrate run of the site would refuse that hold back a migration of the site
- `check_time`, `string|null`: when a process of the site last checked it, which the counts are as old as, as `2026-01-31T12:00:00+00:00`
- `error`, `string|null`: why the last loopback request to a process of the site failed, beside what its last check found; empty once it checked itself again
- `is_stale`, `string|null`: `yes` where the check is stale, so the counts may be out of date: the plugins or the theme of the site changed since; what it read of an extension differs since, as a migration file of the site, whether its code is installed, runs on the network or can be read, and why a run refuses it; or the code of an extension changed and a site checked since registers it in a form this site does not hold. a check of the site clears it. `no` otherwise, empty where the site was never checked
  - values: `yes`, `no`
  - the values are exhaustive, as [compatibility](../../compatibility.md) tells

## exit status

- `0`: the site was shown
- `1`: the network has no site of the id, the id is no positive integer, `--field` or `--fields` names a field the row does not have, the site could not be read, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia site get 2
wp mihratsiia site get 2 --format=json
```
