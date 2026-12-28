# `wp mihratsiia migration outcome list`

lists what each migration came to in a run

the migrations come in the order they ended in the run, their `id` the place in it, unless `--sort` says otherwise: a field sorts descending where it starts with `-`

```sh
wp mihratsiia migration outcome list <run> [--sort=<fields>] [--offset=<offset>] [--number=<number>] [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `<run>`: the id of the run, as status shows it in `run_id`
- `[--sort=<fields>]`: the fields to sort on, comma-separated: `id` alone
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

each row is what one migration came to in the run, with these fields:

- `extension_id`, `string`: the plugin or theme the migration belongs to
- `migration_name`, `string`: the file name of the migration without `.php`
- `target`, `string`: `installation`, `network <id>` or `site <id>`; `every target` for a repair, which changes every target that recorded the migration
- `result`, `string`: what the migration came to
  - values: `applied`, `skipped`, `paused`, `failed`, `rolled back`, `realigned`, `deleted`, `forgotten`
- `duration_milliseconds`, `int`: how long the migration ran, in milliseconds
- `error`, `string|null`: why the migration failed; empty where it did not fail
- `messages`, `string`: the lines the migration logged, as JSON

## exit status

- `0`: the outcomes were listed
- `1`: no run has the id, the id is no positive integer, `--sort` names a field the outcomes are not sorted on, `--offset` or `--number` is no whole number, `--field` or `--fields` names a field the rows do not have, the history could not be read, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia migration outcome list 12
wp mihratsiia migration outcome list 12 --format=json
```
