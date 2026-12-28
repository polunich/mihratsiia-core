# public API

what the core promises to the PHP code of plugins and themes: the classes below, in the namespace `Polunich\Mihratsiia\Core`, and the hooks.

## registering migrations

a plugin or a theme tells where its migrations are: it listens to the action `mihratsiia_migration_register` and registers an extension with the registry the action hands it

- [`mihratsiia_migration_register`](public-api/registering/mihratsiia-migration-register.md): fires for the plugins and the theme of the process to register the extensions of their migrations, when the core first reads them, after `after_setup_theme`
- [`Registry`](public-api/registering/registry.md): the extensions and adapters registered in this process. a process carries the code of one site (its theme, its plugins, the network plugins, the must-use plugins), so the registry holds what that code registers and no other. the code is asked at the first read, so every registration made until then counts, and a read fails where asking the code fails (`Discovery::discover()`)
- [`Extension`](public-api/registering/extension.md): a plugin or theme that brings migrations: a directory per target kind, and where it is active. the id names its migrations among those of every extension (`MigrationId`), so it never changes once one of them was applied
- [`Extensions\Adapter`](public-api/registering/extensions-adapter.md): runs a migration file written for another runner, unchanged
- [`Laravel\Adapter`](public-api/registering/laravel-adapter.md): runs files in laravel's format unchanged: `<timestamp>_<name>.php` returning an instance of `Illuminate\Database\Migrations\Migration` with `up()` and, where it can be undone, `down()`. the class is named as a string, so the core never loads illuminate itself; the files bring it with the plugin or theme they belong to.
- [`MigrationFile`](public-api/registering/migration-file.md): one migration file of an extension, named by the file name without `.php`. its contents are read when they are asked for, each time, so listing the files of an extension reads none of them
- [`Baseline`](public-api/registering/baseline.md): what an extension applied with a runner of its own before it came here, so that none of it runs again. read each time it is needed until the extension has a record of its own here, and never after
- [`BaselineEntry`](public-api/registering/baseline-entry.md): one migration an extension applied on one target before it moved here

## writing a migration

a migration file returns an object of these interfaces; the runner hands each call what it is told of the one application it performs

- [`Migration`](public-api/writing/migration.md): a change applied to a target, as often as its category says (`Files\MigrationCategory`). a migration file returns an instance: `return new class () implements Migration { ... };`
- [`Batched`](public-api/writing/batched.md): a data change too long for one request, applied step by step instead of through `up()`. a migration file returns an instance of this or of `Migration`, never of both
- [`Reversible`](public-api/writing/reversible.md): a migration that can be undone. a rollback refuses to start unless every migration of the migrate run it undoes is reversible, so no migrate run is left half undone for want of a `down()`
- [`Conditional`](public-api/writing/conditional.md): a migration that applies to a target only while a condition holds: one that does not is skipped, and the next migrate run asks again
- [`Context`](public-api/writing/context.md): what a migration is told about the one application it performs. for a site target the runner has already switched to that site, so `$wpdb->prefix` and the options are the site's; a migration reads its site from here, never from state its plugin or theme computed while loading for another site

## running from PHP

each copy of the core a plugin or theme bundles registers on a filter, and the newest the site can run loads, as the entry point lists the copies; once it has, code outside the core takes the migrator of the process and asks it where the migrations stand, or checks, runs, rolls back, repairs, hands over and forgets through it; the uninstall file of a plugin that bundles the core drops the tables of the core, and a screen of the migrations outside the core words reasons and asks for the capability of the operator through the entry point

