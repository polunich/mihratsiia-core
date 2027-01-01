# `wp mihratsiia migration migrate`

applies every outstanding migration

a call of a site that reaches `--time-limit` starts no migration more and pauses a batched one after its step. once the job called every other site, it calls this one again, as long as each call applies a migration or takes a batched one a step further

`--network-only` applies what is outstanding on the installation and on the network, and nothing of a site: each plugin or theme on the lowest site that registers it and does not refuse it, whichever site that is. a line names each site called, unless it is this one alone

the command applies nothing and fails where none of the sites covered runs an extension that `--extension` names. where their last checks found it on none of them, it checks the sites again before it decides

```sh
wp mihratsiia migration migrate [--extension=<ids>] [--all-sites] [--site-filter=<filter>] [--network-only] [--dry-run] [--wait=<seconds>] [--time-limit=<seconds>]
```

## options

- `[--extension=<ids>]`: comma-separated extension ids. default: every one the site registers
- `[--all-sites]`: migrate every site that is not blocked, each in its own process
- `[--site-filter=<filter>]`: the sites to migrate, as `site list --filter` takes them
- `[--network-only]`: apply the migrations of the installation and of the network alone
- `[--dry-run]`: list what would be applied or is held back, applying nothing
- `[--wait=<seconds>]`: how long to wait for another process to let go of the lock
  - default: `0`
- `[--time-limit=<seconds>]`: in one call of a site, start no migration past this many seconds

## exit status

- `0`: every site the job covers applied what it had to; with `--dry-run`, every site was read
- `1`: a migration failed, a plugin, a theme or a migration was refused, the lock is held elsewhere, a site was not reached or failed, a call of a site reached the time limit before it applied a migration or took a batched one a step further, the job was stopped, an extension `--extension` names runs on none of the sites covered, `--site-filter` is no filter of the sites or comes with `--all-sites`, `--network-only` comes with either, or the command could not start: the lines above tell why; with `--dry-run`, a site was not reached, or the command could not start

## examples

```sh
wp mihratsiia migration migrate --all-sites
wp mihratsiia migration migrate --extension=gallery --dry-run
wp mihratsiia migration migrate --network-only
wp mihratsiia migration migrate --url=example.org/shop/
```
