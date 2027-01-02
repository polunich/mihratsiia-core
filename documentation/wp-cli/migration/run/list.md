# `wp mihratsiia migration run list`

lists the runs the history keeps

the latest come first unless `--sort` says otherwise: a field sorts descending where it starts with `-`. `--conclusion` names `none` for a run that did not finish, which came to nothing, and `error,warning` lists the runs with a problem

```sh
wp mihratsiia migration run list [--job=<id>] [--site=<id>] [--conclusion=<conclusions>] [--sort=<fields>] [--offset=<offset>] [--number=<number>] [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `[--job=<id>]`: the runs of one job
- `[--site=<id>]`: the runs a process of one site executed
- `[--conclusion=<conclusions>]`: comma-separated conclusions: success, warning, error, none
- `[--sort=<fields>]`: the fields to sort on, comma-separated: `id` alone
  - default: `-id`
- `[--offset=<offset>]`: how many runs to skip
  - default: `0`
- `[--number=<number>]`: how many runs to list at most, all of them where it is not given
- `[--field=<field>]`: the one field to print, its value alone for each row
- `[--fields=<fields>]`: the fields to print, comma-separated; every field where not given
- `[--format=<format>]`: render output in a particular format
  - default: `table`
  - options: `table`, `json`, `csv`, `yaml`, `count`

## available fields

each row is one run, with these fields:

- `id`, `int`: the id of the run, which `run get` and `outcome list` take
- `kind`, `string`: what the run did to the ledger
  - values: `migrate`, `repair`, `rollback`, `hand-over`, `forget`
- `network_id`, `int`: the network of the site as the run began; 1 on a single site
- `site_id`, `int`: the site whose process executed the run
- `url`, `string`: the address of the site as `--url` takes it; `site <id>` for a site the network holds no longer
- `job_id`, `int`: the job the run was a step of
- `undone_run_id`, `int|null`: the run a rollback undid; empty for a run of every other kind
- `entry_point`, `string`: where the work came in
  - values: `admin`, `application`, `cli`, `php`, `automatic`
- `trigger`, `string|null`: what made the Mihratsiia core run on its own; empty where an operator or code asked
  - values: `new site`, `page load`
- `user_id`, `int`: who asked, 0 for no one
- `user_name`, `string|null`: the name WordPress shows for who asked; empty for no one and for a user deleted since
- `state`, `string`: `running`, `finished`, or `abandoned` where the process that executed the run died, or a failure ended it, before it recorded its end
  - values: `running`, `finished`, `abandoned`
  - the values are exhaustive, as [compatibility](../../../compatibility.md) tells
- `conclusion`, `string|null`: what the run came to: `error` where a migration failed, `warning` where the run refused an extension or a migration, `success` otherwise; empty for a run that did not finish
  - values: `success`, `warning`, `error`
  - the values are exhaustive, as [compatibility](../../../compatibility.md) tells
- `changed_count`, `int|null`: what the run changed; empty for a run that did not finish, as the two counts below
- `failed_count`, `int|null`: the migrations that failed, or whose undoing did
- `refusal_count`, `int|null`: the extensions and migrations the run refused
- `is_complete`, `string|null`: `no` where a time limit stopped a migrate run or a rollback before its end, `yes` where none did; empty for a run of every other kind and for one that did not finish
  - values: `yes`, `no`
  - the values are exhaustive, as [compatibility](../../../compatibility.md) tells
- `refusals`, `string`: the extensions and migrations the run refused, as JSON, each with its `subject`, its `reason` and its `targetKinds`: `installation`, `network` and `site` where the refusal held a migration of that kind back
- `start_time`, `string`: when the run began, as `2026-01-31T12:00:00+00:00`
- `finish_time`, `string|null`: when the run finished; empty while it runs, and where it was abandoned

## exit status

- `0`: the runs were listed
- `1`: an id is no positive integer, a conclusion is none of those above, `--sort` names a field the runs are not sorted on, `--offset` or `--number` is no whole number, `--field` or `--fields` names a field the rows do not have, the history could not be read, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia migration run list
wp mihratsiia migration run list --site=3 --format=json
wp mihratsiia migration run list --job=12 --conclusion=error,warning
```
