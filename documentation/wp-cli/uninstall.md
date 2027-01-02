# `wp mihratsiia uninstall`

drops every table of the core, with what the ledger keeps

drops the tables of the core, which every network of the installation shares: the ledger of the migrations of every plugin and theme, the history of the runs, the jobs with what their seeds came to, and the versions of their schemas; and removes the option `mihratsiia_seen_code` of each site. the data the migrations and the seeds wrote stays as it is. it is refused while a plugin, must-use plugin or theme whose migrations the ledger keeps is installed, other than those of the extensions `--extension` names: its code would find the ledger empty and apply its migrations again. an extension that migrates automatically refuses it though named, as a visit to a site would apply its migrations again before its code is gone: delete its plugin or theme first. the order for the others is: stop whatever runs `wp mihratsiia migration migrate` on a schedule, run this command, then delete the plugins and themes it was told of. the tables come back as soon as code of the core uses them again, but not by the check a site makes on its own

```sh
wp mihratsiia uninstall [--extension=<ids>] [--wait=<seconds>] [--yes]
```

## options

- `[--extension=<ids>]`: comma-separated extension ids of the code deleted next. default: none
- `[--wait=<seconds>]`: how long to wait for the runs of every network to end
  - default: `0`
- `[--yes]`: answer yes to the confirmation

## exit status

- `0`: the tables were dropped, or the confirmation was declined
- `1`: an installed plugin or theme refused the drop, the lock is held elsewhere, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia uninstall
wp mihratsiia uninstall --extension=gallery,bookmarks --yes
```
