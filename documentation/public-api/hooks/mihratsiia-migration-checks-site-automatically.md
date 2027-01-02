# `mihratsiia_migration_checks_site_automatically`

filter

filters whether the core checks the site on its own, as an administrator of the site opens a page of the admin: where its plugins or its theme changed or were updated since the last check, or its code registers something else than that check kept. the check applies nothing, and a site checks itself only once the tables of the core are made

## parameters

- `$checksSite`, `bool`: false leaves every check to an operator. it does not stop the migrations the site applies automatically