- [`mihratsiia_core_loaded`](public-api/running/mihratsiia-core-loaded.md): fires once the core has booted from the copy the site runs, the newest of the copies the plugins and themes bundle that the site can run: at `after_setup_theme`, or at once where the first copy loads after it. the classes of the core load from then on. where the site can run none of the copies, each prefixed or needing a newer PHP or wordpress, the core does not boot and the action does not fire
- [`mihratsiia_core_copies`](public-api/running/mihratsiia-core-copies.md): filters the copies of the core on the site: the bootstrap of each adds its own, and the newest copy no tool prefixed selects the one that runs at `after_setup_theme`. code outside the core adds none, and takes one off only before the selection: the core runs from a copy the filter holds
- [`Core`](public-api/running/core.md): where a plugin or a theme starts in PHP: it hands out the migrator of the process and the control of its jobs, words the reasons of the core and names the capability of the operator for a screen of the migrations, and drops the tables of the core as a plugin is deleted. the classes of the core load once the core has booted, at `after_setup_theme` (`mihratsiia_core_loaded`): code that runs before calls it from a callback of that action
- [`Migrator`](public-api/running/migrator.md): the runs on the migrations of the extensions, for code outside the core. each run is a job, so the history shows it as asked from PHP by the current user; reading the status records nothing.
- [`Limits`](public-api/running/limits.md): how long work may wait for the lock and how long it may go on: work past its time limit starts nothing further, and what each kind of work stops is its own to tell
- [`StatusRecord`](public-api/running/status-record.md): where the migrations of a window stand, read once, and every refusal, whatever the filter and the window: what is refused is missing from the migrations
- [`MigrationRecord`](public-api/running/migration-record.md): where one migration stands on one target, read once, as the REST API and `wp mihratsiia migration status` show it
- [`Entries\State`](public-api/running/entries-state.md): where one migration stands on one target. a row of the ledger records some of the states; `Pending`, `Outdated` and `Missing` are read from the file beside the row or its absence. a minor version may add a case, so code outside that matches on one keeps a `default` arm
- [`ChecksumState`](public-api/running/checksum-state.md): whether an applied migration still matches its file; no value while no row froze the checksum, and none for an outdated repeatable migration, which `State::Outdated` tells
- [`Report`](public-api/running/report.md): what a run of any kind reports: what it changed and the migrations that failed, what it refused, the conclusion of both, and whether it went through everything it had to
- [`MigrateReport`](public-api/running/migrate-report.md): what a migrate run did: an outcome per migration and target it touched, its refusals, and whether it completed
- [`RollBackReport`](public-api/running/roll-back-report.md): what a rollback did: an outcome per migration and target it undid or failed to undo, and its refusals
- [`RepairReport`](public-api/running/repair-report.md): what a repair changed, and what it refused
- [`ForgottenTarget`](public-api/running/forgotten-target.md): a site or a network that no longer exists, whose rows a repair dropped
- [`HandOverReport`](public-api/running/hand-over-report.md): what a hand-over did with the owner the ledger keeps for an extension id: recorded the code that registers it where none was kept, handed the id over from an owner that is gone, found the id already that code's, or refused, which changes nothing
- [`ForgetReport`](public-api/running/forget-report.md): what a forget did with what the ledger keeps of an extension id: dropped the rows of each of its migrations on the network and on its sites and, where no other network has a row of it, those of the installation and its owner, found nothing to drop, or refused, which changes nothing
- [`UninstallReport`](public-api/running/uninstall-report.md): what an uninstall of the core did: dropped every table of the core, with what the ledger keeps of each extension, or dropped nothing, as the site does not allow it, or as a plugin, must-use plugin or theme whose migrations the ledger keeps is installed and does not leave
- [`Outcome`](public-api/running/outcome.md): one migration on one target in a run: what happened, how long it took, what it logged and, for a failure, why
- [`Result`](public-api/running/result.md): what one migration on one target came to in a run. a minor version may add a case, so code outside that matches on one keeps a `default` arm
- [`Refusal`](public-api/running/refusal.md): something a run would not touch, and why, for the operator to act on: the subject as the code names it, an extension by its id, a migration by its label, a target by its label; the why in no language, worded where it is shown (`Reason`). a refusal that keeps migrations from being applied names the kinds of target it keeps them from
- [`StatusSummaryRecord`](public-api/running/status-summary-record.md): what a process of a site found when it last checked the migrations of the site, those above it left out, read once, as the REST API and WP-CLI tell it beside the site. the counts are as old as `checkTime`, and stay where a later attempt to ask the site failed, which `error` tells; `isStale` tells where they may be out of date
- [`SiteOverviewRecord`](public-api/running/site-overview-record.md): the migrations of a site at a glance, read once: those of the installation, of the network and of the site in counts, as they stand while a process of the site reads them. what the last check of the site found, those above it left out, is its summary (`StatusSummaryRecord`)
- [`NetworkOverviewRecord`](public-api/running/network-overview-record.md): the migrations of the network at a glance, read once: what the last checks of its sites found, in counts of sites and as old as the checks, beside the migrations of the installation and of the network in counts, as they stand while it is read, whichever site registers them
- [`CopyRecord`](public-api/running/copy-record.md): a copy of the core on the site, read once: what the selection made of it and whether it is as new as the tables need, as the REST API and WP-CLI show it
- [`Standing`](public-api/running/standing.md): what the selection made of a copy of the core

