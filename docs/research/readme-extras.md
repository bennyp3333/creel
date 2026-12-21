# README extras: badges, support buttons and screenshots

Research for issue #186. Checked on 2026-12-21. Each claim has its source beside it. Where a source is creel's own code, the path is given.

A few words used throughout:

- **README:** the `README.md` file GitHub shows under a repository's file list. It's written in **Markdown**, a plain-text format where `**bold**` becomes **bold** and `![text](picture.png)` shows a picture. GitHub also accepts some HTML in it, such as `<img>`, `<picture>` and `<details>`.
- **`readme.txt`:** the other readme. It's in WordPress's own format, ships inside `creel.zip`, and is what WordPress.org's plugin directory reads. creel isn't listed on WordPress.org: it ships from GitHub releases (README "Installing"; `includes/class-updater.php`).
- **SVG:** a picture format made of shapes and text rather than pixels, so it stays sharp at any size. Badges are SVGs.

---

## 1. Badges

A **badge** is a small two-part label picture, such as "license | GPL-2.0" or "build | passing". It sits in a row near the top of a README. Each one is just a picture link: an online service draws it fresh, often from live data such as the latest release number, whenever someone views the page.

### Which services make them

- **shields.io** is the main one. It makes "concise, consistent, and legible badges" for "dozens of continuous integration services, package registries, distributions, app stores, social networks…" ([shields.io docs](https://shields.io/docs)). It's open source and can be self-hosted ([source](https://github.com/badges/shields)).
- **GitHub's own CI badge.** Every GitHub Actions workflow has one at `https://github.com/OWNER/REPOSITORY/actions/workflows/WORKFLOW-FILE/badge.svg` ([GitHub Docs: Adding a workflow status badge](https://docs.github.com/en/actions/how-tos/monitoring-and-troubleshooting-workflows/monitoring-workflows/adding-a-workflow-status-badge)). **CI** ("continuous integration") means the automatic checks that run on every push. creel's are in `.github/workflows/ci.yml`, a workflow named `CI`.
- **badgen.net** is a smaller alternative with similar addresses, for example `https://badgen.net/github/license/OWNER/REPO` (checked: it answers for creel with "license: GPL-2.0").
- **The support services draw their own badges and buttons**: Open Collective, Liberapay and others (see part 2).
- **Fun extras some big projects add.** Immich shows a grid of contributors' avatars (contrib.rocks) and an activity chart (repobeats) ([Immich README](https://github.com/immich-app/immich)). They're third-party pictures like badges, and look thin on a one-person project.

### How a shields.io badge is made

- **A fixed badge:** `https://img.shields.io/badge/<label>-<message>-<colour>`, such as `build-passing-brightgreen` ([shields.io: Static badge](https://shields.io/badges/static-badge)). In the text, `_` or `%20` is a space, `__` is an underscore and `--` is a dash (same page).
  - So "GPL-2.0-or-later" is written `GPL--2.0--or--later`, and "+" is written `%2B`.
- **A live badge** reads its value from a service. Its address names the service and the repository:

  | Badge | Path after `https://img.shields.io/` | Source |
  |---|---|---|
  | Latest release | `github/v/release/OWNER/REPO` | [github-release.service.js](https://github.com/badges/shields/blob/master/services/github/github-release.service.js) |
  | Licence (as GitHub detects it) | `github/license/OWNER/REPO` | [github-license.service.js](https://github.com/badges/shields/blob/master/services/github/github-license.service.js) |
  | Stars | `github/stars/OWNER/REPO` | [github-stars.service.js](https://github.com/badges/shields/blob/master/services/github/github-stars.service.js) |
  | CI status | `github/actions/workflow/status/OWNER/REPO/WORKFLOW.yml` (`?branch=`, `?event=`) | [shields.io page](https://shields.io/badges/git-hub-actions-workflow-status) |
  | Downloads of release files | `github/downloads/OWNER/REPO/total` | [github-downloads.service.js](https://github.com/badges/shields/blob/master/services/github/github-downloads.service.js) |
  | Last commit | `github/last-commit/OWNER/REPO` | [github-last-commit.service.js](https://github.com/badges/shields/blob/master/services/github/github-last-commit.service.js) |
  | GitHub Sponsors count | `github/sponsors/USER` | [github-sponsors.service.js](https://github.com/badges/shields/blob/master/services/github/github-sponsors.service.js) |
  | WordPress.org plugin: version, required WP, required PHP, tested, downloads, installs, rating | `wordpress/plugin/v/SLUG`, `…/wp-version/SLUG`, `…/required-php/SLUG`, `…/tested/SLUG`, `…/dt/SLUG`, `…/installs/SLUG`, `…/rating/SLUG` | [shields' wordpress services](https://github.com/badges/shields/tree/master/services/wordpress) |

- **Options** go after a `?` ([shields.io: Static badge](https://shields.io/badges/static-badge)):
  - `style`: `flat` (the default), `flat-square`, `plastic`, `for-the-badge` (bigger, capitals) or `social`.
  - `logo`: an icon name from simple-icons, such as `wordpress`, `php` or `githubsponsors`; `logoColor` sets its colour.
  - `label`: replaces the left-hand text.
  - `color` and `labelColor`: the right and left background colours.
  - `cacheSeconds`: how long a copy may be kept.
- **A badge that reads a file:** shields.io's "dynamic regex" badge pulls a value out of any text file ([dynamic-regex.service.js](https://github.com/badges/shields/blob/master/services/dynamic/dynamic-regex.service.js)). It could read "Requires at least" straight from creel's `readme.txt`, so it never goes stale. It works for creel (checked: it answers "WordPress: 7.0+"). But shields.io labels it "⚠️ Experimental… may change or be removed at any time" (same file).
- **The stars badge defaults to the `social` style** ([github-stars.service.js](https://github.com/badges/shields/blob/master/services/github/github-stars.service.js)): a white button with GitHub's logo. Add `?style=flat` to match a row of flat badges, as Uptime Kuma does ([README](https://github.com/louislam/uptime-kuma)).

### What self-hosted apps and WordPress plugins commonly show

- **Self-hosted apps:**
  - **Uptime Kuma:** stars, Docker pulls, GitHub Sponsors ([README](https://github.com/louislam/uptime-kuma)).
  - **Jellyfin:** licence, current release, translation status, Docker pulls, Open Collective backers, chat, release feed ([README](https://github.com/jellyfin/jellyfin)).
  - **Paperless-ngx:** its CI badge, translations, docs, code coverage, chat, demo status ([README](https://github.com/paperless-ngx/paperless-ngx)).
  - **Immich:** two large `for-the-badge` ones, licence and Discord ([README](https://github.com/immich-app/immich)).
  - **Linkwarden:** release, Discord, social follows, Open Collective ([README](https://github.com/linkwarden/linkwarden)).
- **WordPress plugins:**
  - **Listed on WordPress.org:** they show the directory's numbers.
    - Two Factor: required PHP, required WordPress, rating, downloads, then its CI badges ([README](https://github.com/WordPress/two-factor)).
    - Pods: version, downloads, rating, required PHP, required and tested WordPress ([README](https://github.com/pods-framework/pods)).
    - Query Monitor: version, licence, tested WordPress, tests ([README](https://github.com/johnbillion/query-monitor)).
  - **Distributed on GitHub:** Distributor shows release, CI and a "support level" badge ([README](https://github.com/10up/distributor)).
  - **Code-quality badges:** Yoast SEO shows seven CI badges and coverage ([README](https://github.com/Yoast/wordpress-seo)).

**What this means for creel:**

- **The WordPress.org badges don't work for creel.** They read WordPress.org's plugin API, `api.wordpress.org/plugins/info/1.2/` ([wordpress-base.js](https://github.com/badges/shields/blob/master/services/wordpress/wordpress-base.js)), and creel isn't listed there. Use fixed badges for "WordPress 7.0+" and "PHP 8.2+" instead.
- **The live licence badge says "GPL-2.0", not "GPL-2.0-or-later".** It shows the licence GitHub detects from `LICENSE` (checked: it answers "license: GPL-2.0"), and creel's "or later" sits in the plugin and file headers, not in `LICENSE` (`docs/agents/OVERVIEW.md`). A fixed badge gets it right.
- **The release and downloads badges read "no releases" until creel's first release** (checked: "release: no releases or repo not found"). The downloads badge counts downloads of `creel.zip` from releases, and creel's updater downloads it from GitHub on every update (`readme.txt` "External services"). So once there are releases, the count is roughly installs plus updates.
- **The scheduled CI run can turn the badge red.** creel's CI also runs every Monday, with live checks against outside services such as the map tiles and Open-Meteo (`.github/workflows/ci.yml`: `schedule`, the `live-tiles` job). A failure there would make a plain CI badge say "failing" while the code is fine. Adding `?event=push` makes the badge show only runs started by a push ([GitHub Docs](https://docs.github.com/en/actions/how-tos/monitoring-and-troubleshooting-workflows/monitoring-workflows/adding-a-workflow-status-badge)).

### Accounts, and whether visitors' data goes to a third party

- **No badge in this part needs an account.** shields.io and GitHub's CI badge read public data. The support badges in part 2 need an account on that service first.
- **On GitHub, visitors' browsers don't contact shields.io.** GitHub rewrites every picture link in Markdown to its own image proxy, **Camo**, which "generates an anonymous URL proxy for each file which hides your browser details and related information from other users" ([GitHub Docs: About anonymized URLs](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/about-anonymized-urls)). A **proxy** is a go-between: Camo fetches the badge and hands it on.
  - One side effect: Camo keeps copies, so a badge can lag behind for a while (same page, "Removing an image from Camo's cache").
- **Off GitHub, the visitor's browser fetches the badge from shields.io itself.** That happens on any copy of the README shown elsewhere.
  - shields.io says it uses no cookies and keeps no logs of visits ([shields.io privacy policy](https://shields.io/privacy)).
  - But its hosts, Fly.io and Cloudflare, "process requests" under their own policies (same page).
- **GitHub's own CI badge involves no third party at all.**

### How they look in GitHub's light and dark themes

- **A badge looks the same in both themes.** shields.io badges and GitHub's CI badge draw their own filled backgrounds in fixed colours. GitHub's CI badge is dark grey on the left and green on the right (checked in its SVG); it has no dark-mode version. So a badge reads well on both white and near-black pages.
- **Pale badges stand out on the dark theme.** The `social` style and pale `labelColor`s (Immich uses `ececec`) show as bright chips.
- **A README can swap a picture by theme.** It uses HTML's `<picture>` element with `prefers-color-scheme` ([GitHub Docs: Quickstart for writing on GitHub](https://docs.github.com/en/get-started/writing-on-github/getting-started-with-writing-and-formatting-on-github/quickstart-for-writing-on-github#adding-an-image-to-suit-your-visitors)). Paperless-ngx does this for its logo and its main screenshot ([README](https://github.com/paperless-ngx/paperless-ngx)). For badges it isn't worth the trouble.

### Badges suggested for creel: ready to paste

None of these needs an account.

```markdown
[![CI](https://github.com/bennyp3333/creel/actions/workflows/ci.yml/badge.svg?branch=main&event=push)](https://github.com/bennyp3333/creel/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/bennyp3333/creel)](https://github.com/bennyp3333/creel/releases/latest)
[![Licence: GPL-2.0-or-later](https://img.shields.io/badge/licence-GPL--2.0--or--later-blue)](LICENSE)
[![WordPress 7.0+](https://img.shields.io/badge/WordPress-7.0%2B-21759B?logo=wordpress&logoColor=white)](readme.txt)
[![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777BB4?logo=php&logoColor=white)](readme.txt)
[![GitHub stars](https://img.shields.io/github/stars/bennyp3333/creel?style=flat&logo=github)](https://github.com/bennyp3333/creel/stargazers)
```

- **The WordPress and PHP badges are fixed text.** Change them by hand when `readme.txt`'s "Requires at least" or "Requires PHP" changes.
- **Or let the badge read `readme.txt`** (experimental, see above). This one follows "Requires at least":

  ```markdown
  ![WordPress](https://img.shields.io/badge/dynamic/regex?url=https%3A%2F%2Fraw.githubusercontent.com%2Fbennyp3333%2Fcreel%2Fmain%2Freadme.txt&search=Requires%20at%20least%3A%5Cs*(%5CS%2B)&replace=%241%2B&label=WordPress&logo=wordpress&logoColor=white&color=21759B)
  ```

- **Add after the first release:**

  ```markdown
  [![Downloads](https://img.shields.io/github/downloads/bennyp3333/creel/total)](https://github.com/bennyp3333/creel/releases)
  ```

- **Paths that work.** `LICENSE` and `readme.txt` in the links are **relative paths**: paths from the README to another file in the repo. GitHub turns them into working links on whatever branch is being viewed ([GitHub Docs: About READMEs, relative links](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/about-readmes#relative-links-and-image-paths-in-markdown-files)).

---

## 2. Support buttons

A **support button** is a picture link to a page where readers can give the maintainer money. Each service below has its own fees on top of the **payment processor's**: the company that actually moves the card payment, such as Stripe or PayPal.

| Service | What it takes | Kind of giving | Setting it up needs |
|---|---|---|---|
| **GitHub Sponsors** | Nothing from sponsors' personal accounts. Up to 6% from organisations (3% card processing + 3% GitHub), and invoiced organisations skip the 3% card fee ([GitHub Docs: Sponsorships, fees and taxes](https://docs.github.com/en/sponsors/sponsoring-open-source-contributors/about-sponsorships-fees-and-taxes)) | Up to 10 monthly and 10 one-time tiers ([GitHub Docs: tier details](https://github.com/github/docs/blob/main/data/reusables/sponsors/tier-details.md)) | Living in a supported region; contact details; a payout to a bank account (through Stripe) or a fiscal host; a US tax form (W-9 or W-8BEN); two-factor sign-in on GitHub; GitHub reviews the application ([GitHub Docs: Setting up Sponsors for a personal account](https://docs.github.com/en/sponsors/receiving-sponsorships-through-github-sponsors/setting-up-github-sponsors-for-your-personal-account)) |
| **Buy Me a Coffee** | "5% platform fee per transaction", plus Stripe's 2.9% + $0.30 a payment and 0.5% on each payout; +1% for payments from outside the US, +0.5% on subscriptions; no monthly fee ([Buy Me a Coffee help: how to calculate charges](https://help.buymeacoffee.com/en/articles/8105744-how-to-calculate-charges-on-your-payment)) | One-time "coffees", memberships | An account paid out through Stripe (same page) |
| **Ko-fi** | Free plan: 0% on one-time tips, 5% on memberships, monthly tips, shop sales and commissions. Ko-fi Gold ($12 a month) makes them all 0%. PayPal's or Stripe's fees on top in every case ([Ko-fi help: Does Ko-fi take a fee?](https://help.ko-fi.com/hc/en-us/articles/360002506494-Does-Ko-fi-take-a-fee), [What is Ko-fi Gold?](https://help.ko-fi.com/hc/en-us/articles/360005506873-What-is-Ko-fi-Gold)) | One-time tips, memberships | An account linked to PayPal or Stripe |
| **Liberapay** | "Liberapay does not take a cut of payments"; it runs on donations to itself. Processor fees have averaged about 3% through Stripe and 5.1% through PayPal ([Liberapay FAQ](https://liberapay.com/about/faq)) | Recurring; "One-time donations aren't properly supported yet" (same page) | A Stripe or PayPal account; money goes straight to it (same page). The US and many other countries are fully supported ([Liberapay: Global](https://liberapay.com/about/global)) |
| **Open Collective** (through Open Source Collective, its usual host for open-source projects) | A fixed 10% host fee on money coming in, plus processor fees; nothing else ([OSC: Fees](https://docs.oscollective.org/welcome-and-introduction-to-osc/fees.md)) | One-time or recurring, to the project rather than a person | The project "must be hosted under an organizational repository, not a personal account", should show recent activity or real use, and should have two or more admins when possible ([OSC: Acceptance criteria](https://docs.oscollective.org/interested-in-joining-osc/acceptance-criteria.md)) |

Ko-fi's help centre refused to be read by a program, so its figures above are as its own pages state them in search results. Check them before signing up.

A **fiscal host** is an organisation that holds and pays out money on a project's behalf. Open Collective needs one, and GitHub Sponsors can use one.

**For creel:**

- **Open Collective doesn't fit yet.** creel is under a personal account, so it fails Open Source Collective's first criterion.
- **GitHub Sponsors is the cheapest.** It takes nothing from individual sponsors, but it takes the most setting up.
- **Ko-fi or Buy Me a Coffee suit small one-off "thanks".** Ko-fi takes 0% on those; Buy Me a Coffee takes 5%.

### How each button goes into a README

Each is a picture wrapped in a link. Replace `YOUR-NAME` with the account's name on that service.

- **GitHub Sponsors.** GitHub gives no README picture. Projects use a shields.io badge: Uptime Kuma shows its sponsor count with `github/sponsors/USER` ([README](https://github.com/louislam/uptime-kuma)). Or use a fixed one:

  ```markdown
  [![Sponsor](https://img.shields.io/badge/Sponsor-%E2%9D%A4-db61a2?logo=githubsponsors&logoColor=white)](https://github.com/sponsors/bennyp3333)
  ```

- **Ko-fi.** The button code comes from Ko-fi's Buttons & Widgets page in the account. The small README button many projects use is a picture Ko-fi hosts (checked: it loads):

  ```markdown
  [![Support me on Ko-fi](https://ko-fi.com/img/githubbutton_sm.svg)](https://ko-fi.com/YOUR-NAME)
  ```

- **Buy Me a Coffee.** The button code comes from the account's Buttons & Graphics section. A plain picture link works in a README (its button picture, checked: it loads):

  ```markdown
  [![Buy me a coffee](https://cdn.buymeacoffee.com/buttons/v2/default-yellow.png)](https://buymeacoffee.com/YOUR-NAME)
  ```

- **Liberapay.** This is the code its own widgets page gives ([Liberapay source: widgets page](https://github.com/liberapay/liberapay.com/blob/master/www/%25username/widgets/index.html.spt)):

  ```html
  <a href="https://liberapay.com/YOUR-NAME/donate"><img alt="Donate using Liberapay" src="https://liberapay.com/assets/widgets/donate.svg"></a>
  ```

- **Open Collective.** Use `color=white` or `color=blue` ([Open Collective docs: donation buttons, badges and banners](https://documentation.opencollective.com/collectives/raising-money/adding-donation-buttons-badges-and-banners)):

  ```markdown
  [![Donate](https://opencollective.com/YOURCOLLECTIVE/donate/button@2x.png?color=blue)](https://opencollective.com/YOURCOLLECTIVE/donate)
  ```

### GitHub's `FUNDING.yml` and the repo's Sponsor button

GitHub can show a **Sponsor** button (a heart) at the top of the repository page, which opens a list of the funding links ([GitHub Docs: Displaying a sponsor button](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/displaying-a-sponsor-button-in-your-repository)).

- **Turning it on:** a repository admin ticks **Sponsorships** under Settings › General › Features, then adds `.github/FUNDING.yml` on the default branch (same page).
  - **YAML** is a simple "key: value" text format.
- **Keys** (same page): `github`, `buy_me_a_coffee`, `ko_fi`, `liberapay`, `open_collective`, `patreon`, `polar`, `thanks_dev`, `tidelift`, `issuehunt`, `community_bridge` and `custom` (any web address).
- **Limits:** one name per outside service, up to four custom addresses, and one organisation plus up to four people for GitHub Sponsors (same page).
- **A file for creel**, once the accounts exist:

  ```yaml
  # .github/FUNDING.yml
  github: bennyp3333          # once GitHub Sponsors approves the profile
  ko_fi: YOUR-NAME            # and/or buy_me_a_coffee: YOUR-NAME, liberapay: YOUR-NAME
  ```

- **It never reaches anglers' sites.** `FUNDING.yml` isn't in `creel.zip`: `bin/build-zip.sh` ships only a fixed list of files and folders (line 15: `creel.php uninstall.php includes blocks templates patterns build data languages readme.txt LICENSE`).

### Rules on donation links

- **GitHub allows them.** Its Acceptable Use Policies say: "You may include static images, links, and promotional text in the README documents or project description sections associated with your Account, but they must be related to the project you are hosting on GitHub." They also forbid advertising in other people's repositories, such as "monetized or excessive bulk content in issues" ([GitHub Acceptable Use Policies, §10 Advertising on GitHub](https://docs.github.com/en/site-policy/acceptable-use-policies/github-acceptable-use-policies#10-advertising-on-github)).
- **WordPress.org's `readme.txt` has a `Donate link:` header.** It is "(OPTIONAL) Makes a 'Donate to this plugin' link in the sidebar" of the plugin's directory page; "If there is no link, nothing shows up" ([WordPress plugin handbook: How your readme.txt works](https://developer.wordpress.org/plugins/wordpress-org/how-your-readme-txt-works/)).
  - **No guideline forbids a donation link.** WordPress.org's guidelines don't mention donations ([Detailed Plugin Guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/)).
  - **The guidelines nearest to the subject:**
    - **10:** no links or credits on the visitor-facing site without the user opting in.
    - **11:** no hijacking the admin dashboard. "Upgrade prompts, notices, alerts, and the like must be limited in scope and used sparingly", and "Advertising within the WordPress dashboard should be avoided".
    - **12:** readmes "may not be used to spam". "Unnecessary affiliate links" count as spam, and affiliate links "must be disclosed".
  - **So a "please donate" notice inside wp-admin is the thing to avoid.** A link in the readmes is fine.
- **These rules bind plugins listed on WordPress.org, which creel isn't.** But creel's CI runs **Plugin Check**, WordPress.org's checker. It errors only if a `Donate link` isn't a valid web address or uses a placeholder domain such as example.com ([Plugin Check source: `check_for_donate_link()`](https://github.com/WordPress/plugin-check/blob/trunk/includes/Checker/Checks/Plugin_Repo/Plugin_Readme_Check.php); [placeholder list](https://github.com/WordPress/plugin-check/blob/trunk/includes/Traits/URL_Utils.php)).
- **A `Donate link` in creel's `readme.txt` would show nowhere today.**
  - WordPress's own "View details" window shows "Donate to this plugin »" only when the plugin's information includes `donate_link` ([wordpress-develop: plugin-install.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-admin/includes/plugin-install.php)).
  - creel's updater answers that window itself, with only a `changelog` section (`includes/class-updater.php`, `Updater::describe()`).

---

## 3. Screenshots

### How well-regarded READMEs show the project

- **One hero picture near the top.** A **hero** is the one big picture a reader sees first.
  - Uptime Kuma: one dashboard screenshot under the badges, at `width="700"`.
  - Actual Budget: opens with a single `demo.png`.
  - Immich and Linkwarden: a composed picture of several screens near the top.
  - Sources: [Uptime Kuma](https://github.com/louislam/uptime-kuma), [Actual Budget](https://github.com/actualbudget/actual), [Immich](https://github.com/immich-app/immich), [Linkwarden](https://github.com/linkwarden/linkwarden).
- **A few feature shots, each with a caption.**
  - Distributor puts three 600-px-wide shots in its overview, each with a sentence of **alt text**: the description screen readers read out instead of the picture.
  - Its fuller set follows at `width="300"` ([Distributor README](https://github.com/10up/distributor)).
- **A "More screenshots" section lower down.** Uptime Kuma's shows the light theme, a status page, settings and a notification, at widths 400 to 512 ([README](https://github.com/louislam/uptime-kuma)).
- **Phones shown separately.** Linkwarden has a section with one picture of its app on three devices ([README](https://github.com/linkwarden/linkwarden)).
- **Light and dark pairs only where the app has a dark mode.**
  - Paperless-ngx uses `<picture>` to show its documents screen dark to dark-theme readers ([README](https://github.com/paperless-ngx/paperless-ngx)).
  - creel's site takes its look from the angler's theme, and wp-admin has no dark mode of its own. So single pictures will do.
- **WordPress plugins often reuse their WordPress.org pictures.**
  - Query Monitor floats its icon right and shows `.wordpress-org/screenshot-2.png` ([README](https://github.com/johnbillion/query-monitor)).
  - Two Factor shows its `.wordpress-org/` banner ([README](https://github.com/WordPress/two-factor)).
  - Distributor keeps its shots in `.github/screenshots/` ([README](https://github.com/10up/distributor)).
- **GIFs are rare in these READMEs.** None of the READMEs above uses an animated GIF to show the app working (checked). Linkwarden's only GIF is a "star us" animation.
- **A collapsible gallery keeps a long set out of the way.** GitHub supports `<details>` and `<summary>`: everything inside stays folded until the reader clicks, pictures included ([GitHub Docs: Organizing information with collapsed sections](https://docs.github.com/en/get-started/writing-on-github/working-with-advanced-formatting/organizing-information-with-collapsed-sections)).

### Sizes and formats that render well on GitHub

- **Formats:**
  - GitHub lists PNG, GIF, JPEG and SVG for pictures ([GitHub Docs: Attaching files](https://docs.github.com/en/get-started/writing-on-github/working-with-advanced-formatting/attaching-files)). WebP isn't on the list, so stick to these.
  - **PNG** keeps text and flat colours crisp; it suits wp-admin screens.
  - **JPEG** is far smaller for photo-heavy pages; it suits a catch page full of fish photos, or an aerial base map.
- **Width:**
  - GitHub shrinks a wide picture to fit the README column (`max-width: 100%` in GitHub's Markdown styles, [Primer CSS](https://github.com/primer/css/blob/main/src/markdown/images.scss)). GitHub doesn't publish the column's width; on a computer it's under 1,000 px.
  - A shot about twice the width it's shown at stays sharp on high-density ("retina") screens.
  - Set the shown width with `<img width="…">`, as Uptime Kuma (700) and Distributor (600, 300) do.
- **Real examples** (sizes checked):

  | Project | Shot | Pixels | File size |
  |---|---|---|---|
  | Distributor | feature shot | 1920 × 1080 | 190 KB |
  | Query Monitor | screenshot | 2272 × 1062 | 37 KB (a PNG reduced to a palette of colours) |
  | Immich | composed hero | 1802 × 1118 | 1.9 MB |
  | Paperless-ngx | documents screen | 3824 × 2786 | 1.5 MB |

- **File-size limits:**
  - **Uploaded attachments:** 10 MB for a picture or GIF ([GitHub Docs: Attaching files](https://docs.github.com/en/get-started/writing-on-github/working-with-advanced-formatting/attaching-files)).
  - **Files in the repo:** Git warns above 50 MiB, GitHub blocks above 100 MiB, and the browser upload stops at 25 MiB ([GitHub Docs: About large files](https://docs.github.com/en/repositories/working-with-files/managing-large-files/about-large-files-on-github); [values](https://github.com/github/docs/blob/main/data/variables/large_files.yml)).
  - **Text:** GitHub cuts off a README's content after 500 KiB ([GitHub Docs: About READMEs](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/about-readmes)). That counts the text, not the pictures.
- **For creel, keep the set small: a few MB in all.**
  - The install script starts with `git clone --depth 1 --branch <tag>` (README "On a machine of its own"). That downloads every file in the tagged commit, screenshots included.
  - They never reach `creel.zip`, which ships only the listed files (`bin/build-zip.sh`).

### Where the picture files are kept

| Where | Who does it | For | Against |
|---|---|---|---|
| **In the repo, e.g. `docs/screenshots/` or `.github/screenshots/`**, linked by relative path | Distributor (`.github/screenshots/`), Paperless-ngx (`docs/assets/screenshots/`), Linkwarden (`assets/`) | Reviewed in pull requests like any change; kept with the version they show; relative paths work on every branch ([GitHub Docs: Images](https://docs.github.com/en/get-started/writing-on-github/getting-started-with-writing-and-formatting-on-github/basic-writing-and-formatting-syntax#images)) | Adds to every clone |
| **In `.wordpress-org/`** | Query Monitor, Two Factor | The folder a common deploy tool copies to WordPress.org's `assets/` ([10up's WordPress.org deploy action](https://github.com/10up/action-wordpress-plugin-deploy)), so one set serves both | Only useful if creel is ever listed on WordPress.org |
| **Uploaded to GitHub** (dragged into the web editor; a `github.com/user-attachments/…` address) | Uptime Kuma | Nothing added to the repo | Not versioned or reviewed. Taking one down means asking GitHub Support ([GitHub Docs: About anonymized URLs](https://docs.github.com/en/authentication/keeping-your-account-and-data-secure/about-anonymized-urls#removing-github-hosted-attachments)) |
| **As release files** | (none of the examples) | Nothing added to the repo | Shows in every release's download list beside `creel.zip`; the pictures change per release |

The README itself may sit in the repo root, `.github/` or `docs/`; GitHub picks `.github/` first, then the root, then `docs/` ([GitHub Docs: About READMEs](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/about-readmes)). creel's stays in the root.

### WordPress's `readme.txt` `== Screenshots ==` section

- **The format:** a numbered list. Line 1 is the caption of `screenshot-1.png` (or `.jpg`, `.jpeg`, `.gif`), line 2 of `screenshot-2`, and so on ([WordPress.org's sample readme.txt](https://wordpress.org/plugins/readme.txt)):

  ```text
  == Screenshots ==

  1. This screen shot description corresponds to screenshot-1.(png|jpg|jpeg|gif). Screenshots are stored in the /assets directory.
  2. This is the second screen shot
  ```

- **The pictures** ([WordPress plugin handbook: Plugin assets](https://developer.wordpress.org/plugins/wordpress-org/plugin-assets/)):
  - They go in the `assets` folder of the plugin's WordPress.org SVN repository, not in the plugin.
  - Names must be lowercase, PNG or JPG.
  - 10 MB at most, "but as always, the smaller the better".
  - They must be stored there: "Links to external files won't work".
  - The handbook gives no recommended dimensions.
  - A translated set can be named `screenshot-1-de.png`.
- **For creel, it would show nowhere.**
  - Only WordPress.org reads the section, and creel isn't listed there.
  - WordPress's "View details" window has a Screenshots tab ([plugin-install.php](https://github.com/WordPress/wordpress-develop/blob/trunk/src/wp-admin/includes/plugin-install.php)). But creel's updater fills that window with a changelog only (`Updater::describe()`).
  - Plugin Check reads the section but doesn't check it ([Parser.php](https://github.com/WordPress/plugin-check/blob/trunk/includes/Lib/Readme/Parser.php)).
  - **So leave it out of `readme.txt` unless creel is listed on WordPress.org.** Showing the shots in "View details" would be a later updater change.

### The social preview picture

A related extra: Settings › General › Social preview sets the picture shown when the repo's link is shared in chats and social sites. It should be PNG, JPG or GIF under 1 MB, at least 640 × 320, best 1280 × 640 ([GitHub Docs: Customizing your repository's social media preview](https://docs.github.com/en/repositories/managing-your-repositorys-settings-and-features/customizing-your-repository/customizing-your-repositorys-social-media-preview)). A crop of the hero shot works.

---

## 4. A shot list for creel

Terms are the glossary's (`GLOSSARY.md`).

### Before shooting

- **Use the two-column page layouts.** The catch and fishing session pages are being redesigned to set their blocks in two columns on a computer (#184's resolution). Take those shots once that's built.
  - **Reset the catch page layout on the dev site first.** Its catch layout is a Site Editor copy, which hides creel's changed layout until it's Reset in the Site Editor (`docs/agents/OVERVIEW.md`, Gotchas).
- **Window size:**
  - **Computer shots:** a browser window about **1440 × 900**. Two columns need 1024 px or more, and they only reach their full width (about 616 px each) above about 1330 px (#184).
  - **Phone shots:** about **390 × 844**, a common phone size.
  - Take both at 2× or 3× pixel density. Shrink computer shots to about 1600–2000 px wide for the repo.
- **Made-up data only; the repo is public** (#186; OVERVIEW Gotchas):
  - **Positions:** at a made-up place, never one the owner fishes.
  - **Photos:** made-up, or public-domain or CC0 fish photos credited as their licence asks. Never the owner's own: the map's Notes keep them out of the repo.
  - **Gear:** made-up shop links, no real affiliate IDs.
  - **People:** no real names in comments or likes.
- **Fill the journal so every feature has something to show:**
  - a few dozen catches across 6–10 species, with one **personal best** (the trophy ribbon) and a few **size estimates** (the greyed "~");
  - **conditions** found, and a location with a **gauge**;
  - two or three **fishing sessions**, one with a **long story**;
  - **combos** and **baits** with **catch counts**, and one **affiliate link**, so the **disclosure** shows;
  - a **post** with a **Catch list**, **Map** and **Gear card**.
- **Which device:** computer for wp-admin screens and two-column pages; phone where the site is most often read or where one column reads better.
- **Writing each shot down:** give each a one-sentence caption, and alt text saying what's in it.

### Core set for the README (6 shots)

In the order they'd appear:

| # | Shot | What it shows | Why it earns its place | Device |
|---|---|---|---|---|
| 1 | **A catch's page** (the hero) | Two columns. Left: **Photos & videos** (the strip), **Notes**, **Map** at the catch's position. Right: the **made title** ("Smallmouth Bass · 17.25 in"), **Catch facts** with the personal-best ribbon and a size estimate, **Conditions** (sky, wind, pressure, moon, sun stage, water from a gauge), **Gear used** with a **shop link** and disclosure, its **Fishing session**. **Like** and comments below | It's creel in one picture: one fish and everything creel records and publishes about it | Computer |
| 2 | **A fishing session's page with a long story** | Left: the title, **Session details** and the **story** with photos placed in it. Right: **Map**, **Conditions** and the **Catch list** three across | Shows creel is a journal: catches grouped into a day, told in the angler's words | Computer |
| 3 | **The Map page** | An **overview map** of every catch: shaded **map squares** filling the window under the site's header, the Catches page's filters over it, one square's popup open with its catches and "See all N in the list" | The most striking picture, and it shows **location privacy** at a glance: squares, never positions | Computer |
| 4 | **Two phone shots side by side**: a catch's page, and the **Stats page** | The catch page in one column; Stats' totals card, the graph by month and each species with its best fish | Proves the site works on a phone, where most visitors read it. Stats is the "my season in numbers" picture | Phone ×2 |
| 5 | **Photo import** (Catches › Import photos) | A batch of photos becoming catches: dates, times and positions read from the photos, each with a **suggested location**, species being picked, a new fishing session made from them | The quickest way to fill a journal, and what sets creel apart from a blog: it fills itself in from the photos | Computer (a short GIF or video of it is optional) |
| 6 | **The catch editor** | **Species** picked from the species list, **size** with its estimate, **Kept or released**, **conditions** found with one **correction**, gear brought by **carry-over**, the **private note** | Shows what the angler records, and how little they type | Computer |

Shots 1 to 4 are the site and 5 and 6 are wp-admin, which covers what the owner asked for: "some of the frontend and some of the wpadmin stuff". To keep to four, drop 6, then 2.

### A fuller gallery (in a folded `<details>` section, or a `docs/screenshots.md` page)

In order, site first, then wp-admin:

| # | Shot | What it shows | Device |
|---|---|---|---|
| 7 | **Journal home** | The landscape photo behind the site's title, **featured catches**, the latest four fishing sessions, links to the Catches, Sessions, Map and Stats pages, **menu icons** in the menu | Computer |
| 8 | **The Catches page** | Photo cards, filters set (species, year, sun stage), sorted **Biggest**, with Load more | Computer |
| 9 | **The Catches page as rows** | The same, filtered to one species, as rows | Phone |
| 10 | **The Gear page** | Combos with their parts, baits and **terminal tackle** with catch counts, a shop link marked "(paid link)" and the disclosure | Computer |
| 11 | **A species' page** | **Species details**, its map, the Catch list of that species | Computer |
| 12 | **A fishing session's page without a long story** | The other layout: title, details, short notes and the Catch list on the left; Conditions and Map on the right | Computer |
| 13 | **The Sessions page** | **Session list** cards: cover, date, location, how many catches of which species | Computer or phone |
| 14 | **The photo viewer** | A photo full-screen with its count, opened from a catch's page | Phone |
| 15 | **A post** | A season recap with a Catch list, a Map and a **Gear card** in it | Computer |
| 16 | **Finish catches** (Catches › Finish catches) | Unpublished catches waiting to be filled in, the count bubble on the menu, "Publish all ready" | Computer |
| 17 | **The session editor** | The story being written, with a catch's photo placed from Add Media | Computer |
| 18 | **The gear editor** | A combo's rod, reel and line; shop links with the affiliate tick | Computer |
| 19 | **Settings › creel: Privacy and Maps** | The site's **privacy level** and **exact period**; the map look (base map, colours, Bolder blue water) with its live preview | Computer |
| 20 | **Settings › creel: Look** | **Icon style**, icon colour and **ribbon colour** | Computer |
| 21 | **The private map** (Catches › Private map) | Every catch at its exact position, near ones merged into numbered bubbles. Made-up positions only | Computer |
| 22 | **Catches › Locations** | The list with its Privacy level column; a location's screen with its **Gauge** picked; Merge into | Computer |
| 23 | **Catches › Species** | Add species, Merge into, "Also called" | Computer |
| 24 | **A creel block in the Site Editor** | The Catch list block's sidebar: picks, card layout, **card style** | Computer |

### README layout with slots

This is a place to start; the picture files don't exist yet. The pictures sit in `docs/screenshots/`, named by what they show, and stay out of `creel.zip`.

```markdown
# creel
An open-source, self-hosted fishing journal for WordPress. …

<!-- badges: see part 1 -->

<a href="docs/screenshots/catch-page.jpg"><img src="docs/screenshots/catch-page.jpg" width="800" alt="A catch's page: photos, notes and a map on the left; the catch's size, conditions and gear on the right."></a>

## A look around

<img src="docs/screenshots/session-page.jpg" width="800" alt="…">
<img src="docs/screenshots/map-page.jpg" width="800" alt="…">

<p>
  <img src="docs/screenshots/phone-catch.png" width="260" alt="…">
  <img src="docs/screenshots/phone-stats.png" width="260" alt="…">
</p>

<img src="docs/screenshots/photo-import.png" width="800" alt="…">
<img src="docs/screenshots/catch-editor.png" width="800" alt="…">

<details>
<summary>More screenshots</summary>

<!-- shots 7 to 24, width="400" each -->

</details>

## Installing
…

## Supporting creel
<!-- Sponsor badge and/or Ko-fi button: see part 2 -->
```

---

## Recommendation

- **Badges:**
  - Show the six in part 1: CI (GitHub's own, `event=push`), latest release, licence (fixed, "GPL-2.0-or-later"), WordPress 7.0+, PHP 8.2+, and stars (`style=flat`).
  - Add downloads after the first release.
  - None needs an account. On GitHub none sends visitors' details to anyone but GitHub.
- **Support:**
  - Start with GitHub Sponsors: no fee from individual sponsors, and its Sponsor button comes from `.github/FUNDING.yml`.
  - Add Ko-fi as well if one-off tips are wanted.
  - Put one Sponsor badge (and a Ko-fi button) in a short "Supporting creel" section near the end, not in the top row.
  - Leave Open Collective until creel has an organisation account.
  - No donation notice in wp-admin. A `Donate link:` in `readme.txt` is optional and shows nowhere until creel is on WordPress.org or the updater passes it on.
- **Screenshots:**
  - Six core shots in `docs/screenshots/`, about 800 px wide on the page and twice that in the file. JPEG for photo-heavy pages, PNG for wp-admin.
  - A folded gallery for the rest.
  - Under a few MB in all, since the install script clones the repo.
  - Skip `== Screenshots ==` in `readme.txt` until a WordPress.org listing.
  - Take the catch and session shots after #184's two columns are built, with the dev site's catch layout Reset first.
