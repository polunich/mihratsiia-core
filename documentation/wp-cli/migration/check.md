# `wp mihratsiia migration check`

checks the site: reads each migration, keeps the counts the network lists

```sh
wp mihratsiia migration check [--all-sites] [--site-filter=<filter>]
```

## options

- `[--all-sites]`: check every site that is not blocked, each in a process of its own
- `[--site-filter=<filter>]`: the sites to check, as `site list --filter` takes them

## exit status

- `0`: every site the job covers was checked
- `1`: a site was not reached or failed, the job was stopped, `--site-filter` is no filter of the sites or comes with `--all-sites`, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia migration check --all-sites
wp mihratsiia migration check --site-filter='{"id":{"@in":[2,3]}}'
```
