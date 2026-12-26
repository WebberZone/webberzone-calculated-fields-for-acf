# WebberZone Calculated Fields for ACF

_Plugin page:_ [WebberZone Calculated Fields for ACF](https://webberzone.github.io/webberzone-calculated-fields-for-acf/)

Calculated fields for Advanced Custom Fields. See [readme.txt](readme.txt) for features and switching from Calculated Fields for ACF, and [docs/formulas.md](docs/formulas.md) for every function.

## The Calculated Fields screen

ACF > Calculated Fields has the function reference, a formula tester and a read-only "Check my site".

## Development

```bash
composer install
composer test        # phpcs, PHP compatibility, phpstan
composer phpunit     # engine tests, no WordPress needed
composer test:js     # the same fixtures against the browser engine
composer zip         # GitHub release zip
composer zip:wporg   # wordpress.org zip, without the updater
```

Add engine cases to `tests/cases.txt`, then run `php tests/build-fixtures.php` and `php tests/build-docs.php`.