## performing, reading and deleting jobs

every run of the migrator is a job of the core, which the history keeps until it is deleted; the migrator starts a job of chosen sites for any process to perform; code outside performs, reads, stops and deletes jobs through the control of the jobs, as the REST API and WP-CLI do, and the migrator tells what the runs of a job came to

- [`JobControl`](public-api/jobs/job-control.md): reads, performs, stops and deletes the jobs of the core, as the REST API and WP-CLI do: a job is the work an operator or code asked of the sites, which the history keeps until it is deleted. code starts a job through the class of the module whose kind it is. a job started alone is performed here, by any process that knows its id: as far as the process may go (`perform()`), or one site at a time (`performStep()`)
- [`StepRecord`](public-api/jobs/step-record.md): what one step of a job came to: the job as the step left it, the site it served and what is to do next
- [`JobRecord`](public-api/jobs/job-record.md): a job as the history keeps it, read once: what it asks of each site, where it stands, what it came to and who started it, as the REST API and WP-CLI show it. a module tells what it keeps of the job through a class of its own, as the ledger tells what the runs of a job came to
- [`JobSiteRecord`](public-api/jobs/job-site-record.md): a site one job reached and what the job came to there, read once, as the REST API and WP-CLI show it
- [`RunCounts`](public-api/jobs/run-counts.md): what runs came to: one run, those of a job on one site of it, or those of a job summed over its sites
- [`Domain\State`](public-api/jobs/domain-state.md): where a job stands; a row records it running, completed or stopped, and abandoned is never recorded but read as the job is read. a minor version may add a case, so code outside that matches on one keeps a `default` arm
- [`JobSiteState`](public-api/jobs/job-site-state.md): where a site stands in a job. a minor version may add a case, so code outside that matches on one keeps a `default` arm
- [`Conclusion`](public-api/jobs/conclusion.md): what a site or a job came to, as one word for the operator: success, a warning to read, or an error to act on
- [`StopCause`](public-api/jobs/stop-cause.md): why a job stopped before the end. a minor version may add a case, so code outside that matches on one keeps a `default` arm
- [`EntryPoint`](public-api/jobs/entry-point.md): where the work came in. a minor version may add a case, so code outside that matches on one keeps a `default` arm
- [`Trigger`](public-api/jobs/trigger.md): what made the core run on its own. a minor version may add a case, so code outside that matches on one keeps a `default` arm
- [`Page`](public-api/jobs/page.md): a window of a list: its items, whether it is the last of the list, and the size of the whole list where it was counted

## reading the sites

code outside reads the sites of the network through the entry point, filtered, sorted and a window at a time, as the REST API and WP-CLI do, and what the last check of each found through the migrator

