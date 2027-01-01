# `mihratsiia_migration_checks_site_automatically`

filter

filters whether the core checks the site on its own: once an hour by the WP-Cron event `mihratsiia_migration_check_site`, soon after its plugins or its theme changed or were updated, and as an administrator of the site opens a page of the admin, where the code registers something else than the last check kept. the event applies the migrations of the extensions that migrate automatically (`Extension::withAutomaticMigration()`), and those alone; the check of a page applies nothing. without such an extension a site checks itself only once the tables of the core are made

## parameters

- `$checksSite`, `bool`: false leaves the site to the checks and the migrate runs an operator starts
