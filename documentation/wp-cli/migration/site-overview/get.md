# `wp mihratsiia migration site-overview get`

shows the migrations of a site at a glance, keeping nothing

the migrations of the installation, of the network and of the site are counted as they stand now, by a process of the site; `wp mihratsiia migration status` lists them. what the last check of the site found, those above it left out, is among the fields of `wp mihratsiia site get`

```sh
wp mihratsiia migration site-overview get <site> [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `<site>`: the id of the site
- `[--field=<field>]`: the one field to print, its value alone for each row
- `[--fields=<fields>]`: the fields to print, comma-separated; every field where not given
- `[--format=<format>]`: render output in a particular format
  - default: `table`
  - options: `table`, `json`, `csv`, `yaml`

## available fields

the one row is the overview, with these fields:

- `site_id`, `int`: the site the overview is of
- `outstanding_count`, `int`: the migrations of the installation, of the network and of the site a migrate run of the site would apply, the failed ones included
- `failed_count`, `int`: the failed migrations of the installation, of the network and of the site
- `invalid_count`, `int`: the applied migrations of the installation, of the network and of the site a migrate run refuses their extension over
- `refusal_count`, `int`: the extensions and migrations a migrate run of the site would refuse, which hold back a migration of the installation, of the network or of the site

## exit status

- `0`: the overview was shown
- `1`: the network has no site of the id, the id is no positive integer, `--field` or `--fields` names a field the row does not have, no process of the site answered, a plugin or theme of the site registers its extension wrongly, the overview could not be read, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia migration site-overview get 2
wp mihratsiia migration site-overview get 2 --format=json
wp mihratsiia migration site-overview get 2 --field=failed_count
```
