# `wp mihratsiia seed list`

lists the seeds of the plugins and themes this site runs

the seeds of the installation, of the network and of this site come in the order a run takes them. a warning names each plugin or theme whose seeds a run would refuse, and why, as one with migrations to apply. a file is found by its name and not loaded, so what it returns is seen by a run alone

```sh
wp mihratsiia seed list [--extension=<ids>] [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `[--extension=<ids>]`: comma-separated extension ids. default: every one the site registers
- `[--field=<field>]`: the one field to print, its value alone for each row
- `[--fields=<fields>]`: the fields to print, comma-separated; every field where not given
- `[--format=<format>]`: render output in a particular format
  - default: `table`
  - options: `table`, `json`, `csv`, `yaml`, `count`

## available fields

each row is one seed, with these fields:

- `extension_id`, `string`: the plugin or theme the seed belongs to
- `seed_name`, `string`: the file name of the seed without `.php`
- `target_kind`, `string`: what it fills: `installation`, `network` or `site`
  - values: `installation`, `network`, `site`
- `path`, `string`: the file

## exit status

- `0`: the seeds were listed, those a run would refuse among them
- `1`: a plugin or theme registers its migrations or seeds wrongly, an id of `--extension` breaks its rule, `--field` or `--fields` names a field the rows do not have, the database could not be read, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia seed list
wp mihratsiia seed list --extension=shop --format=json
```