- [`SiteRecord`](public-api/sites/site-record.md): a site of the network, read once, as the sites list of the REST API and `wp mihratsiia site list` show it; what a module keeps of a site is read from that module by the id of the site

## reading the history

code outside reads the runs of every site, of one site or of one job, and what each migration came to in a run, through the history, as the REST API and WP-CLI do; a run goes with its job

- [`History`](public-api/history/history.md): reads the history of the runs for code outside the core, as the REST API and WP-CLI do: the runs of every site, of one site or of one job, and what each migration came to in a run. a run goes with its job, which `JobControl` deletes
- [`RunRecord`](public-api/history/run-record.md): a run as the history keeps it, read once: what it did to the ledger, where it ran, the job it was a step of, who asked, where it stands and what it came to, as the REST API and WP-CLI show it
- [`OutcomeRecord`](public-api/history/outcome-record.md): what one migration came to in a run, as the history keeps it, read once, as the REST API and WP-CLI show it
- [`RunKind`](public-api/history/run-kind.md): what a run does to the ledger; a read of it is no run
- [`RunState`](public-api/history/run-state.md): a row records a run as running or finished; abandoned is never recorded, it is read from the run's own lock (`Run::seenWithLock()`)

## events and filters

the core fires an action as a run of any kind starts and as it finishes, and for what a migrate run or a rollback does with each migration, with the event as its one argument, and asks a filter whether it migrates a new site as the site is created, and another whether a site checks itself

- [`mihratsiia_migration_checks_site_automatically`](public-api/hooks/mihratsiia-migration-checks-site-automatically.md): filters whether the core checks the site on its own, once its tables are made: as an administrator of the site opens a page of the admin, where the code registers something else than the last check kept, and once an hour by the event `mihratsiia_migration_check_site` of WP-Cron. a check applies nothing
- [`mihratsiia_migration_migrates_new_site`](public-api/hooks/mihratsiia-migration-migrates-new-site.md): filters whether the migrations a new site lacks are applied as the site is created
- [`mihratsiia_migration_run_started`](public-api/hooks/mihratsiia-migration-run-started.md): a run of any kind began, recorded in the history, which tells by its id who asked for it and in what job. a check is no run; a rollback that finds no migrate run to undo and a repair of an empty ledger record none
- [`mihratsiia_migration_started`](public-api/hooks/mihratsiia-migration-started.md): a migration, or the undoing of one, began on its target, its row recorded running or rolling back
- [`mihratsiia_migration_logged`](public-api/hooks/mihratsiia-migration-logged.md): a line a migration logged while it ran on its target, up or down
- [`mihratsiia_migration_applied`](public-api/hooks/mihratsiia-migration-applied.md): a migration applied whole on its target, its row recorded applied
- [`mihratsiia_migration_skipped`](public-api/hooks/mihratsiia-migration-skipped.md): a `Conditional` migration that does not apply on its target now: the migrate run keeps the skip in its history and no row for the migration, so the next migrate run asks it again
- [`mihratsiia_migration_paused`](public-api/hooks/mihratsiia-migration-paused.md): a `Batched` migration the time limit stopped between its steps, its row recorded paused at its cursor; the next migrate run resumes it
- [`mihratsiia_migration_failed`](public-api/hooks/mihratsiia-migration-failed.md): a migration, or the undoing of one, threw on its target, its row recorded failed
- [`mihratsiia_migration_rolled_back`](public-api/hooks/mihratsiia-migration-rolled-back.md): a migration undone on its target, its row removed
- [`mihratsiia_migration_run_finished`](public-api/hooks/mihratsiia-migration-run-finished.md): a run of any kind went to its end, recorded finished in the history, whatever it refused and whichever migrations failed in it, as its report tells: `MigrateReport`, `RollBackReport`, `RepairReport`, `HandOverReport` or `ForgetReport` by the kind. a run that a failure of the tables or of a listener cut short publishes none
- [`RunStarted`](public-api/hooks/run-started.md): a run of any kind began, recorded in the history, which tells by its id who asked for it and in what job. a check is no run; a rollback that finds no migrate run to undo and a repair of an empty ledger record none
- [`MigrationStarted`](public-api/hooks/migration-started.md): a migration, or the undoing of one, began on its target, its row recorded running or rolling back
- [`MigrationLogged`](public-api/hooks/migration-logged.md): a line a migration logged while it ran on its target, up or down
- [`MigrationApplied`](public-api/hooks/migration-applied.md): a migration applied whole on its target, its row recorded applied
- [`MigrationSkipped`](public-api/hooks/migration-skipped.md): a `Conditional` migration that does not apply on its target now: the migrate run keeps the skip in its history and no row for the migration, so the next migrate run asks it again
- [`MigrationPaused`](public-api/hooks/migration-paused.md): a `Batched` migration the time limit stopped between its steps, its row recorded paused at its cursor; the next migrate run resumes it
- [`MigrationFailed`](public-api/hooks/migration-failed.md): a migration, or the undoing of one, threw on its target, its row recorded failed
- [`MigrationRolledBack`](public-api/hooks/migration-rolled-back.md): a migration undone on its target, its row removed
- [`RunFinished`](public-api/hooks/run-finished.md): a run of any kind went to its end, recorded finished in the history, whatever it refused and whichever migrations failed in it, as its report tells: `MigrateReport`, `RollBackReport`, `RepairReport`, `HandOverReport` or `ForgetReport` by the kind. a run that a failure of the tables or of a listener cut short publishes none
- [`Direction`](public-api/hooks/direction.md): which way a migration runs on a target

