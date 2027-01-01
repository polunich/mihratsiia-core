# `wp mihratsiia migration network-overview get`

shows the migrations of the network at a glance, keeping nothing

the sites are counted by what their last checks found, so no site is asked; `wp mihratsiia site list --filter` lists the sites of each count. the migrations of the network itself are counted as they stand now, whichever site registers them; `wp mihratsiia migration status` lists those the site of the command registers

```sh
wp mihratsiia migration network-overview get [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `[--field=<field>]`: the one field to print, its value alone for each row
- `[--fields=<fields>]`: the fields to print, comma-separated; every field where not given
- `[--format=<format>]`: render output in a particular format
  - default: `table`
  - options: `table`, `json`, `csv`, `yaml`

## available fields

the one row is the overview, with these fields:

- `site_count`, `int`: every site of the network that is not blocked, those never checked included
- `blocked_site_count`, `int`: the sites WordPress blocks, archived, spam or deleted (`is_blocked` of `wp mihratsiia site list`): no other count holds them
- `never_checked_site_count`, `int`: the sites no process of which ever checked them
- `stale_site_count`, `int`: the sites whose last check is stale, so what it counts there may be out of date; `is_stale` of `wp mihratsiia site list` tells which
- `outstanding_site_count`, `int`: the sites whose last check found a migration a migrate run would apply, a failed one included
- `failed_site_count`, `int`: the sites whose last check found a failed migration
- `invalid_site_count`, `int`: the sites whose last check found an applied migration a migrate run refuses its extension over
- `refused_site_count`, `int`: the sites whose last check found an extension or a migration refused, which holds back a migration of the site
- `unreached_site_count`, `int`: the sites whose status summary holds an `error`: no process of theirs could be asked, and none checked the site since
- `oldest_check_time`, `string|null`: the check time of the site checked longest ago, as `2026-01-31T12:00:00+00:00`: the counts of what the checks found are no older than it; empty while no site was checked
- `network_outstanding_count`, `int`: the migrations of the installation and of the network a migrate run would apply, as they stand now, whichever site registers them, the failed ones included
- `network_failed_count`, `int`: the failed migrations of the installation and of the network, as they stand now
- `network_invalid_count`, `int`: the applied migrations of the installation and of the network a migrate run refuses their extension over, as they stand now
- `network_refusal_count`, `int`: the extensions every site that registers them refuses to run, and the migrations refused because one they need is not applied, which hold back a migration of the installation or of the network

## exit status

- `0`: the overview was shown
- `1`: `--field` or `--fields` names a field the row does not have, a plugin or theme registers its extension wrongly, the overview could not be read, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia migration network-overview get
wp mihratsiia migration network-overview get --format=json
wp mihratsiia migration network-overview get --field=site_count
```
