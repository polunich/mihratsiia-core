# `wp mihratsiia seed`

fills the tables of plugins and themes with data for development or tests

a seed is a file of a plugin or theme that writes such data, or data for a demonstration. it runs only where it is asked for, by `run` or by code through `Core::seeder()`: no migrate run, no new site and no check runs one. a run is a job this process performs to its end. the history keeps it with the origin `cli`, what each seed came to on each target and which plugins and themes were refused. data every site needs is no seed but a repeatable migration, which `wp mihratsiia migration migrate` applies

## commands

- [`wp mihratsiia seed list`](seed/list.md): lists the seeds of the plugins and themes this site runs
- [`wp mihratsiia seed run`](seed/run.md): fills the tables of plugins and themes with the data of their seeds
- [`wp mihratsiia seed create`](seed/create.md): creates the file of a new seed of a plugin or theme
- [`wp mihratsiia seed outcome`](seed/outcome.md): reads what each seed came to on each target in a job
- [`wp mihratsiia seed outcome list`](seed/outcome/list.md): lists what each seed came to on each target in a job
- [`wp mihratsiia seed refusal`](seed/refusal.md): reads which plugins and themes a job did not seed, and why
- [`wp mihratsiia seed refusal list`](seed/refusal/list.md): lists the plugins and themes whose seeds a job did not run, and why
