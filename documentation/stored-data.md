# stored data

## tables

the Mihratsiia core keeps its data in the tables below, in the database of WordPress: one set for the installation, which serves every site of every network. each name starts with the prefix of the installation, `$wpdb->base_prefix`, as in `wp_mihratsiia_jobs`, and every plugin and theme that bundles the core shares them.

the core creates the tables as it first writes, not as a plugin that bundles it is activated, and drops them all as it is uninstalled: as a plugin that bundles it is deleted, where `wp-config.php` defines `MIHRATSIIA_ALLOW_UNINSTALL` as `true`, or by `wp mihratsiia uninstall`. neither drops them while a plugin, must-use plugin or theme whose migrations the ledger keeps stays installed, since its code would apply them again.

of a person, the core itself writes the user id and the UUID of the application password that authenticated a request: in the jobs and the runs they started, and in the key of a call between the sites while it lasts. a personal data export of WordPress lists those jobs and runs; an erasure, and the deletion of the account, remove the user id and the UUID from them and keep them as no one's. an export and an erasure cover those of the network they are asked on, and the deletion of an account, which every network shares, those of them all.

the columns of the tables are not promised: a version may change them, as the page compatibility says.

### `mihratsiia_migration_ledger`

the ledger: for each migration on the installation, on each network or on each site, its state, the checksum of its file, the run of its last attempt, when that ran and for how long, the run that applied it, the error that last failed it, and the cursor of a migration in steps between its steps

- personal data: none of its own: the error and the cursor are what the code of the migration wrote
- how long it is kept: an entry is removed as its site is deleted, as a repair finds its site or its network gone, and as its extension is forgotten (`wp mihratsiia migration forget`)

### `mihratsiia_migration_skips`

the skips: each migration whose condition did not hold on the installation, on a network or on a site as a migrate run last asked it there, by which a process that does not run the code of the extension knows of it

- personal data: none
- how long it is kept: a skip is removed as its migration begins or fails, as its site is deleted, as a repair finds its site or its network gone, and as its extension is forgotten (`wp mihratsiia migration forget`)

### `mihratsiia_migration_dependencies`

the migrations of other extensions that each migration of the ledger needs, as its last migrate run read them, by which a rollback refuses to undo a needed one where its process does not run the code of the extension

- personal data: none
- how long it is kept: a row is removed with the entry of the ledger it belongs to, as its migration is rolled back, and as a migrate run finds that the migration no longer needs the other one

### `mihratsiia_migration_owners`

the plugin, must-use plugin or theme each extension belongs to, and where its code is

- personal data: none
- how long it is kept: a row is removed as the last network with entries of its id forgets it, or as its plugin does while it is deleted

### `mihratsiia_migration_runs`

the history of runs: each migrate, repair, rollback, hand-over or forget run, with the job it belongs to, its site and the network of it, where it was started from (the REST API, by a signed-in session or an application password, WP-CLI, the code of a plugin or a theme, or the core itself, for a new site or on a page load that brought code the site had not seen to), who started it, the run it undid, its state, how many migrations it changed, failed or refused and what it came to, whether a time limit stopped it, what it refused and why, and when it started and finished; a refusal may name the address of a site the run could not reach

- personal data: the user id of whoever started the run, and the UUID of the application password that authenticated the request
- how long it is kept: a run is removed with its job, which an operator deletes by hand; a job stays while a row of the ledger names a run of it, while a rollback of a job that stays undid a run of it, and while a run of it is the latest of the installation, whose id the next run follows

### `mihratsiia_migration_outcomes`

what each migration did in a run: applied, skipped, failed, rolled back and the rest, for how long, the error that failed it and the lines it logged

- personal data: none of its own: the error and the lines are what the code of the migration wrote
- how long it is kept: an outcome is removed with its run

### `mihratsiia_migration_status_summaries`

for each site, what its last check found: how many migrations are outstanding, failed, invalid or refused, and when; why no process of the site could be asked, where none could since; how many checks of the site began and the number of the one kept, so of two checks at once the later stays; and when WordPress last stored other plugins or another theme for the site and when the process of the check kept began, so a check made of the code before that change is told stale

- personal data: none
- how long it is kept: a check replaces what the row of its site holds of the one before, unless one that began later is kept; a row is removed as its site is deleted

### `mihratsiia_migration_registrations`

for each site and extension, what the code of the site registered at its last check: the plugin, must-use plugin or theme the extension belongs to and how it is activated, its directories of migrations, what it declares of its migrations (those removed, with the version that removed each, those that need others or that others wait for, the manual ones, and whether the site applies them by itself), the extensions it runs after, the baseline it declares while none of its migrations has an entry, and a fingerprint of what the check read of it

