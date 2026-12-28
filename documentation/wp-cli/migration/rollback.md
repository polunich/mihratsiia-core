# `wp mihratsiia migration rollback`

rolls back one migrate run: undoes its versioned migrations, newest first

the next migrate run applies them again; the repeatable migrations the migrate run applied stay applied. refuses to start unless every migration of the migrate run can be undone, its plugin or theme is loaded in this process and is the one the ledger keeps its extension id for, its site loads the plugins and themes of this process, and its file is unchanged

without `<run>`, it rolls back the latest migrate run that applied a versioned migration of the plugins and themes loaded in this process

```sh
wp mihratsiia migration rollback [<run>] [--wait=<seconds>] [--yes]
```

## options

- `[<run>]`: the id of the migrate run, as status shows it in `run_id`
- `[--wait=<seconds>]`: how long to wait for another process to let go of the lock
  - default: `0`
- `[--yes]`: answer yes to the confirmation

## exit status

- `0`: the migrate run was rolled back, there was none to roll back, or the confirmation was declined
- `1`: a migration could not be undone, the rollback was refused, the lock is held elsewhere, the site was not reached or failed, the job was stopped, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia migration rollback
wp mihratsiia migration rollback 12 --yes
```
