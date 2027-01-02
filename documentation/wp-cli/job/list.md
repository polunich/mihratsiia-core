# `wp mihratsiia job list`

lists the jobs the history keeps

the newest come first unless `--sort` says otherwise: a field sorts descending where it starts with `-`, as `-startTime`. `--finished=no` lists those that never finished: the running and the abandoned

```sh
wp mihratsiia job list [--finished=<finished>] [--sort=<fields>] [--offset=<offset>] [--number=<number>] [--field=<field>] [--fields=<fields>] [--format=<format>]
```

## options

- `[--finished=<finished>]`: `yes` for the jobs that finished alone, `no` for the others
- `[--sort=<fields>]`: the fields to sort on, comma-separated: `id`, `startTime`, `finishTime`
  - default: `-id`
- `[--offset=<offset>]`: how many jobs to skip
  - default: `0`
- `[--number=<number>]`: how many jobs to list at most, all of them where it is not given
- `[--field=<field>]`: the one field to print, its value alone for each row
- `[--fields=<fields>]`: the fields to print, comma-separated; every field where not given
- `[--format=<format>]`: render output in a particular format
  - default: `table`
  - options: `table`, `json`, `csv`, `yaml`, `count`

## available fields

each row is one job, with these fields, then those each module adds:

- `id`, `int`: the id of the job, which the other commands of the group take
- `network_id`, `int`: the network whose sites the job runs over; 1 on a single site
- `parameters`, `string`: what the job asks of each site, as JSON: its `kind`, as `<module>/<kind>`, the name the module that does it gives it, and the members of the kind
- `site_filter`, `string|null`: the sites the job covers, as JSON, written as the REST API writes the filter of its sites list; empty for every site WordPress does not block
- `state`, `string`: `running`, `completed`, `stopped`, or `abandoned` where no process performs it and no step of it came for a while
  - values: `running`, `completed`, `stopped`, `abandoned`
- `conclusion`, `string`: `success`; `warning` where a site came to a warning, an operator stopped the job, or it is abandoned; `error` where a site came to an error, or the job stopped on the lock, on a failure or as its network is gone
  - values: `success`, `warning`, `error`
  - the values are exhaustive, as [compatibility](../../compatibility.md) tells
- `concurrency`, `int`: how many steps of it a client of the REST API or code may have under way at a time
- `site_count`, `int`: the sites its filter kept when it started
- `finished_count`, `int`: the sites whose last call ended them
- `completed_count`, `int`: the sites it completed
- `unreached_count`, `int`: the sites no process served
- `incomplete_count`, `int`: the sites left with work not done, which the job does not call again
- `entry_point`, `string`: where the job came in
  - values: `admin`, `application`, `cli`, `php`, `automatic`
- `trigger`, `string|null`: what made the core start it on its own; empty where an operator or code asked
  - values: `new site`, `page load`
- `user_id`, `int`: who started it, 0 for no one
- `user_name`, `string|null`: the name WordPress shows for who started it; empty for no one and for a user deleted since
- `stop_cause`, `string|null`: why it stopped: `operator`, `lock held`, `failure` or `network gone`
  - values: `operator`, `lock held`, `failure`, `network gone`
- `stop_reason`, `string|null`: what failed, or who holds the lock
- `start_time`, `string`: when it started, as `2026-01-31T12:00:00+00:00`
- `activity_time`, `string`: when a step last recorded something
- `finish_time`, `string|null`: when it finished; empty for a job that never did
- `changed_count`, `int|null`: what the runs of the job changed, summed over its sites; empty where none of them finished
- `failed_count`, `int|null`: what failed in the runs, or whose undoing did
- `refusal_count`, `int|null`: the extensions and migrations the runs refused

## exit status

- `0`: the jobs were listed
- `1`: `--finished` is neither `yes` nor `no`, `--sort` names a field the jobs are not sorted on, `--offset` or `--number` is no whole number, `--field` or `--fields` names a field the rows do not have, the history could not be read, or the command could not start: the lines above tell why

## examples

```sh
wp mihratsiia job list
wp mihratsiia job list --finished=no --format=json
wp mihratsiia job list --sort=-finishTime --offset=20 --number=20
```
