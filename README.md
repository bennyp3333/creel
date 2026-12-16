# creel
An open-source, self-hosted fishing journal for WordPress. Log catches and fishing sessions, keep a catalog of your gear, and map your fishing history on your own website.

## Installing

There are two ways: the install script sets up a machine of its own for creel, or you add creel to a WordPress site you already run.

### On a machine of its own, with the install script

The script turns a fresh machine into a WordPress site running creel. It works on Debian 13 or 12, on amd64 or arm64: a Proxmox LXC, a virtual machine, a mini PC. 64-bit Raspberry Pi OS built on either (the current one or Legacy) should work too, but it isn't tested. The script refuses other systems.

For hardware, give an LXC or virtual machine 2 vCPU, 2 GB of memory and 32 GB of disk or more, as photos and videos fill it. A Raspberry Pi 5 with 4 GB runs it well, from an SSD rather than a memory card. The script warns, but goes on, below 2 GB of memory or 10 GB of free disk.

Clone the tag of the [release](https://github.com/bennyp3333/creel/releases) you want, then run the script as root:

```sh
apt install git        # if the machine doesn't have it
git clone --depth 1 --branch <tag> https://github.com/bennyp3333/creel.git
bash creel/install/install.sh
```

It asks its questions first: the site's address, its title, your admin username and email, and your time zone. Each has a default. Then it shows a summary and asks once whether to go ahead, and the rest needs nothing from you. At the end it shows the admin password. That's the only time it's shown, and it's also saved in `/root/creel-credentials.txt`, which only root can read.

Visitors reach the site on your home network only, over plain HTTP at the machine's address. Passwords cross your network unencrypted, so anyone on it could read them.

The script installs Debian's own nginx, PHP, MariaDB and ffmpeg, then the latest WordPress, then the creel release for the checked-out tag, which it checks against the digest GitHub publishes. WordPress lives in `/srv/creel/wordpress`. Your answers are saved in `/etc/creel/install.conf`, and every run is logged in `/var/log/creel-install.log`. Run `wp` as root to use WP-CLI on the site, such as `wp plugin list`.

Running the script again is safe. It shows your saved answers, asks whether to go ahead, then checks and repairs the install. It never replaces creel with an older version. Its options:

- `--url <address>` moves the site to a new address, rewriting the addresses stored in it.
- `--yes` doesn't ask anything: it takes the saved answers, or each question's default.
- `--force` goes on with a system the script doesn't support, or one that already has a web server, a WordPress site or databases the script didn't make. Otherwise it stops rather than risk breaking them.
- `--zip <file>` installs creel from a `creel.zip` rather than its release, for testing.

### On a WordPress site you already run

Install creel from `creel.zip` on its [latest release](https://github.com/bennyp3333/creel/releases/latest). A copy of this repository lacks the built JavaScript and won't work as it is. creel needs WordPress 7.0+, PHP 8.2+ and a block theme. PHP's `exif` extension lets creel read when and where photos were taken; without it, photos are still stripped of their metadata, but their dates and positions aren't read.

Check that your server gives creel what the install script would:

- **ffmpeg with libx264,** on PHP's path or named by a `CREEL_FFMPEG` constant in `wp-config.php`. Without it, creel refuses every video upload, so that no video's position can leak.
- **Imagick** (PHP's `imagick` extension, reading HEIC), to convert iPhone photos. Without it, creel refuses HEIC photos.
- **128 MB uploads:** PHP's `upload_max_filesize` and `post_max_size` of 128M, and as much in the web server (nginx's `client_max_body_size 128m`). A proxy in front must let at least 16 MB through, the size of the pieces creel's uploader sends.
- **A private temporary folder on disk,** for PHP's `upload_tmp_dir` and WordPress's `WP_TEMP_DIR`, readable by the web server's user alone. Uploads wait there, and on some systems `/tmp` is kept in memory.
- **A timer for scheduled jobs:** `define( 'DISABLE_WP_CRON', true );` in `wp-config.php`, and a cron job or systemd timer running `wp cron event run --due-now` every minute as the web server's user. creel makes videos' web versions in scheduled jobs, which never run inside a page load, and which a quiet site would otherwise run hours late.
- **`wp-content/uploads/creel-originals/` never served.** It holds videos as they were uploaded, with where they were filmed (nginx: `location ^~ /wp-content/uploads/creel-originals/ { deny all; }`).

### Updating

creel updates like any plugin, from its GitHub releases. WordPress checks for a new release twice a day (Dashboard › Updates › Check again checks at once) and shows it on Plugins and Dashboard › Updates. Pre-releases are never offered. Before updating, open "View details" to read the release notes, which link to the release on GitHub: if they say **Back up first**, the release changes how your journal is stored, so back up your site before updating. After an update, creel upgrades its stored data by itself, with a notice showing its progress.

Automatic updates are off unless you turn them on: "Enable auto-updates" on the Plugins screen, as for any plugin. A copy of creel that's a git clone is never offered updates: update it with git.

### Comments and likes

Visitors comment on catches, fishing sessions and posts with WordPress's own comments. Settings › Discussion decides who may comment and which comments wait for your approval, and Comments in wp-admin is where you approve them. creel adds no spam filter of its own, so install an anti-spam plugin, such as [Antispam Bee](https://wordpress.org/plugins/antispam-bee/) or [Akismet Anti-spam](https://wordpress.org/plugins/akismet/), before you take comments. Unticking "Allow people to submit comments on new posts" there closes comments on new catches and sessions too. The Comments block that ends the catch and session layouts shows comments and their form: remove it in the Site Editor to show none.

The Like button needs no sign-in. Each browser remembers what it liked, and creel stores only each count, never who liked. To stop one address flooding the counts, a server of your own can limit how often it may send `POST` and `DELETE` to `/wp-json/creel/v1/likes/` (nginx's `limit_req`).

## Development

You need PHP 8.2+, Composer and Node 24. Then:

```sh
composer install && npm install
npm run build              # or npm start to rebuild while editing
composer test && npm test  # PHP and JavaScript unit tests
composer lint && npm run lint
```

creel's species list (`data/species-list.json`, the world's fish offered as suggestions when an angler picks a species) is built by a script, never on a site. The maintainer runs it about once a year with `npm run species-list` (add `-- --all` to list every change), reads the report of what changed and the diff, and commits the file. It downloads ITIS's database (about 215 MB) and asks Wikidata's query service, which can take half an hour.

The integration tests use WordPress's own test suite and an empty database that they wipe on every run: set them up with `bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]`, then run `composer test:integration`. GitHub Actions runs every check, the integration tests on three server set-ups and the release zip build on every push. It also runs the install script unattended on throwaway Debian 12 and 13 containers, amd64 and arm64, with `bin/check-install.sh <12|13> <creel.zip>`, which needs Docker.

To release, run **Actions › Release** on `main` with the new version, such as `0.3.0`. It sets the version in `creel.php`, `readme.txt` and `package.json`, tags it `v0.3.0` and runs every check on the tag. Once they pass, it moves `main` to the tagged commit and makes a draft release with `creel.zip` and GitHub's generated notes. Edit the notes (with **Back up first** if the release adds an upgrade step), then publish the draft. A minor or major release (one ending in `.0`) also opens a "Release v0.3.0" checklist issue for the checks done by hand. If a check fails, `main` is left as it was: re-run the failed jobs, or delete the tag (`git push origin :refs/tags/v0.3.0`) and release again once it's fixed.

## Credits

creel's species list is built from the Integrated Taxonomic Information System (ITIS) on-line database, www.itis.gov, CC0, https://doi.org/10.5066/F7KH0KBK, as its data stood on the date given as `sources.itis` in `data/species-list.json`. Wikidata (CC0, https://www.wikidata.org) adds the fish and English names ITIS lacks, and the fame score: how many Wikipedia languages have an article on each fish.