## values

what the classes above hand on: the ids, the names, the targets, and the reasons, which tell why in no language

- [`MigrationId`](public-api/values/migration-id.md): a migration among those of every extension: a name is unique within its extension alone
- [`MigrationName`](public-api/values/migration-name.md): the name of a migration, the file name without `.php`, unique within its extension. a versioned one starts with its date, so name order is the order of authoring; a repeatable one starts with `REPEATABLE_PREFIX`
- [`MigrationCategory`](public-api/values/migration-category.md): how often a migration applies to a target, decided by its name (`MigrationName`): a versioned one once, a repeatable one again whenever its file changes. a repeatable one holds a definition, roles, options, a view, reference data, written so that applying it again is safe. a minor version may add a case, so code outside that matches on one keeps a `default` arm
- [`ExtensionId`](public-api/values/extension-id.md): the id an extension registers under
- [`Owner`](public-api/values/owner.md): the plugin, must-use plugin or theme an extension belongs to, by the location wordpress itself keeps it under: a plugin's basename, as `plugin_basename()` gives it from the directory of plugins or of must-use plugins; the path of a must-use plugin's file below the directory of must-use plugins; a theme's directory name. never an absolute path, which moving a site changes
- [`OwnerKind`](public-api/values/owner-kind.md): what an extension belongs to: the kind of code that registers it, as wordpress loads it. a minor version may add a case, so code outside that matches on one keeps a `default` arm
- [`Target`](public-api/values/target.md): what one application of a migration changes: the installation as a whole, one network, or one site
- [`TargetKind`](public-api/values/target-kind.md): what a migration changes, decided by the directory its file sits in, from the widest to the narrowest. a single site is the one site of one network, which is the whole installation. a minor version may add a case, so code outside that matches on one keeps a `default` arm
- [`NetworkId`](public-api/values/network-id.md): the id wordpress gives a network of sites. an installation holds one network, or several, each with its own sites, options and administrators; a single site counts as the one site of the network 1
- [`SiteId`](public-api/values/site-id.md): the `blog_id` wordpress gives a site
- [`RunId`](public-api/values/run-id.md): the number of a run of any kind, which the rows of the ledger it wrote name
- [`Checksum`](public-api/values/checksum.md): the checksum of the contents of a migration file
- [`Reason`](public-api/values/reason.md): why something was refused, not reached or stopped, in no language: a code the class that tells it owns, qualified by the namespace of its owner (`QualifiedName`), and the values its words take. the words are chosen where it is shown, in the language of whoever reads it, so a reason kept in a table reads in the language of each later reader. the codes are an open set: a minor version may add one, so code outside that reads a code keeps a branch for a code it does not know

