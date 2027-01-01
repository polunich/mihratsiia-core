# `wp mihratsiia migration repair`

makes the ledger agree with the migration files, running no migration

an applied versioned file that changed gets its checksum realigned; an applied file that is gone is marked deleted; an applied file that cannot be read is refused, and so is a plugin or theme whose extension id the ledger keeps for another one. the rows of sites and networks that no longer exist are forgotten, each told with how many migrations it had. a migration is realigned or marked deleted on every target of the network that applied it, whichever site the repair goes through: the site only gives the files, and the line of the migration tells how many targets it changed. run it only once you know the change needs nothing applied again

`--network-only` repairs the migrations of the installation and of the network, and nothing of a site, those that no longer exist included: each plugin or theme on the lowest site that registers it, whichever site that is. a line names each site called, unless it is this one alone

the command changes nothing and fails where none of the sites covered registers an extension that `--extension` names. where their last checks found it on none of them, it checks the sites again before it decides

```sh
wp mihratsiia migration repair [<migration>] [--extension=<ids>] [--all-sites] [--site-filter=<filter>] [--network-only] [--wait=<seconds>]
```

## options

- `[<migration>]`: one migration's name. default: every migration
- `[--extension=<ids>]`: comma-separated extension ids. default: every one the site registers
- `[--all-sites]`: repair through every site that is not blocked, each in its process
- `[--site-filter=<filter>]`: the sites to repair through, as `site list --filter` takes them
- `[--network-only]`: repair the migrations of the installation and of the network alone
- `[--wait=<seconds>]`: how long to wait for another process to let go of the lock
  - default: `0`

## exit status

- `0`: every site the job covers was repaired
- `1`: a file that cannot be read, a plugin or a theme was refused, the lock is held elsewhere, a site was not reached or failed, the job was stopped, an extension `--extension` names is registered on none of the sites covered, `--site-filter` is no filter of the sites or comes with `--all-sites`, `--network-only` comes with either, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia migration repair
wp mihratsiia migration repair 2026_01_01_000001_create_albums
wp mihratsiia migration repair --network-only
```
