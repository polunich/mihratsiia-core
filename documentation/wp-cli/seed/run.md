# `wp mihratsiia seed run`

fills the tables of plugins and themes with the data of their seeds

runs the seeds of the installation, of the network and of each site covered, in that order, each from its start: a seed is written to be safe to repeat. one that fails stops its plugin or theme and those that run after it, and the others go on. a plugin or theme with migrations to apply, or one it builds on, is refused: migrate it first

asks before it writes where the environment of WordPress is `production`, the default where `WP_ENVIRONMENT_TYPE` is not set

a call of a site that reaches `--time-limit` starts no further seed and pauses a batched one after its step; the job calls the site again, as long as each call runs a seed or takes a batched one a step further. a line names each site called, unless it is this one alone

```sh
wp mihratsiia seed run [--extension=<ids>] [--seed=<name>] [--all-sites] [--site-filter=<filter>] [--wait=<seconds>] [--time-limit=<seconds>] [--yes]
```

## options

- `[--extension=<ids>]`: comma-separated extension ids. default: every one the site registers
- `[--seed=<name>]`: the one seed to run, by file name without `.php`, of `--extension`
- `[--all-sites]`: seed every site that is not blocked, each in its own process
- `[--site-filter=<filter>]`: the sites to seed, as `site list --filter` takes them
- `[--wait=<seconds>]`: how long to wait for another process to let go of the lock
  - default: `0`
- `[--time-limit=<seconds>]`: in one call of a site, start no seed past this many seconds
- `[--yes]`: answer yes to the question asked on production

## exit status

- `0`: every site the job covers ran its seeds, or the question was not answered with yes and nothing ran
- `1`: a seed failed, a plugin or theme was refused, the lock is held elsewhere, a site was not reached or failed, a call of a site reached the time limit before it ran a seed or took a batched one a step further, the job was stopped, an extension `--extension` names runs on none of the sites covered, `--seed` breaks its rule or comes without the one extension it is of, `--site-filter` is no filter of the sites or comes with `--all-sites`, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia seed run
wp mihratsiia seed run --extension=shop --seed=orders
wp mihratsiia seed run --all-sites --yes
```