## exceptions

what the migrator and the registry throw, by the classes code outside catches, and the failed query that fails a migration, which `MigrationFailed` hands its listeners; those the core explains tell why as a reason as well

- [`Explained`](public-api/exceptions/explained.md): a failure the core tells the operator why of, in no language (`Reason`): its message is the reason in one line, its code and its values, for a log and for the code that catches it. it is a throwable, so a contract that serves the work of any kind declares the failures that work explains as this, without naming their classes. the core alone implements it: code outside catches it and reads its reason, and implements none, so a minor version may add a method to it
- [`InvalidExtensionException`](public-api/exceptions/invalid-extension-exception.md): an extension refused: registered wrongly by its plugin or theme, with a directory or a baseline that cannot be read, under an id the ledger keeps for another plugin, must-use plugin or theme, or asked for by an id no extension of this process is registered under. it tells why in no language as well (`Explained`)
- [`InvalidMigrationFileException`](public-api/exceptions/invalid-migration-file-exception.md): a migration file that cannot take part in a migrate run: misnamed, named twice, unreadable, or returning what this runner refuses to apply. it tells why in no language as well (`Explained`)
- [`DatabaseException`](public-api/exceptions/database-exception.md): the tables of the core failed a read or a write. the run ends there: every step after it would rest on a record that may be wrong
- [`ListenerFailedException`](public-api/exceptions/listener-failed-exception.md): a listener of an action the core fires threw. the work ends there, and the failure is never recorded as what the work came to: the listener is code outside the core. a listener of an event fails after what the event announced was written
- [`QueryFailedException`](public-api/exceptions/query-failed-exception.md): a query a migration sent failed, and no later query of that call into it that may change data ran: the migration failed, whatever it answered. what the call threw after the failure follows from it, and is the previous of this one
- [`LockHeldException`](public-api/exceptions/lock-held-exception.md): another process holds the lock: a conflict, not a failure; the same call succeeds once that process lets go
- [`LockUnavailableException`](public-api/exceptions/lock-unavailable-exception.md): the lock could be neither taken nor asked about: a failure of the server, not a conflict with another process
- [`SiteNotServedException`](public-api/exceptions/site-not-served-exception.md): a job of one site ended without serving it: no process of the site served it, the job stopped first, or the site is gone. the reason is the one of the site or of the job, one of those below where neither has one, or `UnreachedException::SITE_NOT_FOUND` for a site the network has not
- [`UnreachedException`](public-api/exceptions/unreached-exception.md): no process of a site served a call: none could be reached, the one reached serves another network, or it answered with nothing the core reads. a process that was reached and failed is told by what it threw (`Processes`)
- [`ParametersTooLargeException`](public-api/exceptions/parameters-too-large-exception.md): what a job was asked takes more than a job keeps of it: too many sites named, or too much of what its kind takes
- [`Domain\NotFoundException`](public-api/exceptions/domain-not-found-exception.md): no job has the id: none had it, or it was deleted
- [`PerformedElsewhereException`](public-api/exceptions/performed-elsewhere-exception.md): another process performs the job, or a step of it is under way in one, so this process neither steps the job nor performs it meanwhile
- [`DeletionRefusedException`](public-api/exceptions/deletion-refused-exception.md): a deletion of jobs refused, so none of them went, with every reason that keeps one of them: no job of an id, a job a step of which may still be under way, or what a module keeps of a job; each reason names its job by `job`
- [`Runs\NotFoundException`](public-api/exceptions/runs-not-found-exception.md): no run has the id: none had it, or it went with its job
