# creel
An open-source, self-hosted fishing journal for WordPress. Log catches and fishing sessions, keep a catalog of your gear, and map your fishing history on your own website.

## Installing

Install creel from `creel.zip` on its [latest release](https://github.com/bennyp3333/creel/releases/latest). A copy of this repository lacks the built JavaScript and won't work as it is. creel needs WordPress 7.0+, PHP 8.2+ and a block theme. PHP's `exif` extension lets creel read when and where photos were taken; without it, photos are still stripped of their metadata, but their dates and positions aren't read.

## Development

You need PHP 8.2+, Composer and Node 24. Then:

```sh
composer install && npm install
npm run build              # or npm start to rebuild while editing
composer test && npm test  # PHP and JavaScript unit tests
composer lint && npm run lint
```

The integration tests use WordPress's own test suite and an empty database that they wipe on every run: set them up with `bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]`, then run `composer test:integration`. GitHub Actions runs every check, the integration tests on three server set-ups and the release zip build on every push.
