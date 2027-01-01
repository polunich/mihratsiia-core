# `wp mihratsiia seed refusal list`

lists the plugins and themes whose seeds a job did not run, and why

each site of the job tells them for itself, in its last call. they come in the order they were refused, unless `--sort` says otherwise: a field sorts descending where it starts with `-`. a job of another kind than `seed/run` has none. `seed list` tells what a run on a site would refuse

```sh
wp mihratsiia seed refusal list <job> [--site=<id>] [--sort=<fields>] [--offset=<offset>] [--number=<number>] [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `<job>`: the id of the job
- `[--site=<id>]`: the refusals of one site of the job
- `[--sort=<fields>]`: the fields to sort on, comma-separated: `id` alone
  - default: `id`
- `[--offset=<offset>]`: how many refusals to skip
  - default: `0`
- `[--number=<number>]`: how many refusals to list at most, all of them where it is not given
- `[--field=<field>]`: the one field to print, its value alone for each row
- `[--fields=<fields>]`: the fields to print, comma-separated; every field where not given
- `[--format=<format>]`: render output in a particular format
  - default: `table`
  - options: `table`, `json`, `csv`, `yaml`, `count`

## available fields

each row is one plugin or theme refused on one site, with these fields:

- `id`, `int`: the number of the refusal, which grows in the order the sites refused them
- `site_id`, `int`: the site whose process refused it
- `subject`, `string`: the id of the plugin or theme
- `reason`, `string`: why its seeds were not run
- `target_kinds`, `string`: what it held back seeds of, comma-separated: `installation`, `network`, `site`; empty where it held none back

## exit status

- `0`: the refusals were listed
- `1`: no job has the id, an id is no positive integer, `--sort` names a field the refusals are not sorted on, `--offset` or `--number` is no whole number, `--field` or `--fields` names a field the rows do not have, the history could not be read, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia seed refusal list 12
wp mihratsiia seed refusal list 12 --site=3 --format=json
```
