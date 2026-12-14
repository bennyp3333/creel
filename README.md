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

creel's species list (`data/species-list.json`, the world's fish offered as suggestions when an angler picks a species) is built by a script, never on a site. The maintainer runs it about once a year with `npm run species-list` (add `-- --all` to list every change), reads the report of what changed and the diff, and commits the file. It downloads ITIS's database (about 215 MB) and asks Wikidata's query service, which can take half an hour.

The integration tests use WordPress's own test suite and an empty database that they wipe on every run: set them up with `bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]`, then run `composer test:integration`. GitHub Actions runs every check, the integration tests on three server set-ups and the release zip build on every push.

## Credits

creel's species list is built from the Integrated Taxonomic Information System (ITIS) on-line database, www.itis.gov, CC0, https://doi.org/10.5066/F7KH0KBK, as its data stood on the date given as `sources.itis` in `data/species-list.json`. Wikidata (CC0, https://www.wikidata.org) adds the fish and English names ITIS lacks, and the fame score: how many Wikipedia languages have an article on each fish.
