# creel
An open-source, self-hosted fishing journal for WordPress. Log catches and fishing sessions, keep a catalog of your gear, and map your fishing history on your own website.

[![CI](https://github.com/bennyp3333/creel/actions/workflows/ci.yml/badge.svg?branch=main&event=push)](https://github.com/bennyp3333/creel/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/bennyp3333/creel)](https://github.com/bennyp3333/creel/releases/latest)
[![Licence: GPL-2.0-or-later](https://img.shields.io/badge/licence-GPL--2.0--or--later-blue)](LICENSE)
[![WordPress 7.0+](https://img.shields.io/badge/WordPress-7.0%2B-21759B?logo=wordpress&logoColor=white)](readme.txt)
[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](readme.txt)
[![GitHub stars](https://img.shields.io/github/stars/bennyp3333/creel?style=flat&logo=github)](https://github.com/bennyp3333/creel/stargazers)

<!-- The WordPress and PHP badges are fixed text: change them with readme.txt's "Requires at least" and "Requires PHP". -->

<!-- Screenshot slots: each shows nothing until filled. To fill one, add its file to docs/screenshots/, then delete the slot's first line and its last. docs/screenshots/README.md lists the shots. -->

<!-- Shot 1, the big shot: a catch's page on a computer, in two columns, with a personal best, conditions and gear.
<img src="docs/screenshots/catch-page.jpg" width="800" alt="A catch's page on a computer. On the left, its photos, notes and a map; on the right, the fish's title, its facts with a personal-best ribbon, the conditions, the gear used and its fishing session.">
-->

<!-- Shot 2: a fishing session's page with a long story, photos placed in it, on a computer.
<img src="docs/screenshots/session-page.jpg" width="800" alt="A fishing session's page on a computer. On the left, its date and details and a long story with photos in it; on the right, a map, the conditions and the session's catches.">
-->

<!-- Shot 3: the Map page on a computer, with one map square's popup open.
<img src="docs/screenshots/map-page.jpg" width="800" alt="The Map page: shaded squares where catches were made, filters over the map, and one square's popup listing its catches.">
-->

<!-- Shot 4: a catch's page and the Stats page on a phone, side by side.
<p>
  <img src="docs/screenshots/phone-catch.jpg" width="260" alt="A catch's page on a phone, in one column.">
  <img src="docs/screenshots/phone-stats.png" width="260" alt="The Stats page on a phone: the season's totals, graphs of catches by month and by moon phase, and each species with its best fish.">
</p>
-->

<!-- Shot 5: photo import in wp-admin (Catches › Import photos), a batch of photos becoming catches.
<img src="docs/screenshots/photo-import.png" width="800" alt="Importing photos in wp-admin: each photo becomes a catch, with its date, time and place read from the photo and a location suggested.">
-->

<!-- Shot 6: the catch editor in wp-admin, a catch's species, size, conditions and gear filled in.
<img src="docs/screenshots/catch-editor.png" width="800" alt="The catch editor in wp-admin: the species, the size with its estimate, kept or released, the conditions and the gear used.">
-->

<!-- The gallery's start: with the gallery's first shot, delete this line and this slot's last.
<details>
<summary>More screenshots</summary>
<br>
-->

<!-- Shot 7: Journal home on a computer, with menu icons.
<img src="docs/screenshots/journal-home.jpg" width="400" alt="Journal home: a photo behind the site's title, featured catches, the latest fishing sessions and links to the journal's pages.">
-->
<!-- Shot 8: the Catches page on a computer, filters set and sorted by Biggest.
<img src="docs/screenshots/catches-page.jpg" width="400" alt="The Catches page: catches as photo cards, with filters by species, year and time of day.">
-->
<!-- Shot 9: the Catches page as List rows on a phone, filtered to one species.
<img src="docs/screenshots/phone-catches-list.jpg" width="200" alt="The Catches page on a phone, as a list of one species' catches.">
-->
<!-- Shot 10: the Gear page on a computer, with catch counts, an affiliate link and the disclosure.
<img src="docs/screenshots/gear-page.jpg" width="400" alt="The Gear page: combos with their parts, baits and terminal tackle, each with how many fish it caught.">
-->
<!-- Shot 11: a species' page on a computer.
<img src="docs/screenshots/species-page.jpg" width="400" alt="A species' page: its details, a map and its catches.">
-->
<!-- Shot 12: a fishing session's page without a long story, on a computer.
<img src="docs/screenshots/session-page-short.jpg" width="400" alt="A fishing session's page with short notes: its details and catches on the left, the conditions and a map on the right.">
-->
<!-- Shot 13: the Sessions page on a computer.
<img src="docs/screenshots/sessions-page.jpg" width="400" alt="The Sessions page: a card for each fishing session, with its cover, date, location and catches.">
-->
<!-- Shot 14: the photo viewer on a phone, opened from a catch's page.
<img src="docs/screenshots/phone-photo-viewer.jpg" width="200" alt="The photo viewer on a phone: a catch's photo filling the screen, with its count.">
-->
<!-- Shot 15: a post on a computer, a season recap with a Catch list, a Map and a Gear card.
<img src="docs/screenshots/post.jpg" width="400" alt="A post: a season recap with a list of catches, a map and a gear card in it.">
-->
<!-- Shot 16: Finish catches in wp-admin (Catches › Finish catches).
<img src="docs/screenshots/finish-catches.png" width="400" alt="Finish catches in wp-admin: unpublished catches waiting to be filled in, with Publish all ready.">
-->
<!-- Shot 17: the session editor in wp-admin, a photo placed in the story from Add Media.
<img src="docs/screenshots/session-editor.png" width="400" alt="The session editor in wp-admin: the story being written, with a catch's photo placed in it.">
-->
<!-- Shot 18: the gear editor in wp-admin, a combo with shop links.
<img src="docs/screenshots/gear-editor.png" width="400" alt="The gear editor in wp-admin: a combo's rod, reel and line, and its shop links.">
-->
<!-- Shot 19: Settings › creel's Privacy and Maps sections, with the map preview.
<img src="docs/screenshots/settings-privacy-maps.png" width="400" alt="creel's settings for privacy and maps: the default privacy level, the exact period and the map's look, with a preview.">
-->
<!-- Shot 20: Settings › creel's Look section.
<img src="docs/screenshots/settings-look.png" width="400" alt="creel's settings for its look: the icon style, the icon colour and the ribbon colour.">
-->
<!-- Shot 21: the private map in wp-admin (Catches › Private map), made-up positions only.
<img src="docs/screenshots/private-map.jpg" width="400" alt="The private map in wp-admin: every catch at its place, near ones merged into numbered bubbles.">
-->
<!-- Shot 22: Catches › Locations, the list and a location's Gauge.
<img src="docs/screenshots/locations.png" width="400" alt="Locations in wp-admin: the list with each location's privacy level, and a location with its river gauge picked.">
-->
<!-- Shot 23: Catches › Species, with Add species and Merge into.
<img src="docs/screenshots/species-screen.png" width="400" alt="Species in wp-admin: adding a species, merging one into another and its other names.">
-->
<!-- Shot 24: the Catch list block's sidebar in the Site Editor.
<img src="docs/screenshots/site-editor-block.png" width="400" alt="The Catch list block in the Site Editor, with its settings: which catches it shows, its layout and its card style.">
-->

<!-- The gallery's end: with the gallery's first shot, delete this line and this slot's last.
</details>
-->

## Installing

There are three ways, from the least to set up to the most: install creel on a site a hosting provider runs, set up a machine of its own for creel with the install script, or add creel to a server you run yourself.

### On a site a hosting provider runs

Choose a site with WordPress 7.0 or newer, PHP 8.3 or newer and a block theme. creel still runs on PHP 8.2, but PHP's security fixes for 8.2 end on 31 December 2026.

Install creel from `creel.zip` on its [latest release](https://github.com/bennyp3333/creel/releases/latest): in wp-admin, Plugins › Add New Plugin › Upload Plugin. A copy of this repository lacks the built JavaScript and won't work as it is. Then open Tools › Site Health, where creel's tests, HEIC photos and Videos, say whether this host takes iPhone HEIC photos and how it takes videos.

**iPhone photos.** Where Site Health says "HEIC photos: off", the host can't convert the HEIC photos iPhones take, and creel refuses them. Set your iPhone's Camera › Formats to Most Compatible, in its Settings app, so it takes JPEG photos instead.

**Videos.** Hosts rarely offer ffmpeg, so creel removes where each clip was filmed itself and plays it as uploaded. Keep clips short: an iPhone minute is about 65 MB, and GoPro and drone clips pass the size limit in seconds. Most Compatible also records iPhone clips every browser plays. Site Health's Videos test says how this site takes them.

**Scheduled jobs** need nothing set up: WordPress runs them when someone visits the site, you in wp-admin included. On a quiet site, a cron job in your host's panel loading `https://<your site>/wp-cron.php`, at its shortest interval, makes them more punctual.

### On a machine of its own, with the install script

The script turns a fresh machine into a WordPress site running creel. It works on Debian 13 or 12, on amd64 or arm64: a Proxmox LXC, a virtual machine, a mini PC. 64-bit Raspberry Pi OS built on either (the current one or Legacy) should work too, but it isn't tested. The script refuses other systems.

For hardware, give an LXC or virtual machine 2 vCPU, 2 GB of memory and 32 GB of disk or more, as photos and videos fill it. A Raspberry Pi 5 with 4 GB runs it well, from an SSD rather than a memory card. The script warns, but goes on, below 2 GB of memory or 10 GB of free disk.

Clone the tag of the [release](https://github.com/bennyp3333/creel/releases) you want, then run the script as root:

```sh
apt install git        # if the machine doesn't have it
git clone --depth 1 --branch <tag> https://github.com/bennyp3333/creel.git
bash creel/install/install.sh
```

It asks its questions first: the site's address, how visitors reach it, its title, your admin username and email, your time zone, whether to install an email plugin, and how the machine updates itself. Each has a default. Then it shows a summary and asks once whether to go ahead, and the rest needs nothing from you. At the end it shows the admin password. That's the only time it's shown, and it's also saved in `/root/creel-credentials.txt`, which only root can read.

The script installs Debian's own nginx, PHP, MariaDB, ffmpeg, fail2ban and unattended-upgrades (and certbot, at a domain), then the latest WordPress, then the creel release for the checked-out tag, which it checks against the digest GitHub publishes. WordPress lives in `/srv/creel/wordpress`. Your answers are saved in `/etc/creel/install.conf`, and every run is logged in `/var/log/creel-install.log`. Run `wp` as root to use WP-CLI on the site, such as `wp plugin list`.

Running the script again is safe. It shows your saved answers, asks whether to go ahead, then checks and repairs the install. It never replaces creel with an older version. To change an answer, such as how visitors reach the site, edit it in `/etc/creel/install.conf`, then run the script again. Its options:

- `--url <address>` moves the site to a new address, rewriting the addresses stored in it.
- `--yes` doesn't ask anything: it takes the saved answers, or each question's default.
- `--force` goes on with a system the script doesn't support, or one that already has a web server, a WordPress site or databases the script didn't make. Otherwise it stops rather than risk breaking them.
- `--zip <file>` installs creel from a `creel.zip` rather than its release, for testing.

#### How visitors reach the site

The script asks how visitors reach the site, and sets up nginx to match:

- **`proxy`:** through a proxy or tunnel on another machine, which holds the site's certificate, such as a [Cloudflare Tunnel](#behind-a-cloudflare-tunnel) or a proxy of your own. Give the address visitors use, such as `https://journal.example.com`, and the IP address of each machine the proxy or tunnel runs on. Only requests from those machines may say who the visitor is and that they used HTTPS.
- **`domain`:** at a domain name pointed at this machine, such as `https://journal.example.com`. certbot gets a certificate from Let's Encrypt and renews it, giving Let's Encrypt your admin email unless you give another. The domain must point at your home's public address, and your router must forward ports 80 and 443 to this machine. Visitors who come over plain HTTP are sent on to HTTPS.
- **`home`:** on your home network only, over plain HTTP at the machine's address. Passwords, yours included, cross your network unencrypted, so anyone on it could read them.

#### Behind a Cloudflare Tunnel

A Cloudflare Tunnel needs a domain on Cloudflare, but no open ports on your router. Its connector, `cloudflared`, runs on another machine on your network, such as a small LXC of its own:

1. In Cloudflare's Zero Trust dashboard, create a tunnel (under Networks › Tunnels), and install its connector on that machine as the dashboard shows.
2. Give the tunnel a public hostname, such as `journal.example.com`, whose service is `HTTP` at the creel machine's address, such as `192.168.1.20:80`.
3. Run the install script with the site address `https://journal.example.com`. Choose `proxy`, and give the connector machine's IP address.

Know Cloudflare's catches before you choose it:

- **It decrypts everything** that passes through it, your password, photos and videos included. Upload over your home network where you can: a local DNS entry can point the domain at a proxy on your network that holds its own certificate (give the script that proxy's address too).
- **Its free plan caps a request at 100 MB.** creel's uploader sends photos and videos in 16 MB pieces, so they fit, but WordPress's own uploads, such as a theme's zip, fail over 100 MB.
- **Its terms on video:** Cloudflare asks that video and other large files go through its paid services, such as Stream, rather than its free network. Read its terms before you post many videos.

#### Behind a proxy of your own

Check that the proxy:

- reaches the creel machine over plain HTTP, on port 80;
- passes on the `Host` header (the site's domain), `X-Forwarded-Proto` (`https`) and `X-Forwarded-For` (the visitor's address);
- lets requests of 128 MB through, or 16 MB at least, the size of the pieces creel's uploader sends;
- runs at one of the IP addresses you gave the script.

#### Security

The script hardens the site:

- The editors for themes' and plugins' code are off in wp-admin (`DISALLOW_FILE_EDIT`).
- nginx lets each visitor try to sign in a few times in a row, then once every 10 seconds. A visitor turned away 10 times within 10 minutes is blocked by fail2ban for an hour, and sees "Forbidden" on every page. As nginx enforces the block, it works behind a proxy, and never blocks the proxy itself. To lift every block, run `fail2ban-client unban --all` as root.
- Each visitor can like or unlike about 30 times a minute.
- `xmlrpc.php` is blocked, and nginx never serves hidden files, such as `.git` and `.env`, or PHP files among the uploads.

fail2ban guards the site's sign-in alone: Debian's own jail for SSH is off. The script doesn't set up a firewall either. If you add ufw, allow SSH before turning it on, or you'll shut yourself out, then the web ports. fail2ban's blocks are in nginx, so ufw doesn't touch them.

```sh
ufw allow OpenSSH
ufw allow 80/tcp
ufw allow 443/tcp      # at a domain
ufw enable
```

#### Email

The script asks whether to install the [FluentSMTP](https://wordpress.org/plugins/fluent-smtp/) plugin (the default is yes). Set it up in wp-admin (Settings › FluentSMTP) with an email service, so that the site can send email, such as password resets and comment notices: the machine has no mail server of its own.

#### Automatic updates

The script asks how the machine updates itself:

- **`security`** (the default): Debian's security updates, through unattended-upgrades, and WordPress's minor releases.
- **`everything`:** Debian's point releases too, Raspberry Pi OS's own packages (its kernel and firmware), every WordPress release and every theme's updates, a theme installed later included. The machine restarts at 04:00 when an update needs it.
- **`off`:** none.

creel itself is always updated by hand (see [Updating](#updating)): the script never turns on its auto-update. Each run sets the updates up again from your answer. Other plugins' auto-updates, and themes' unless you chose `everything`, are yours to turn on in wp-admin.

#### Backups, moving and restoring

Every night at 03:00, the database is dumped, compressed, into `/srv/creel/backups`, which only root can read. The newest 14 dumps are kept. A dump holds the journal's text and settings. Photos and videos are files, in `/srv/creel/wordpress/wp-content/uploads`.

Both stay on the machine, so copy them to another one, such as with rsync from that machine, or back up the whole LXC or virtual machine:

```sh
rsync -a root@creel-machine:/srv/creel/backups/ creel-backups/
rsync -a root@creel-machine:/srv/creel/wordpress/wp-content/ creel-wp-content/
```

**Before updating** creel, WordPress or the machine, take a dump at once:

```sh
systemctl start creel-backup
```

**To restore a dump** onto the site, such as after an update that went wrong:

```sh
zcat /srv/creel/backups/creel-<date>.sql.gz | mariadb creel
```

Then, if creel was updated, reinstall the release you had: `wp plugin install https://github.com/bennyp3333/creel/releases/download/<tag>/creel.zip --force`.

**To move the whole site** to a new machine, or restore it onto one:

1. On the old machine, take a dump: `systemctl start creel-backup`.
2. Run the install script on the new machine.
3. Copy the dump and `/srv/creel/wordpress/wp-content/` from the old machine to the new one, then on the new one:

   ```sh
   zcat creel-<date>.sql.gz | mariadb creel
   rsync -a creel-wp-content/ /srv/creel/wordpress/wp-content/
   chown -R www-data:www-data /srv/creel/wordpress/wp-content
   bash creel/install/install.sh
   ```

   The script moves the addresses stored in the site to the new machine's, if they differ, and makes sure creel is no older than the release you cloned. Sign in with your old site's password: the dump holds your old admin.

### On a server you run yourself, without the script

Install creel from `creel.zip` on its [latest release](https://github.com/bennyp3333/creel/releases/latest). A copy of this repository lacks the built JavaScript and won't work as it is. creel needs WordPress 7.0+, PHP 8.2+ and a block theme, though PHP's security fixes for 8.2 end on 31 December 2026, so choose PHP 8.3 or newer where your system offers it. PHP's `exif` extension lets creel read when and where photos were taken; without it, photos are still stripped of their metadata, but their dates and positions aren't read.

Check that your server gives creel what the install script would:

- **ffmpeg with libx264,** on PHP's path or named by a `CREEL_FFMPEG` constant in `wp-config.php`. Without it, creel plays clips as uploaded: bigger, not in every browser, and some are refused.
- **Imagick** (PHP's `imagick` extension, reading HEIC), to convert iPhone photos. Without it, creel refuses HEIC photos.
- **128 MB uploads:** PHP's `upload_max_filesize` and `post_max_size` of 128M, and as much in the web server (nginx's `client_max_body_size 128m`). A proxy in front must let at least 16 MB through, the size of the pieces creel's uploader sends.
- **A private temporary folder on disk,** for PHP's `upload_tmp_dir` and WordPress's `WP_TEMP_DIR`, readable by the web server's user alone. Uploads wait there, and on some systems `/tmp` is kept in memory.
- **A timer for scheduled jobs:** `define( 'DISABLE_WP_CRON', true );` in `wp-config.php`, and a cron job or systemd timer running `wp cron event run --due-now` every minute as the web server's user. creel makes videos' web versions in scheduled jobs, which never run inside a page load, and which a quiet site would otherwise run hours late.
- **`wp-content/uploads/creel-originals/` never served.** It holds kept originals, if you keep them: full-size copies of your videos that are never published, as visitors get the smaller web versions. An original holds nothing of where it was filmed, as creel strips each clip before keeping it (nginx: `location ^~ /wp-content/uploads/creel-originals/ { deny all; }`).
- **Optionally, a limit on likes in the web server.** creel already limits each address to about 30 likes a minute, but a web server's limit turns a flood away before WordPress loads, as the install script's nginx does: `limit_req` on `POST` and `DELETE` to `/wp-json/creel/v1/likes/`, at about 30 a minute.

## Running creel

### creel's pages, your menu and your footer

When it's first activated, creel makes five ordinary Pages: Catches (`/catches/`), Sessions (`/sessions/`), Map (`/map/`), Gear (`/gear/`) and Stats (`/stats/`), with Page Order 1 to 5. A menu that lists your Pages, such as the one a block theme makes by itself (a Page List block), shows them after your own pages, in that order. Pages › All Pages labels them "— Catches Page", "— Sessions Page", "— Map Page", "— Gear Page" and "— Stats Page".

They're yours to rename, move, edit or delete: creel never makes one again, and never edits a menu. Any published Page holding the same block counts as that page: a Catch list of every catch with its filters shown is the Catches page, a Session list of the latest sessions with Load more is the Sessions page, a Map of every catch is the Map page, a Gear list is the Gear page, and a Stats block with the visitor's choice of year (its Year setting left empty) is the Stats page. Links to them, such as a map popup's "See all N in the list" and the Journal home pattern's buttons, follow whichever Page that is, and are left out when there's none. To get one back, add a new Page and pick it (Catches page, Sessions page, Map page, Gear page or Stats page) in the "Choose a pattern" window; give a Map page the Map page template. Catches and sessions keep their own addresses, `/catches/<name>/` and `/sessions/<date>/`, whatever these pages' addresses are.

**A menu you built by hand,** a Navigation block holding its own links, doesn't change when Pages are added. To add creel's pages to it, edit it in Appearance › Editor › Navigation, or select it in your site's header, then add a Page Link for each page, finding it by its title. Or add a Page List, which lists every published Page.

**Icons in your menu:** select a menu item in the Site Editor and pick one of creel's icons under Icon ("from creel"). Each menu block's Icons panel shows or hides them, and sets their size, the gap before the words and where they sit. A Page List has no items to give icons: select it in the Site Editor and press Edit, which turns it into a link per page. After that, a new page joins the menu only when you add it by hand.

**Reviews and recaps are ordinary WordPress posts,** written in Posts › Add Post, so creel adds nothing for them. To list them all on one page, add an empty Page in Pages › Add Page, such as "Reviews and recaps", then pick it as the Posts page in Settings › Reading, under "Your homepage displays" with "A static page" chosen, leaving Homepage as it is: WordPress lists your posts there, newest first, in place of the Page's text. Add it to your menu as above, and give its item the Newspaper icon, under Other pages. A post that mentions a catch or fishing session, by linking to its page or by showing it in a Catch list, Map or Session list you picked it for, is listed in that one's Posts section, so a visitor who finds the catch finds the post.

**Your site's footer is your theme's,** and creel never changes it. Edit it in Appearance › Editor › Patterns › Footer, where you can also take out the theme's own lines, such as "Designed with WordPress", and its icons. To say your journal is made with creel, add the creel credit pattern there from the block inserter's Patterns tab, under Fishing journal: an ordinary line, "Fishing journal made with creel", with creel linking to its page on GitHub, which you can edit.

### Moving a journal to another site

**To copy the whole site,** use WP-CLI. Everything comes across as it is, including users, creel's settings and kept video originals. On the old site, run `wp db export journal.sql`. Copy `journal.sql` and `wp-content/uploads/` (with `creel-originals/`) to the new site, then on the new site:

```sh
wp db import journal.sql
wp search-replace 'https://old.example' 'https://new.example' --all-tables
wp rewrite flush
```

On the install script's machine, follow [Backups, moving and restoring](#backups-moving-and-restoring) instead.

**To move only the journal,** such as into a site with content of its own, export and import it:

1. On the new site, install and activate creel first. creel fixes what WordPress's importer leaves: each catch's session and gear, photo order, covers and posters, mentions, and the catches, sessions and gear that posts' blocks show.
2. On the old site, choose Tools › Export › All content. Only administrators can export. The file holds exact positions and private notes, so keep it private.
3. Keep the old site online while you import. The importer downloads photos and videos from it. Kept video originals come as files at addresses that work only for 7 days after the export.
4. On the new site, import the file. For a big journal, use WP-CLI, which doesn't time out as a page can. With `--authors=skip`, everything is yours, as the user you name:

   ```sh
   wp plugin install wordpress-importer --activate
   wp import journal.xml --authors=skip --user=<your username> --rewrite_urls
   ```

   Or use Tools › Import › WordPress, and tick "Download and import file attachments". If an import stops partway, import the same file again: creel finishes what the first one left, and leaves what's done as it is.

creel's settings come with the journal. If creel on the new site isn't set up yet, it takes them, and a notice says so. Otherwise, a notice lists the settings that differ, with **Use imported settings** and **Keep these**. Until you choose, each privacy setting uses whichever value is more private. "Delete all creel data when creel is deleted" never moves: each site keeps its own.

If creel's Catches, Sessions, Map, Gear and Stats pages on the new site are still as creel made them, the moved pages take their place at `/catches/`, `/sessions/`, `/map/`, `/gear/` and `/stats/`. If you've changed them, they stay, and the moved pages get other addresses, such as `/map-2/`.

A file from a newer creel is refused before anything is imported: update creel on the new site to that release first. A file from an older creel is imported, then upgraded as after an update. WP-CLI's `wp export` leaves out creel's settings and kept originals, so export from Tools › Export.

### Updating

creel updates like any plugin, from its GitHub releases. WordPress checks for a new release twice a day (Dashboard › Updates › Check again checks at once) and shows it on Plugins and Dashboard › Updates. When GitHub doesn't answer or refuses, as it can for a shared host's busy address, opening Plugins or Dashboard › Updates an hour later asks again. Pre-releases are never offered. Before updating, open "View details" to read the release notes, which link to the release on GitHub: if they say **Back up first**, the release changes how your journal is stored, so back up your site before updating (on the install script's machine, `systemctl start creel-backup` takes a dump: see [Backups, moving and restoring](#backups-moving-and-restoring)). After an update, creel upgrades its stored data by itself, with a notice showing its progress.

Automatic updates are off unless you turn them on: "Enable auto-updates" on the Plugins screen, as for any plugin. A copy of creel that's a git clone is never offered updates: update it with git.

### Photos and videos in the Media Library

creel's photos and videos are ordinary Media Library files, so a folder plugin such as [FileBird](https://wordpress.org/plugins/filebird/) can sort them into folders; creel doesn't file them itself, and hides each video's poster from the Media Library and its windows (change a poster under its video in the catch editor, with Change poster).

### Comments and likes

Visitors comment on catches, fishing sessions and posts with WordPress's own comments. Settings › Discussion decides who may comment and which comments wait for your approval, and Comments in wp-admin is where you approve them. creel adds no spam filter of its own, so install an anti-spam plugin, such as [Antispam Bee](https://wordpress.org/plugins/antispam-bee/) or [Akismet Anti-spam](https://wordpress.org/plugins/akismet/), before you take comments. Unticking "Allow people to submit comments on new posts" there closes comments on new catches and sessions too. The Comments block that ends the catch and session layouts shows comments and their form: remove it in the Site Editor to show none.

The Like button needs no sign-in. Each browser remembers what it liked, and creel stores only each count, never who liked. To stop one address flooding the counts, creel lets each address like or unlike about 30 times a minute, on every site; past that, the button says to try again in a minute. Behind a proxy that hides visitors' addresses, they share one allowance. The install script's nginx sets the same limit, which turns a flood away before WordPress loads, and [a server of your own](#on-a-server-you-run-yourself-without-the-script) can too.

### Switching creel off and deleting it

Deactivating creel hides your journal without harming it. Catch, session, species and location pages show "Page not found". The Catches, Sessions, Map, Gear and Stats pages stay, but empty, as creel's blocks print nothing; the block editor offers to keep or remove them. creel's background jobs pause. Activating it again brings everything back and carries on any job that was paused.

Deleting creel on the Plugins screen keeps your journal, so installing creel again picks it up. It removes only creel's code, unfinished uploads and its scheduled jobs. To delete the journal too, first tick **Delete all creel data when creel is deleted** in Settings › creel › Data. Deleting creel then deletes catches and sessions (the Trash included, with their comments and likes), gear, species, locations, bait and tackle types, creel's settings, its permissions and your own versions of its layouts. It also removes creel's notes, such as likes and mentions, from your posts, and moves the Catches, Sessions, Map, Gear and Stats pages creel made to the Trash. Every photo and video, poster and kept video original stays in the Media Library as an ordinary file. Your posts and pages themselves are never touched. Back up first: this can't be undone.

## Development

You need PHP 8.2+, Composer and Node 24. Then:

```sh
composer install && npm install
npm run build              # or npm start to rebuild while editing
composer test && npm test  # PHP and JavaScript unit tests
composer lint && npm run lint
```

`bin/check-quick.sh` runs the checks of CI's PHP and JavaScript jobs in about a minute. After `git config core.hooksPath .githooks`, Git runs it before every push.

The browser tests, the install script's checks and the integration tests, as CI runs them, need Linux and Docker. On Windows, Debian under WSL runs them. Set it up once, in PowerShell in creel's folder:

```powershell
wsl --install -d Debian               # choose a Linux username and password, then type exit
wsl -d Debian bash bin/wsl-setup.sh
wsl --shutdown
```

Then, in Git Bash, `bin/wsl-check.sh browser`, `bin/wsl-check.sh install [12|13]` or `bin/wsl-check.sh integration [7.0|latest|nightly]` checks the working copy as it stands, changes not yet committed included.

creel's species list (`data/species-list.json`, the world's fish offered as suggestions when an angler picks a species) is built by a script, never on a site. The maintainer runs it about once a year with `npm run species-list` (add `-- --all` to list every change), reads the report of what changed and the diff, and commits the file. It downloads ITIS's database (about 215 MB) and asks Wikidata's query service, which can take half an hour.

creel's standard-weight formulas (`data/standard-weights.json`, for size estimates) are checked by hand at the same time, as nothing builds them. Read the history of FSA's [`data-raw/WSlit.csv`](https://github.com/fishR-Core-Team/FSA/commits/main/data-raw/WSlit.csv) since the commit named in the file's `source`, and copy each new, revised or retracted equation that the file's `kept` describes, with the species-list IDs of its fish (by its English name on the list, checked by hand). A formula keeps its `id` once a species may have picked it, and a value corrected by hand keeps its correction and `note`. Check that every `list` ID is still on the species list, then set `source` to the commit read.

The integration tests use WordPress's own test suite and an empty database that they wipe on every run: set them up with `bin/install-wp-tests.sh <db-name> <db-user> <db-pass> [db-host] [wp-version]`, then run `composer test:integration`. GitHub Actions runs every check, the integration tests on three server set-ups and the release zip build on every push. It also runs the install script unattended on throwaway Debian 12 and 13 containers, amd64 and arm64, with `bin/check-install.sh <12|13> <creel.zip>`, which needs Docker.

To release, run **Actions › Release** on `main` with the new version, such as `0.3.0`. It sets the version in `creel.php`, `readme.txt` and `package.json`, tags it `v0.3.0` and runs every check on the tag. Once they pass, it moves `main` to the tagged commit and makes a draft release with `creel.zip` and GitHub's generated notes. Edit the notes (with **Back up first** if the release adds an upgrade step), then publish the draft. A minor or major release (one ending in `.0`) also opens a "Release v0.3.0" checklist issue for the checks done by hand. If a check fails, `main` is left as it was: re-run the failed jobs, or delete the tag (`git push origin :refs/tags/v0.3.0`) and release again once it's fixed.

## Supporting creel

creel is free, and made in spare time. If it's useful to you, a tip on Ko-fi helps.

[![Support me on Ko-fi](https://ko-fi.com/img/githubbutton_sm.svg)](https://ko-fi.com/bennyp3333)

Free ways to help:

- Star the repo.
- Report bugs, or share ideas, in [Issues](https://github.com/bennyp3333/creel/issues).
- Tell other anglers about creel.

## Credits

creel's species list is built from the Integrated Taxonomic Information System (ITIS) on-line database, www.itis.gov, CC0, https://doi.org/10.5066/F7KH0KBK, as its data stood on the date given as `sources.itis` in `data/species-list.json`. Wikidata (CC0, https://www.wikidata.org) adds the fish and English names ITIS lacks, and the fame score: how many Wikipedia languages have an article on each fish.

creel's size estimates use the standard-weight equations of the R package [FSA](https://github.com/fishR-Core-Team/FSA) (GPL-2.0-or-later), from its list `WSlit` as it stood at the commit given as `source` in `data/standard-weights.json`, where each equation's paper is named beside it.

creel works out the moon's phase with a PHP port of part of [SunCalc](https://github.com/mourner/suncalc), copyright (c) 2026 Volodymyr Agafonkin, under the BSD 2-Clause License. Its notice is kept in `includes/class-sun-moon.php`.
