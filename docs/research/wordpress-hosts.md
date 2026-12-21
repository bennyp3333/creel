# Which common WordPress hosts can run creel, and what does each need?

Research for issue #185. Read on 2026-12-21. Hosts change their plans, prices and settings often, so each claim links the page it came from, and prices are the ones shown on that day.

**Hosts checked (8):** five cheap shared hosts, which are where most people start (Hostinger, Bluehost, SiteGround, DreamHost, Namecheap), and three managed WordPress hosts (WP Engine, Kinsta, WordPress.com). Where a host's own pages say nothing, this file says **not documented** rather than guess, and says how to find out.

## The short answer

- **Photos work on every host checked.** WordPress 7.0, PHP 8.2 or newer and a block theme are available everywhere.
- **Videos work on none of them, as far as their own documents say.** creel needs to run the program ffmpeg. Hostinger, Bluehost and Namecheap say ffmpeg isn't offered on their shared plans. WP Engine and Kinsta switch off PHP's `exec()`, which creel uses to run it, and won't switch it back on. SiteGround, DreamHost and WordPress.com don't document either. Every host that mentions ffmpeg points to a VPS (a virtual server of your own), which is the install script's path, not a hosted WordPress site.
- **iPhone photos (HEIC) are uncertain everywhere.** No host documents whether its image library reads HEIC. WordPress.com doesn't offer Imagick at all, so creel refuses HEIC there. An angler can avoid this on any host by switching the iPhone camera to "Most Compatible" (JPEG).
- **The every-minute timer is the most common "needs a step".** Bluehost allows a timer every 15 minutes at most, Namecheap every 5, DreamHost's panel every 5, and Kinsta every 5 (it also runs WordPress's scheduler itself every 15). Without videos, creel's remaining jobs (weather lookups, data upgrades, clean-up) cope with a slower timer.
- **The cheapest qualifying plans** (photos only) cost about US$2 to $5 a month for the first term on the shared hosts, then about $6 to $18 a month on renewal. The managed hosts start at $28 to $30 a month (WP Engine, Kinsta), or $4 a month for WordPress.com Personal.

## Words used here

