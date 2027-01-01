# `wp mihratsiia seed outcome list`

lists what each seed came to on each target in a job

the outcomes come in the order the seeds began, unless `--sort` says otherwise: a field sorts descending where it starts with `-`. a job of another kind than `seed/run` has none

```sh
wp mihratsiia seed outcome list <job> [--state=<states>] [--sort=<fields>] [--offset=<offset>] [--number=<number>] [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `<job>`: the id of the job
- `[--state=<states>]`: comma-separated states: running, paused, completed, failed
- `[--sort=<fields>]`: the fields to sort on, comma-separated: `id`, `state`
  - default: `id`
- `[--offset=<offset>]`: how many outcomes to skip
  - default: `0`
- `[--number=<number>]`: how many outcomes to list at most, all of them where it is not given
- `[--field=<field>]`: the one field to print, its value alone for each row
- `[--fields=<fields>]`: the fields to print, comma-separated; every field where not given
- `[--format=<format>]`: render output in a particular format
  - default: `table`
  - options: `table`, `json`, `csv`, `yaml`, `count`

## available fields

each row is what one seed came to on one target, with these fields:

- `id`, `int`: the number of the outcome, which grows in the order the seeds began
- `extension_id`, `string`: the plugin or theme the seed belongs to
- `seed_name`, `string`: the file name of the seed without `.php`
- `target`, `string`: `installation`, `network <id>` or `site <id>`
- `state`, `string`: `running`; `paused`, a batched seed the time limit stopped, which the next call of the job goes on with; `completed` or `failed`
  - values: `running`, `paused`, `completed`, `failed`
- `start_time`, `string`: when the job first ran the seed there, as `2026-01-31T12:00:00+00:00`
- `finish_time`, `string|null`: when the seed completed or failed; empty before
- `error`, `string|null`: why the seed failed; empty where it did not fail
- `messages`, `string`: the lines the seed logged, as JSON

## exit status

- `0`: the outcomes were listed
- `1`: no job has the id, the id is no positive integer, a state is none of those above, `--sort` names a field the outcomes are not sorted on, `--offset` or `--number` is no whole number, `--field` or `--fields` names a field the rows do not have, the history could not be read, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia seed outcome list 12
wp mihratsiia seed outcome list 12 --state=failed
```
