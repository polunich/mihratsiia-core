# `wp mihratsiia site list`

lists the sites of the network, with what each module keeps of a site

the sites WordPress blocks, archived, spam or deleted, are among them, though `--all-sites` of the other commands leaves them out: `{"isBlocked": {"@eq": false}}` keeps those it covers

`--filter` and `--sort` read a query as the sites list of the REST API does. a filter is JSON: fields with their operators, as `{"url": {"@containsi": "shop"}}` or `{"id": {"@in": [2, 3]}}`; `@and` and `@or` over a list of such objects, `@not` over one. a sort names fields, comma-separated, each descending where it starts with `-`, as `-url`; the id ends every order. a field a module adds below a site is filtered on in the object of the relationship it is named by, and sorted on by its path, `<relationship>.<field>`

```sh
wp mihratsiia site list [--filter=<filter>] [--sort=<fields>] [--offset=<offset>] [--number=<number>] [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `[--filter=<filter>]`: the sites to list, as JSON
- `[--sort=<fields>]`: the fields to sort on, comma-separated
- `[--offset=<offset>]`: how many sites to skip
  - default: `0`
- `[--number=<number>]`: how many sites to list at most, all of them where it is not given
- `[--field=<field>]`: the one field to print, its value alone for each row
- `[--fields=<fields>]`: the fields to print, comma-separated; every field where not given
- `[--format=<format>]`: render output in a particular format
  - default: `table`
  - options: `table`, `json`, `csv`, `yaml`, `count`

## available fields

each row is one site, with these fields, then those each module adds:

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

- `0`: the sites were listed
- `1`: `--filter` is no JSON or names a field or an operator the sites do not open, `--sort` names a field the sites are not sorted on, `--offset` or `--number` is no whole number, `--field` or `--fields` names a field the rows do not have, the sites could not be read, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia site list
wp mihratsiia site list --filter='{"url": {"@containsi": "shop"}}'
wp mihratsiia site list --filter='{"isArchived": {"@eq": true}}'
wp mihratsiia site list --sort=-url --offset=100 --number=100
```