- **Shared hosting:** many customers' sites on one server, each with a share of its power. It's the cheapest kind. **Managed WordPress hosting:** a host that runs only WordPress and looks after it, usually locking more settings.
- **VPS** (virtual private server): a slice of a server that is yours to set up, with full control. creel's install script is for a machine like that.
- **PHP:** the programming language WordPress and creel are written in. A **PHP extension** adds an ability to PHP, such as `exif` (reading when and where a photo was taken) or `imagick` (image editing through the ImageMagick library).
- **`exec()`:** a PHP function that runs another program on the server. creel runs ffmpeg through it (`includes/class-ffmpeg.php`). Many hosts switch it off, because a site that runs any program can be abused.
- **ffmpeg** is a program that converts videos; **libx264** is the part of it that makes H.264 video, which every browser plays.
- **HEIC:** the photo format iPhones use by default. **Imagick** can read it only if the ImageMagick on the server was built with HEIC support.
- **Cron:** a server's timer, which runs a command on a schedule (every minute, every 15 minutes...). **WP-Cron** is WordPress's own scheduler. By itself it only runs when someone visits the site, so a quiet site runs its jobs late. `DISABLE_WP_CRON` in `wp-config.php` stops WordPress from running it on visits, so that a real cron job can run it on time.
- **WP-CLI:** a command-line tool for WordPress. `wp cron event run --due-now` runs every scheduled job that is due.
- **SSH:** a way to log in to the server and type commands, such as WP-CLI ones.
- **Web server:** the program that answers visitors. **Apache** and **LiteSpeed** read `.htaccess` files, small per-folder rule files that can, for example, refuse to serve a folder. LiteSpeed is a faster drop-in replacement for Apache that "understands Apache configuration and behaves as you would expect Apache to" ([LiteSpeed docs](https://docs.litespeedtech.com/cp/cpanel/switch-apache)). **nginx** doesn't read `.htaccess`: its rules live in the server's own settings, which customers usually can't change.
- **CDN or proxy:** a service in front of the site that relays visitors' requests. It may cap how big a request can be.
- **Rate limiting:** refusing an address that sends too many requests in a short time.
- **Inodes:** a host's count of files and folders. Some plans cap it, and every photo makes several files.

## What creel asks of a host

From the README's "On a WordPress site you already run", and from creel's code where it changes the picture:

| Need | Why | What happens without it |
|---|---|---|
| WordPress 7.0+, PHP 8.2+, a block theme | creel's minimum | creel won't run |
| `exif` | reads where and when a photo was taken | photos are still stripped, but their date and place aren't read |
| ffmpeg with libx264, run through `exec()` | strips a video's metadata and makes its web version | **every video upload is refused** |
| Imagick reading HEIC | converts iPhone photos to JPEG | **HEIC photos are refused** |
| Upload size | creel's own uploader sends files in pieces of at most 16 MB, each with an HTTP `PUT` request, because PHP drops a `POST` body bigger than `post_max_size` (`src/uploader/rest-server.js`, `includes/class-uploads.php`). So each request needs only 16 MB through the web server and any proxy. The README's 128 MB applies to WordPress's own Media Library uploader. | big uploads fail |
| A private temporary folder | upload pieces wait there, still holding where a photo was taken. creel puts them in WordPress's temporary folder (`get_temp_dir()`), with its own `.htaccess` deny (`includes/class-uploads.php`) | pieces could be readable by others |
| A cron job every minute | creel's four scheduled jobs: making videos' web versions, looking up weather and water, upgrading stored data, and deleting unfinished uploads | jobs run late |
| `creel-originals/` never served | holds videos as uploaded, with where they were filmed. creel writes an `.htaccess` deny into it itself (`includes/class-web-versions.php`), so Apache and LiteSpeed obey without a step | on nginx, a guessed address could download an original |
| Likes rate-limited | stops one address flooding the counts | counts can be flooded |

Two consequences of how creel is built, which matter on every host:

- **No ffmpeg means no videos, so no video originals.** `creel-originals/` only fills when videos work. On a host where videos fail, that row doesn't matter.
- **The time limits matter less than they look.** PHP's `max_execution_time` counts the CPU time of the PHP process only. "The CPU time of a program run by system() does not count", except on Windows, some other platforms, and PHP builds that measure real time ([PHP manual, set_time_limit](https://www.php.net/manual/en/function.set-time-limit.php)). A host's other limits still apply to ffmpeg itself: a web request's own timeout, and the account's share of CPU and memory.

## The table

**pass:** works as it is, or with a setting in the host's panel. **step:** works after a step from the angler. **fails:** can't work on this plan. **n/d:** the host's documents don't say. Each cell is explained, with sources, in the host's section below.

| Host (plan) | WP 7 + PHP 8.2+ + block theme | `exif` | ffmpeg + `exec()` | Imagick reading HEIC | Uploads | Private temp folder | Cron every minute | `creel-originals/` not served | Likes rate limit |
|---|---|---|---|---|---|---|---|---|---|
| Hostinger (Premium) | pass | n/d | **fails** | n/d | pass | step | step | pass | n/d |
| Bluehost (Starter) | step | n/d | **fails** | n/d | step | step | **fails** (15 min at most) | pass | n/d |
| SiteGround (StartUp) | pass | n/d | n/d | step + n/d | pass | step | step (shortest interval n/d) | pass | n/d |
| DreamHost (Launch) | pass | n/d | n/d | n/d | step | step | **fails** in panel (5 min at most); SSH crontab n/d | pass | n/d |
| Namecheap (Stellar) | pass | n/d | **fails** | n/d (Imagick listed) | step | step | **fails** (5 min at most) | pass | n/d |
| WP Engine (Essential) | pass (pick 8.4) | n/d | **fails** | n/d | step | n/d | step (every minute, through a web request) | step | n/d |
| Kinsta (Single) | pass | pass | **fails** | n/d (Imagick installed) | pass | n/d | **fails** (5 min at most) | step | n/d |
| WordPress.com (Personal) | pass | pass | n/d | **fails** (no Imagick) | pass | n/d | n/d | **fails** (if videos ever worked) | n/d |

The likes column is n/d everywhere: no host checked offers a rate-limiting rule an angler can set for one address. See "Rate-limiting likes" below for what works anyway.

The temporary folder column: no host checked documents whether PHP's temporary folder is private to the account. On the shared hosts, defining `WP_TEMP_DIR` in `wp-config.php` as a folder in the account's home folder, outside the public web folder, makes it certain. The managed hosts don't document such a folder.

## The cheapest qualifying plan on each host

No plan checked meets the whole list, because videos fail or are undocumented everywhere. The plan below is the cheapest that runs creel **without videos**. Prices are in US dollars a month, as each plan page showed them on 2026-12-21, before tax.

| Host | Plan | First term | Renews at | Disk | Notes |
|---|---|---|---|---|---|
| DreamHost | Web Hosting Launch | $1.99 (first year, yearly) | $10.99 | 25 GB | [plan page](https://www.dreamhost.com/hosting/shared/) |
| Namecheap | Stellar | $2.28 (first year, billed yearly) | $5.88 monthly, or $55.88 a year | 20 GB | first-term price from the [plan page](https://www.namecheap.com/hosting/shared/) as search results showed it (the page refused an automated read); renewal from [Namecheap's pricing notice](https://www.namecheap.com/support/knowledgebase/article.aspx/10780/22/shared-hosting-pricing-changes-may-2026/); disk from [its plan comparison](https://www.namecheap.com/support/knowledgebase/article/10112/22/shared-hosting-plans-comparison/) |
| Hostinger | Premium | $2.99 (48-month term) | $10.99 | 20 GB, 400,000 inodes | [plan page](https://www.hostinger.com/web-hosting), [limits](https://www.hostinger.com/support/6976044-parameters-and-limits-of-hosting-plans-in-hostinger/). The cheapest plan with SSH. |
| SiteGround | StartUp | $2.99 (12 months prepaid) | $17.99 | 10 GB | [plan page](https://www.siteground.com/wordpress-hosting.htm) |
| WordPress.com | Personal | $4 (billed yearly), $9 monthly | same | 6 GB | the cheapest plan that installs plugins ([pricing](https://wordpress.com/pricing/)); Business, $25 (yearly), has 50 GB |
| Bluehost | Starter | $4.99 (12 months) | $13.79 | 10 GB | [plan page](https://www.bluehost.com/hosting/shared) |
| WP Engine | Essential, 1 site | $28 (billed yearly), $35 monthly | n/d | 10 GB | [plans](https://wpengine.com/plans/) |
| Kinsta | Single 35k | $30 (billed yearly), $35 monthly | same | 10 GB | [pricing](https://kinsta.com/pricing/) |

## Host by host

### Hostinger (shared: Premium, Unlimited, Pro)

- **PHP:** every version "still under active or security support from php.net" ([Hostinger docs, PHP](https://docs.hostinger.com/websites/php.md)). Pass.
- **`exif`, Imagick, HEIC:** not named in Hostinger's docs, which list only mysqli, pdo, curl, gd, mbstring and zip as on by default, with more as checkboxes in the PHP extensions tab ([PHP](https://docs.hostinger.com/websites/php.md), [extensions article](https://www.hostinger.com/support/1583748-is-dl-enabled-at-hostinger/)). Not documented.
- **ffmpeg:** "only supported on our Virtual Private Servers" ([Is FFmpeg supported at Hostinger?](https://www.hostinger.com/support/1583239-is-ffmpeg-supported-at-hostinger/)). Fails. `exec()` itself is off by default on Web and Cloud plans but can be switched on in PHP Configuration › PHP options › disableFunctions ([disabled PHP functions](https://www.hostinger.com/support/3212034-how-to-enable-disabled-php-functions/)). That doesn't help without ffmpeg.
- **Uploads:** Premium allows `upload_max_filesize` and `memory_limit` up to 1,536 MB and `max_execution_time` up to 360 seconds; values are set in hPanel up to the plan's limit ([limits](https://www.hostinger.com/support/6976044-parameters-and-limits-of-hosting-plans-in-hostinger/), [changing PHP values](https://www.hostinger.com/support/4622479-how-to-change-values-of-php-parameters/)). Pass. Premium has 2 GB of memory and 1 CPU core for the whole account.
- **Cron:** hPanel's Cron Jobs offers "Every minute" (`* * * * *`) and a Custom command type that accepts any command ([cron jobs](https://docs.hostinger.com/websites/cron-jobs)). SSH is on "Premium Web and higher plans", not Single ([SSH](https://www.hostinger.com/support/1583245-how-to-connect-to-a-hosting-plan-via-ssh/)). Hostinger's cron tutorial says its "Managed WordPress Hosting plans come with WP-CLI pre-installed" ([tutorial](https://www.hostinger.com/tutorials/how-to-setup-and-manage-a-wordpress-cron-job/)). **Step:** new accounts have `proc_open` disabled, and WP-CLI over SSH needs it removed from disableFunctions ([disabled PHP functions](https://www.hostinger.com/support/3212034-how-to-enable-disabled-php-functions/)).
- **Web server:** LiteSpeed, which Hostinger's WordPress tools switch on ([WordPress overview](https://docs.hostinger.com/wordpress/overview.md)). Its IP access rules and redirects are `.htaccess` rules ([IP access rules](https://docs.hostinger.com/websites/ip-access-rules.md)), so creel's own `.htaccess` denies apply. Pass.

### Bluehost (shared: Starter, Business)

- **PHP:** Bluehost's shared servers run Apache, with PHP 8.2 the default on its AlmaLinux servers and 7.4 on its CentOS 7 servers ([software versions](https://www.bluehost.com/help/article/bluehost-software-and-program-versions)). **Step:** pick PHP 8.3 or newer in cPanel's MultiPHP Manager ([MultiPHP Manager](https://www.bluehost.com/help/article/multiphp-manager)). PHP 8.2's security support ends on 31 December 2026 ([php.net](https://www.php.net/supported-versions.php)).
- **ffmpeg:** "FFmpeg is not supported on Shared Hosting. Installation of custom binaries is restricted." It's offered on VPS and dedicated plans ([Bluehost's FFmpeg guide](https://www.bluehost.com/help/article/what-is-ffmpeg-bluehost-guide-to-ffmpeg-support-and-usage)). Fails.
- **Imagick, HEIC:** ImageMagick is on every server, and Bluehost documents a PHP "ImageMagick/MagickWand extension", not `imagick` ([ImageMagick](https://www.bluehost.com/help/article/imagemagick)). Whether `imagick` loads and reads HEIC is not documented.
- **Uploads:** at most `upload_max_filesize = 512M`, `post_max_size = 516M`, `memory_limit = 256M` and `max_execution_time = 30` seconds ([settings that cannot be modified](https://www.bluehost.com/help/article/bh-php-settings-that-cannot-be-modified)). "PHP has a default limit of 50 MB", raised by switching to a single `php.ini` in cPanel and editing it ([PHP limits](https://www.bluehost.com/help/article/upload-file-size-limit)). Step for the Media Library's 128 MB; creel's 16 MB pieces pass as it is.
- **Cron:** "You may not run a Cron Job more often than every 15 minutes" ([cron job basics](https://bluehost.com/help/article/cron-job-basics)). Fails the every-minute part; a 15-minute job is the step. SSH and WP-CLI are on all shared plans ([plan page](https://www.bluehost.com/hosting/shared)).
- **Web server:** Apache ([software versions](https://www.bluehost.com/help/article/bluehost-software-and-program-versions)), and Bluehost documents Apache access rules such as `deny from all` in `.htaccess` ([.htaccess tutorial](https://www.bluehost.com/help/article/htaccess-tutorial)). Pass.

### SiteGround (shared: StartUp, GrowBig, GoGeek)

- **PHP:** PHP 8.2 has been the default for new sites since May 2024, chosen in Site Tools › Devs › PHP Manager ([SiteGround blog](https://www.siteground.com/blog/php-8-2-becomes-default-version)). Pass.
- **ffmpeg and `exec()`:** SiteGround's own knowledge base doesn't mention either. Not documented. Its acceptable use policy forbids "an audio and/or video streaming service" and "large media files... or other large-sized video or multimedia files" unless "strictly necessary for the normal operation of your website" ([AUP](https://www.siteground.com/viewtos/acceptable_use_policy?scid=3&lang=en)). A journal's short clips fit the exception, but ask support before relying on it.
- **Imagick:** **step:** switch `imagick` on in Site Tools › Devs › PHP Manager › PHP Extensions ([enable Imagick](https://www.siteground.com/kb/enable-imagick-imagemagick)). HEIC is not documented.
- **Uploads:** `upload_max_filesize` is 256 MB on all servers, fixed on shared plans ([upload_max_filesize error](https://www.siteground.com/kb/the-uploaded-file-exceeds-the-upload_max_filesize-directive-in-php-ini-error)). Pass.
- **Cron:** Site Tools › Devs › Cron Jobs takes any interval and command ([manage cron jobs](https://www.siteground.com/kb/manage-cron-jobs)); the shortest allowed interval is not documented. SSH and WP-CLI are on every plan ([plan page](https://www.siteground.com/wordpress-hosting.htm)). Step.
- **Web server:** SiteGround documents blocking a folder with `Deny from all` in that folder's `.htaccess` ([block access to a folder](https://www.siteground.com/kb/how_to_block_access_to_a_specific_folder)). Pass.

### DreamHost (shared: Web Hosting Launch and up)

- **PHP:** 8.2 to 8.6 ([PHP versions](https://help.dreamhost.com/hc/en-us/articles/215082337)). Pass.
- **ffmpeg:** DreamHost's list of supported technologies doesn't name it, and says to ask support about anything unlisted ([supported technologies](https://help.dreamhost.com/hc/en-us/articles/217141627)). Not documented.
- **Imagick, HEIC:** the ImageMagick program is "preinstalled on DreamHost servers" at `/usr/bin/convert`; the PHP `imagick` extension and HEIC are not mentioned ([ImageMagick overview](https://help.dreamhost.com/hc/en-us/articles/217253627-ImageMagick-overview)). Not documented.
- **Uploads:** raised in the panel or a `phprc` file; DreamHost warns that `memory_limit`, `post_max_size` and `upload_max_filesize` "are subject to internal limitations; increasing them significantly beyond the default values will not work correctly". Its example sets 600M ([increase the PHP upload limit](https://help.dreamhost.com/hc/en-us/articles/214200558)). Step.
- **Cron:** the panel's cron jobs can run at "up to 12 different minutes within an hour", so every 5 minutes at most ([create a cron job](https://help.dreamhost.com/hc/en-us/articles/215088668)). Crontab over SSH is documented without a stated minimum ([custom cron job](https://help.dreamhost.com/hc/en-us/articles/215767047)). WP-CLI "is installed on all DreamHost servers" ([WP-CLI](https://help.dreamhost.com/hc/en-us/articles/214693248)).
- **Web server:** DreamHost documents `.htaccess` denies for folders ([deny access with .htaccess](https://help.dreamhost.com/hc/en-us/articles/216363167)). Pass.

### Namecheap (shared: Stellar, Stellar Plus, Stellar Business)

- **Software:** LiteSpeed 6.2.2, PHP 7.0 to 7.4 and 8.0 to 8.5, and an Imagick module (3.7.0). FFmpeg is listed under "Software that is not supported by Shared hosting plans but can be installed on VPS/Dedicated servers" ([software versions](https://www.namecheap.com/support/knowledgebase/article.aspx/129/22/what-version-of-the-software-is-used-on-your-servers/)). PHP passes; ffmpeg fails; HEIC not documented.
- **Uploads:** set in cPanel's Select PHP Version or a `php.ini` file; Namecheap's sample sets `upload_max_filesize=1G` ([edit php.ini](https://www.namecheap.com/support/knowledgebase/article.aspx/9314/2219/how-to-edit-phpini-on-shared-servers)). Step.
- **Cron:** "Running cron scripts with intervals of less than 5 minutes" is not allowed, and on some servers no more than 5 cron jobs at once ([do you allow cron jobs?](https://namecheap.com/support/knowledgebase/article.aspx/1212/22/do-you-allow-cron-jobs)). Fails the every-minute part; a 5-minute job is the step.
- **Web server:** LiteSpeed reads `.htaccess`, so creel's own denies apply. Pass.

### WP Engine (managed)

From WP Engine's [platform settings](https://wpengine.com/support/platform-settings/) unless linked otherwise:

- **PHP:** 7.4, 8.2 and 8.4 ([PHP guide](https://wpengine.com/support/php-guide/)). Pick 8.4, as 8.2's security support ends on 31 December 2026.
- **`exec()`:** disabled at the server level, with `passthru`, `popen`, `proc_open`, `shell_exec` and `system`, and this "cannot be altered". Videos fail.
- **Time and memory:** `max_execution_time` is 60 seconds and "can only be decreased". WordPress's memory is 40 MB by default, raised to at most 512 MB with `WP_MEMORY_LIMIT` in `wp-config.php`. creel's uploader reads each 16 MB piece into memory, so raising it to 256M is a sensible step.
- **Uploads:** 50 MB by default; Support can raise it to 256 MB. Step for the Media Library's 128 MB; creel's 16 MB pieces pass.
- **Cron:** "WP Engine does not technically support true server crons". Its Alternate Cron, switched on in the User Portal, requests `wp-cron.php` every minute and sets `DISABLE_WP_CRON` itself; jobs should finish within 60 seconds ([event scheduling](https://wpengine.com/support/wp-cron-wordpress-scheduling/)). Step. SSH is on every plan ([plans](https://wpengine.com/plans/)).
- **Web server:** nginx; "WP Engine does not support .htaccess" and its nginx settings can't be changed by customers. A Web Rules "DENY" rule returns 403 for a path ([.htaccess deprecation](https://wpengine.com/support/htaccess-deprecation/)). Step, and only needed if videos ever worked.

### Kinsta (managed)

- **PHP:** 7.4 to 8.6. `exec()`, `shell_exec()`, `popen` and `proc_open` "are disabled on MyKinsta and cannot be enabled" ([Kinsta PHP](https://kinsta.com/docs/wordpress-hosting/php/)). Videos fail.
- **Extensions:** `exif` and `imagick` are installed by default ([PHP modules](https://kinsta.com/docs/wordpress-hosting/php/wordpress-php-modules/)). Whether its ImageMagick reads HEIC is not documented.
- **Limits:** smaller plans have `upload_max_filesize` and `post_max_size` of 128M, `memory_limit` 256M and `max_execution_time` 300; other settings only through Support ([Kinsta PHP](https://kinsta.com/docs/wordpress-hosting/php/)). Pass.
- **Cron:** Kinsta runs a server cron job "on all sites every 15 minutes" ([disable WP-Cron](https://kinsta.com/knowledgebase/disable-wp-cron/)). Each site has its own crontab, reached over SSH, but "the minimum cron job interval is 5 minutes" outside dedicated servers ([cron jobs](https://kinsta.com/docs/wordpress-hosting/site-management/cron-jobs/)). Fails the every-minute part; a 5-minute job is the step.
- **Web server:** nginx, no `.htaccess`; Support adds nginx rules on request ([configuration changes](https://kinsta.com/docs/wordpress-hosting/site-management/configuration-changes/)). Step, and only needed if videos ever worked.

### WordPress.com (managed, plugin-enabled plans)

- **Plans:** plugins install from the Personal plan up ([pricing](https://wordpress.com/pricing/)). SSH and WP-CLI are on "plugin-enabled sites with our WordPress.com Personal, Premium, Business, and Commerce plans", and some WP-CLI commands are switched off ([WP-CLI](https://wordpress.com/support/wp-cli/)).
- **Server:** PHP 8.3, 8.4 and 8.5; `max_execution_time` 850; memory 512 MB, fixed; uploads up to 2 GB. `exif` is in the module list. **Imagick is not**: the list has `gmagick`, a different library ([server environment](https://wordpress.com/support/php-environment/)). creel's HEIC conversion needs Imagick, so HEIC fails.
- **ffmpeg and `exec()`:** neither is mentioned. Not documented.
- **Web server:** "Sites run on NGINX servers, which don't use .htaccess files", and the nginx configuration can't be changed ([server environment](https://wordpress.com/support/php-environment/)). If videos ever worked here, `creel-originals/` couldn't be protected.
- **Files:** `wp-config.php` can be edited ([SFTP troubleshooting](https://wordpress.com/support/sftp/troubleshooting-sftp/)). The SSH home folder "isn't readable by WordPress when serving web requests", so it can't hold creel's temporary folder ([SSH](https://wordpress.com/support/connect-to-ssh-on-wordpress-com/)).
- **Cron:** not documented.

## Across all hosts

### Rate-limiting likes

No host checked documents a rate-limiting rule its customers can set. Two ways remain:

- **Cloudflare's free plan,** in front of a shared host's site: one rate-limiting rule, matching on the URL path and counted per address, over 10 seconds ([Cloudflare rate limiting rules](https://developers.cloudflare.com/waf/rate-limiting-rules/)). A rule on `/wp-json/creel/v1/likes/` of about 5 requests per 10 seconds is roughly the install script's 30 a minute. It can't pick out `POST` and `DELETE` on the free plan. Cloudflare's free plan lets requests up to 100 MB through ([Cloudflare limits](https://developers.cloudflare.com/workers/platform/limits/)), so creel's 16 MB pieces pass.
- **Inside creel** (see the last section).

### Outgoing requests

No host checked documents blocking outgoing requests to GitHub, Open-Meteo or the USGS. Not documented, with one known catch on shared hosting, where many sites share one outgoing address:

- **GitHub:** unauthenticated API requests are limited to "60 requests per hour", counted per IP address ([GitHub REST API rate limits](https://docs.github.com/en/rest/using-the-rest-api/rate-limits-for-the-rest-api)). creel's updater asks `api.github.com` without a key twice a day, and after a failed answer waits 12 hours before asking again (`includes/class-updater.php`). On a busy shared address, an update could show up half a day late.
- **Open-Meteo:** the free API allows 10,000 calls a day, and "rate limits are applied by IP addresses and application"; apps on shared platforms may be "rate-limited earlier than expected" ([Open-Meteo terms](https://open-meteo.com/en/terms)).
- **USGS:** an API key gives "higher rate limits" ([USGS sign-up](https://api.waterdata.usgs.gov/signup/)). creel already takes one in its settings.

### Time, memory and disk

- **Time and memory** only bite if ffmpeg runs, which no host checked documents. If one did: run from a real cron job through WP-CLI, PHP's own time limit doesn't count ffmpeg's CPU time ([PHP manual](https://www.php.net/manual/en/function.set-time-limit.php)), but ffmpeg uses the account's share of CPU and memory (Hostinger Premium: 1 core and 2 GB for everything ([limits](https://www.hostinger.com/support/6976044-parameters-and-limits-of-hosting-plans-in-hostinger/))). Run through a web request instead, as WP Engine's Alternate Cron does, the request's own timeout applies (60 seconds there). creel's video size limit defaults to 500 MB, a setting (`includes/class-videos.php`).
- **Disk:** entry plans hold 6 to 25 GB (see the price table). Without videos, a journal fills that slowly.

## How an angler can check any host

1. **Install creel and open Tools › Site Health.** creel adds two tests that run inside the site's own PHP, so they see exactly what creel will: "Video: ready (ffmpeg found)" or "Video: off (no ffmpeg)", and "HEIC photos: ready" or "off" (`includes/class-media-pipeline.php`, `includes/class-videos.php`). WordPress's own test reports "One or more recommended modules are missing" when `exif` or `imagick` is absent ([WordPress Site Health source](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-admin/includes/class-wp-site-health.php)). Tools › Site Health › Info › Media Handling › "ImageMagick supported file formats" lists HEIC where Imagick reads it ([WordPress 6.7 HEIC dev note](https://make.wordpress.org/core/2024/08/15/automatic-conversion-of-heic-images-to-jpeg-in-wordpress-6-7/)).
2. **Over SSH**, where the plan has it: `which ffmpeg`, then `ffmpeg -hide_banner -encoders | grep libx264`. A command-line check can mislead: PHP on the command line may have different disabled functions from the PHP that serves the site. Site Health is the reliable test.
3. **A support ticket:** "Can PHP's `exec()` run `/usr/bin/ffmpeg` with libx264 from my WordPress site, and is that allowed on my plan? Does Imagick read HEIC? What is the shortest cron interval?"
4. **After the first video upload,** if videos work: open a file's address under `wp-content/uploads/creel-originals/` in a private browser window. It should be refused (403).

Uploading a ready-made ffmpeg program into your own account is not a way round this: Bluehost restricts "custom binaries", and Hostinger and Namecheap reserve ffmpeg for VPS plans (sources above).

## What a README note can fix

- **The time and steps per host:** pick PHP 8.3 or newer; switch on Imagick (SiteGround); raise upload limits for the Media Library (Bluehost, DreamHost, Namecheap, WP Engine); allow `proc_open` for WP-CLI (Hostinger); define `WP_TEMP_DIR` as a folder in the home folder, outside the public web folder, on hosts with such a folder.
- **The timer:** use the shortest interval the host allows. Use WP Engine's Alternate Cron. Say that every 5 or 15 minutes is fine without videos.
- **The upload size:** say that creel's own uploader needs 16 MB per request through the web server and any proxy, and that 128 MB is for WordPress's Media Library.
- **HEIC:** iPhone Settings › Camera › Formats › Most Compatible makes "all new photos and videos... use JPEG or H.264" ([Apple](https://support.apple.com/en-us/116944)). That sidesteps HEIC on any host.
- **Likes:** point to Cloudflare's free rule.
- **Video originals on nginx-only hosts:** if videos ever work there, untick "Keep uploaded video originals", or ask the host to deny the folder (WP Engine Web Rules, Kinsta Support).
- **Leading with hosted installs:** say up front that videos need ffmpeg, which the shared and managed hosts checked don't offer. An angler who wants videos needs a VPS or a machine of their own, which is the install script's path.

## What only creel's code can fix

- **Videos without ffmpeg.** creel refuses every video, so that no position can leak. No README note can change that. Ideas for a later design, not researched here:
  - strip the location from MP4 and MOV files in PHP without re-encoding them, and serve the clip as uploaded where browsers play it;
  - make the web version in the angler's browser before upload, so the server only stores it.
- **HEIC without Imagick reading HEIC** (WordPress.com, and any host whose ImageMagick lacks HEIC). creel refuses HEIC. A code fix would convert HEIC to JPEG in the browser before upload. The README's "Most Compatible" note avoids it only for new photos.
- **Rate-limiting likes on hosts with no rules.** creel could throttle likes per address itself, keeping only a short-lived count per address. This works on every host, needs no Cloudflare, and would make the nginx `limit_req` step optional.
- **Video originals on nginx-only hosts that won't add rules** (WordPress.com). creel could keep originals outside the public uploads folder. Only matters where videos work.
- **The update check on shared addresses.** creel could ask GitHub again sooner after a failed answer, or read the newest release from a file attached to it, which doesn't count against the API's 60 an hour.
- **Jobs on a slow timer.** If videos come to hosted sites, creel could start its video job straight after an upload instead of waiting for the timer.

## Hosts left out

- **GoDaddy** is very common, but no GoDaddy article on ffmpeg turned up, so its row would be mostly n/d. cPanel, the control panel many shared hosts use, gives no help with ffmpeg ([cPanel](https://support.cpanel.net/hc/en-us/articles/360053171914-Does-cPanel-support-FFMPEG)).
- **A2 Hosting:** its knowledge-base article on cron, which now sits on kb.hosting.com, says "cron jobs with intervals less than 15 minutes are reset automatically to 15-minute intervals" on shared accounts ([A2 Hosting KB](https://a2hosting.com/kb/developer-corner/linux/cron-jobs-reset-to-15-minute-intervals), [kb.hosting.com](https://kb.hosting.com/docs/cron-jobs-reset-to-15-minute-intervals)).
- **DreamPress** (DreamHost's managed plan) runs WordPress's scheduler from a system cron job every 15 minutes ([DreamPress cron](https://help.dreamhost.com/hc/en-us/articles/43191837243796-How-DreamPress-handles-WordPress-cron-jobs)).

## Background sources

- WordPress recommends PHP 8.3 or newer ([requirements](https://wordpress.org/about/requirements/)); WordPress 7.0 raised the minimum to 7.4, and lists `exif` and `imagick` as "highly recommended" ([hosting handbook](https://make.wordpress.org/hosting/handbook/server-environment/)).
- PHP 8.2's security support ends on 31 December 2026; 8.3 runs to 2027, 8.4 to 2028, 8.5 to 2029 ([php.net](https://www.php.net/supported-versions.php)).
