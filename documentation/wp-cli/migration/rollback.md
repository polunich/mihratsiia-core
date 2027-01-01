# `wp mihratsiia migration rollback`

rolls back one migrate run: undoes its versioned migrations, newest first

each is `rolled back` from then, and the next migrate run applies it again; the repeatable migrations the migrate run applied stay applied. refuses to start unless every migration of the migrate run can be undone, its plugin or theme is loaded in this process and is the one the ledger keeps its extension id for, its site loads the plugins and themes of this process, and its file is unchanged

without `<run>`, it rolls back the latest migrate run that applied a versioned migration of the plugins and themes loaded in this process

with `--job`, it rolls back every migrate run of one job: on each site the job changed, in a process that loads the plugins and themes of that site, and once nothing of it is left on a site, on the network and on the installation. it reads first what each site would undo, and where one refuses or cannot be reached it undoes nothing. a migration that fails to undo stops it: the sites before stay rolled back, and the same command goes on with what is left. the job must be completed or stopped

```sh
wp mihratsiia migration rollback [<run>] [--job=<id>] [--dry-run] [--wait=<seconds>] [--yes]
```

## options

- `[<run>]`: the id of the migrate run, as status shows it in `run_id`
- `[--job=<id>]`: the id of the job whose migrate runs to roll back, in place of `<run>`
- `[--dry-run]`: list what would be undone or is held back, undoing nothing
- `[--wait=<seconds>]`: how long to wait for another process to let go of the lock
  - default: `0`
- `[--yes]`: answer yes to the confirmation

## exit status

- `0`: the migrate run or the job was rolled back, there was none to roll back, or the confirmation was declined; with `--dry-run`, every site was read, whatever it refuses
- `1`: a migration could not be undone, the rollback was refused, the lock is held elsewhere, a site was not reached or failed, a call of the site reached the time limit of its process before it undid a migration or a step of one, the job was stopped, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia migration rollback
wp mihratsiia migration rollback 12 --dry-run
wp mihratsiia migration rollback 12 --yes
wp mihratsiia migration rollback --job=7 --dry-run
```
