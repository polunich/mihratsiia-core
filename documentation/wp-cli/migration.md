# `wp mihratsiia migration`

applies, inspects and creates the database migrations of plugins and themes

a process works for the network and for its own site, the one `--url` names: a site migration runs where the code of its site is loaded. a migrate run, a check, a repair, a rollback, a hand-over and a forget are jobs this process performs to their end, recorded in the history with the origin `cli`; `--all-sites` makes the job cover every site WordPress does not block, as `is_blocked` of `wp mihratsiia site list` tells, and `--network-only` makes a migrate run or a repair cover the installation and the network alone, through the sites that register their migrations. a site WordPress blocks, archived, spam or deleted, is served where `--url` or `--site-filter` names it. each other site is served by a process of its own, one after another, as `wp core update-db --network` does. this process prints what each site did. creating a migration writes its file and is no job

## commands

- [`wp mihratsiia migration status`](migration/status.md): shows where every migration stands, keeping nothing
- [`wp mihratsiia migration check`](migration/check.md): checks the site: reads each migration, keeps the counts the network lists
- [`wp mihratsiia migration migrate`](migration/migrate.md): applies every outstanding migration
- [`wp mihratsiia migration repair`](migration/repair.md): makes the ledger agree with the migration files, running no migration
- [`wp mihratsiia migration rollback`](migration/rollback.md): rolls back one migrate run: undoes its versioned migrations, newest first
- [`wp mihratsiia migration hand-over`](migration/hand-over.md): hands an extension id over to the code that registers it on this site
- [`wp mihratsiia migration forget`](migration/forget.md): forgets the rows and the owner the ledger keeps of an extension id
- [`wp mihratsiia migration create`](migration/create.md): creates the file of a new migration of a plugin or theme
- [`wp mihratsiia migration network-overview`](migration/network-overview.md): reads the migrations of the network at a glance
- [`wp mihratsiia migration network-overview get`](migration/network-overview/get.md): shows the migrations of the network at a glance, keeping nothing
- [`wp mihratsiia migration site-overview`](migration/site-overview.md): reads the migrations of a site at a glance
- [`wp mihratsiia migration site-overview get`](migration/site-overview/get.md): shows the migrations of a site at a glance, keeping nothing
- [`wp mihratsiia migration run`](migration/run.md): reads the runs of the history
- [`wp mihratsiia migration run list`](migration/run/list.md): lists the runs the history keeps
- [`wp mihratsiia migration run get`](migration/run/get.md): shows one run
- [`wp mihratsiia migration outcome`](migration/outcome.md): reads what each migration came to in a run of the history
- [`wp mihratsiia migration outcome list`](migration/outcome/list.md): lists what each migration came to in a run