- personal data: none of its own: the failure of a baseline is what the code of the extension threw
- how long it is kept: a check replaces the rows of its site; they are removed as the site is deleted

### `mihratsiia_jobs`

the jobs, each a task over the sites of one network: its kind, that network, the sites it covers, where it was started from (the REST API, by a signed-in session or an application password, WP-CLI, the code of a plugin or a theme, or the core itself, for a new site or on a page load that brought code the site had not seen to), who started it, its state, why it stopped, and when it started and finished

- personal data: the user id of whoever started the job, and the UUID of the application password that authenticated the request
- how long it is kept: a job is removed with its sites, its runs and their outcomes, and the outcomes and the refusals of its seeds, as an operator deletes it through the REST API, with `wp mihratsiia job delete` or from the code of a plugin or a theme; no job is removed by itself

### `mihratsiia_job_sites`

each site of a job: its state, what it ended in, how many calls it took, when it started, when its last call began and ended, when it finished, and why it failed where it did

- personal data: none
- how long it is kept: a row is removed with its job

### `mihratsiia_seed_outcomes`

what each seed did on the installation, on a network or on a site in a job: its state, when it started and finished, the error that failed it, the lines it logged, and the cursor of a seed in steps between its steps

- personal data: none of its own: the error, the lines and the cursor are what the code of the seed wrote
- how long it is kept: an outcome is removed with its job

### `mihratsiia_seed_refusals`

each plugin and theme whose seeds a job did not run on a site: why, and on which kinds of target

- personal data: none
- how long it is kept: the refusals of a site are replaced each time the job calls the site, and removed with the job

### `mihratsiia_loopback_keys`

one-time keys by which the core calls its own sites over HTTP, each kept as its SHA-256 hash: each lets one call through for 60 seconds, and holds that call

- personal data: a call of a run names who started the run: the user id and the UUID of the application password
- how long it is kept: a key is removed as its call arrives, or as the process that issued it ends; one that process left behind is removed by a later call, once its time passed

### `mihratsiia_schema_versions`

the version of the tables of each module of the core, and the lowest version of the core that may use them

- personal data: none
- how long it is kept: a row is kept as long as the tables of its module

## what migrations and seeds write

some columns hold what the code of a migration writes, which the core does not read: the cursor a migration in steps returns, in its entry of the ledger until it is applied; the error a migration throws, with its message, its file and its line, or the query of it that failed, with the error the database gave, in its entry of the ledger until its next attempt and in the outcome of its run; and the lines it logs (`Context::log()`), in the outcome of its run. the outcome of a seed holds the same three, the cursor until the seed has ended.

no user owns that text, so a personal data export does not list it and an erasure does not remove it: it goes with its entry or its run, and that of a seed with its job. a migration or a seed that handles personal data keeps it out of its cursor, its errors and its lines; a query that failed is kept as it was sent, with the values it writes.

## the error log

the core writes to the error log of PHP the failure behind an answer of the REST API with a status of 500 or above, and what fails where no caller is told: removing the rows of a deleted site, anonymizing the jobs or the runs of a deleted user, the migrate run of a new site, the automatic check and the automatic migrate run of a site, forgetting the code a site has seen to as a run finishes there, marking a check stale as the plugins or the theme change, a call between the sites, a check of Site Health, releasing a lock and undoing a failed write; that OPcache may run the migration files of the release before, where `opcache.restrict_api` forbids the site to reset them; and, as a plugin that bundles the core is deleted, that `MIHRATSIIA_ALLOW_UNINSTALL` is defined as anything but `true`.

a line names by its id the site or the user it is about, where it is about one, and holds the exception of a failure: its class, its message, its file and line, and the stack of calls. where the setting of PHP `zend.exception_ignore_args` is off, as in the development settings of PHP and where no `php.ini` sets it, the stack holds the arguments of each call, which may be personal data.

the core neither rotates nor removes the log. where it goes is the setting of PHP `error_log`, which WordPress points at `debug.log` in the content directory, `WP_CONTENT_DIR`, where `WP_DEBUG` is on and `WP_DEBUG_LOG` is `true`, or at the path `WP_DEBUG_LOG` holds; who may read it and how long it is kept are settings of the server.

## the option of a site

a site that applies the migrations of an extension by itself (`Extension::withAutomaticMigration()`) keeps the option `mihratsiia_seen_code`: fingerprints of the code it has seen to, six at most, and when it saw to each, so that a request of the same code looks no further. WordPress loads it with the other options of the site. it holds no personal data.

a fingerprint counts for an hour. the option is removed as a run finishes on the site, unless the site started that run by itself for code it had not seen to. as the core is uninstalled, it is removed from every site, with the tables.

## nothing else

the core keeps no transient, metadata, entry of the object cache, event of WP-Cron, file or cookie of its own: what it stores is in its tables, in the option above and in the error log.
