# `wp mihratsiia job stop`

stops a running job

no step of it starts any longer, and the process that performs it ends it after the step under way. a job that is not running stays as it is

```sh
wp mihratsiia job stop <job>
```

## options

- `<job>`: the id of the job

## exit status

- `0`: the job is stopped, or was not running: the line above tells where it stands
- `1`: no job has the id, the id is no positive integer, the job could not be written, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia job stop 12
```
