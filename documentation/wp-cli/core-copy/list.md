# `wp mihratsiia core-copy list`

lists the copies of the core and what the selection made of each

```sh
wp mihratsiia core-copy list [--sort=<fields>] [--offset=<offset>] [--number=<number>] [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `[--sort=<fields>]`: the fields to sort on, comma-separated: `id` alone
  - default: `id`
- `[--offset=<offset>]`: how many copies to skip
  - default: `0`
- `[--number=<number>]`: how many copies to list at most, all of them where it is not given
- `[--field=<field>]`: the one field to print, its value alone for each row
- `[--fields=<fields>]`: the fields to print, comma-separated; every field where not given
- `[--format=<format>]`: render output in a particular format
  - default: `table`
  - options: `table`, `json`, `csv`, `yaml`, `count`

## available fields

each row is one copy, in the order the copies registered unless `--sort` says otherwise, `-id` the other way. Composer runs the registration of a version once in a process, so a version that several plugins or themes bundle unprefixed is one row, with the directory of the one WordPress loads first. the fields:

- `version`, `string`: the version of the copy
- `standing`, `string`: `selected`, the copy that runs; `prefixed`, a copy a tool moved into another namespace, which never runs; `needs a newer php` and `needs a newer wordpress`, a copy whose minimum the site does not meet; `superseded`, a copy the site could run, as new as the selected one or older; `registered late`, a newer copy loaded after the selection, which runs from the next process
  - values: `selected`, `prefixed`, `needs a newer php`, `needs a newer wordpress`, `superseded`, `registered late`
- `directory`, `string`: where the copy is, inside the plugin or theme that bundles it
- `namespace`, `string`: the namespace of its classes
- `required_php_version`, `string`: the lowest PHP the copy runs on
- `required_wordpress_version`, `string`: the lowest WordPress the copy runs on
- `can_use_tables`, `string`: `no` for a copy older than the lowest version of the core the tables need: where the site runs it, the core refuses to use them; `yes` for any other copy, and for every copy where no tables were made
  - values: `yes`, `no`
  - the values are exhaustive, as [compatibility](../../compatibility.md) tells

## exit status

- `0`: the copies were listed
- `1`: `--sort` names a field the copies are not sorted on, `--offset` or `--number` is no whole number, `--field` or `--fields` names a field the rows do not have, the lowest version of the core the tables need could not be read, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia core-copy list
wp mihratsiia core-copy list --format=json
```
