# WP-CLI

the commands of the core

each kind of work has a group of its own, `migration` for the migrations of the plugins and themes, `seed` for the data they fill their tables with, `job` for the jobs that carry that work out, `site` for the sites of the network and what each module keeps of them, `core-copy` for the copies of the core they bundle; `uninstall` drops what the core keeps, all of it at once; `serve` is the command a process of another site answers by, which the core runs itself

## commands

- [`wp mihratsiia migration`](wp-cli/migration.md): applies, inspects and creates the database migrations of plugins and themes
- [`wp mihratsiia migration status`](wp-cli/migration/status.md): shows where every migration stands, keeping nothing
- [`wp mihratsiia migration check`](wp-cli/migration/check.md): checks the site: reads each migration, keeps the counts the network lists
- [`wp mihratsiia migration migrate`](wp-cli/migration/migrate.md): applies every outstanding migration
- [`wp mihratsiia migration repair`](wp-cli/migration/repair.md): makes the ledger agree with the migration files, running no migration
- [`wp mihratsiia migration rollback`](wp-cli/migration/rollback.md): rolls back one migrate run: undoes its versioned migrations, newest first
- [`wp mihratsiia migration hand-over`](wp-cli/migration/hand-over.md): hands an extension id over to the code that registers it on this site
- [`wp mihratsiia migration forget`](wp-cli/migration/forget.md): forgets the rows and the owner the ledger keeps of an extension id
- [`wp mihratsiia migration create`](wp-cli/migration/create.md): creates the file of a new migration of a plugin or theme
- [`wp mihratsiia migration network-overview`](wp-cli/migration/network-overview.md): reads the migrations of the network at a glance
- [`wp mihratsiia migration network-overview get`](wp-cli/migration/network-overview/get.md): shows the migrations of the network at a glance, keeping nothing
- [`wp mihratsiia migration site-overview`](wp-cli/migration/site-overview.md): reads the migrations of a site at a glance
- [`wp mihratsiia migration site-overview get`](wp-cli/migration/site-overview/get.md): shows the migrations of a site at a glance, keeping nothing
- [`wp mihratsiia migration run`](wp-cli/migration/run.md): reads the runs of the history
- [`wp mihratsiia migration run list`](wp-cli/migration/run/list.md): lists the runs the history keeps
- [`wp mihratsiia migration run get`](wp-cli/migration/run/get.md): shows one run
- [`wp mihratsiia migration outcome`](wp-cli/migration/outcome.md): reads what each migration came to in a run of the history
- [`wp mihratsiia migration outcome list`](wp-cli/migration/outcome/list.md): lists what each migration came to in a run
- [`wp mihratsiia seed`](wp-cli/seed.md): fills the tables of plugins and themes with data for development or tests
- [`wp mihratsiia seed list`](wp-cli/seed/list.md): lists the seeds of the plugins and themes this site runs
- [`wp mihratsiia seed run`](wp-cli/seed/run.md): fills the tables of plugins and themes with the data of their seeds
- [`wp mihratsiia seed create`](wp-cli/seed/create.md): creates the file of a new seed of a plugin or theme
- [`wp mihratsiia seed outcome`](wp-cli/seed/outcome.md): reads what each seed came to on each target in a job
- [`wp mihratsiia seed outcome list`](wp-cli/seed/outcome/list.md): lists what each seed came to on each target in a job
- [`wp mihratsiia seed refusal`](wp-cli/seed/refusal.md): reads which plugins and themes a job did not seed, and why
- [`wp mihratsiia seed refusal list`](wp-cli/seed/refusal/list.md): lists the plugins and themes whose seeds a job did not run, and why
- [`wp mihratsiia job`](wp-cli/job.md): reads, performs, stops and deletes the jobs of the core
- [`wp mihratsiia job list`](wp-cli/job/list.md): lists the jobs the history keeps
- [`wp mihratsiia job get`](wp-cli/job/get.md): shows one job
- [`wp mihratsiia job perform`](wp-cli/job/perform.md): performs a job to its end, from where it was left
- [`wp mihratsiia job stop`](wp-cli/job/stop.md): stops a running job
- [`wp mihratsiia job delete`](wp-cli/job/delete.md): deletes jobs, all of them or none, with what each module keeps of them
- [`wp mihratsiia job site`](wp-cli/job/site.md): reads the sites a job reached
- [`wp mihratsiia job site list`](wp-cli/job/site/list.md): lists the sites a job reached and what it came to on each
- [`wp mihratsiia site`](wp-cli/site.md): reads the sites of the network
- [`wp mihratsiia site list`](wp-cli/site/list.md): lists the sites of the network, with what each module keeps of a site
- [`wp mihratsiia site get`](wp-cli/site/get.md): shows one site, with what each module keeps of it
- [`wp mihratsiia core-copy`](wp-cli/core-copy.md): shows the copies of the core that plugins and themes bundle
- [`wp mihratsiia core-copy list`](wp-cli/core-copy/list.md): lists the copies of the core and what the selection made of each
- [`wp mihratsiia uninstall`](wp-cli/uninstall.md): drops every table of the core, with what the ledger keeps

## global parameters

every command also takes the global parameters of WP-CLI; `--url=<url>` names the site the process of a command works for

[the global parameters in the handbook of WP-CLI](https://make.wordpress.org/cli/handbook/references/config/#global-parameters)
