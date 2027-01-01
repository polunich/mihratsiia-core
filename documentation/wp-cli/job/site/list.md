# `wp mihratsiia job site list`

lists the sites a job reached and what it came to on each

the sites come in the order the job claimed them unless `--sort` says otherwise: a field sorts descending where it starts with `-`, as `-conclusion`. `--conclusion` names `none` for a site whose first call runs, which came to nothing yet, and `error,warning` lists the sites with a problem

```sh
wp mihratsiia job site list <job> [--conclusion=<conclusions>] [--sort=<fields>] [--offset=<offset>] [--number=<number>] [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `<job>`: the id of the job
- `[--conclusion=<conclusions>]`: comma-separated conclusions: success, warning, error, none
- `[--sort=<fields>]`: the fields to sort on, comma-separated: `id`, `conclusion`
  - default: `id`
- `[--offset=<offset>]`: how many sites to skip
  - default: `0`
- `[--number=<number>]`: how many sites to list at most, all of them where it is not given
- `[--field=<field>]`: the one field to print, its value alone for each row
- `[--fields=<fields>]`: the fields to print, comma-separated; every field where not given
- `[--format=<format>]`: render output in a particular format
  - default: `table`
  - options: `table`, `json`, `csv`, `yaml`, `count`

## available fields

each row is one site the job reached, with these fields, then those each module adds:

- `site_id`, `int`: the id of the site
- `url`, `string`: the address of the site as `--url` takes it; `site <id>` for a site the network no longer has
- `state`, `string`: `running`, `completed`, `incomplete`, `unreached` or `failed`
  - values: `running`, `completed`, `incomplete`, `unreached`, `failed`
- `conclusion`, `string|null`: what the site came to when its last call ended; empty while its first call runs
  - values: `success`, `warning`, `error`
  - the values are exhaustive, as [compatibility](../../../compatibility.md) tells
- `call_count`, `int`: how often the job called the site: a site whose work was not done is called again, as long as its calls move that work on
- `reason`, `string|null`: why no process of the site served the call, why the call failed, or why the site was left incomplete
- `start_time`, `string`: when the job reached the site, as `2026-01-31T12:00:00+00:00`
- `finish_time`, `string|null`: when the last call of the site ended it; empty while it is to be called again
- `changed_count`, `int|null`: what the runs of the job changed on the site; empty where none of them finished there
- `failed_count`, `int|null`: what failed in the runs, or whose undoing did
- `refusal_count`, `int|null`: the extensions and migrations the runs refused

## exit status

- `0`: the sites were listed
- `1`: no job has the id, the id is no positive integer, a conclusion is none of those above, `--sort` names a field the sites are not sorted on, `--offset` or `--number` is no whole number, `--field` or `--fields` names a field the rows do not have, the history could not be read, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia job site list 12
wp mihratsiia job site list 12 --conclusion=error,warning
```
