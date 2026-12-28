# `wp mihratsiia job delete`

deletes jobs, all of them or none, with what each module keeps of them

a job goes with the sites it reached and what every module keeps of it, as the runs it asked for; no job is deleted but by hand. a job stays while a step of it may still write: while a process performs it, and for a while after its latest activity; and while a module still needs what it keeps of the job. every reason a job stays is told

```sh
wp mihratsiia job delete <job>... [--wait=<seconds>] [--yes]
```

## options

- `<job>...`: the ids of the jobs
- `[--wait=<seconds>]`: how long to wait for another process to let go of the lock
  - default: `0`
- `[--yes]`: answer yes to the confirmation

## exit status

- `0`: the jobs were deleted, or the confirmation was declined
- `1`: a job stays, an id is no positive integer, the lock is held elsewhere, the history could not be written, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia job delete 12
wp mihratsiia job delete 12 13 14 --yes
```
