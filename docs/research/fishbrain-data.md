# What can be got out of a Fishbrain account, and by what route?

Research for ticket #2. Researched 2026-12-10 from public sources only: Fishbrain's terms, privacy policy, help centre, blog, security page and public GitHub repos, plus third-party public code. Nothing here came from logging in to Fishbrain or calling its API. Each claim cites a source tag (`[S1]` and so on), listed under [Sources](#sources).

## Answer

**Bottom line**

- **There is no self-serve export.** Fishbrain has no "download your data" button, in the app or on the web, and no CSV export. The help centre has no article on exporting, and the delete-account steps offer no way to download first [S5][S20].
- **There is no public API.** Fishbrain runs a private GraphQL backend at `rutilus.fishbrain.com` for its own apps and website. It has no developer docs, no API keys for outsiders, and no partner programme [S25][S27][S32][S34].
- **The one official route is a written data request.** Fishbrain's privacy policy gives every user a right of access and a right to data portability "in a portable and machine-readable format". You ask by emailing `support@fishbrain.com`, and Fishbrain promises a reply "within 30 days of receipt of your request and sufficient evidence of ID" [S2]. Fishbrain's guidelines, in a passage for EU users, say these requests cover "your personal data **and fishing logs**" [S4]. Fishbrain does not say what format comes back, or whether photos are included.
- **The terms forbid automated access.** They forbid robots, scrapers and "other automated means or interface to access the Services, gather or extract data". They forbid third-party apps that interact with the Services without written consent, reverse engineering, and access "by any means other than through the interfaces that are provided by Fishbrain". They also forbid copying, archiving or downloading "any part of our Services or content". They grant no right to export your own content [S1 §3, §11]. Fishbrain may terminate an account for breaching the terms, and termination may include deleting your Content [S1 §6].
- **No trustworthy open-source exporter exists.** The only public code that talks to Fishbrain's data is `davemfish/fishbrain_query`. It scrapes *public* catches in a map area for research, not your own account. It has 0 stars and no licence, and its last commit was May 2025 [S32]. It is still useful as evidence of which fields Fishbrain stores per catch.

**Recommendation for the extraction tool**

1. **Route: the official data request, sent now.** The owner emails `support@fishbrain.com` asking for access and portability of all their data. The email should list the fields and media they want (see [section 4](#4-fields-and-photos-by-route)) and ask for original-resolution photos and a machine-readable format such as JSON or CSV. This is the only route that complies with the terms, and it is on the critical path: the reply can take 30 days or more.
2. **The "extraction tool" should be an offline converter, not a client for Fishbrain's API.** It reads whatever Fishbrain sends back and writes creel's import format. It makes **no network calls to Fishbrain**. Its input format can't be fixed until the export arrives, so the spec should leave the parser pluggable and pin down only the output side, which is creel's import schema.
3. **Rebuild the photos from the owner's own originals where possible.** Fishbrain catch photos are picked from the phone's photo library, and Fishbrain removes EXIF data (embedded time and location) from the images it serves [S7][S12]. A converter that matches each catch to its original photo by timestamp would recover full resolution and EXIF metadata, whatever Fishbrain sends.
4. **Don't build a GraphQL client or scraper.** It would break terms §3 and §11. It would also risk account termination, and §6 allows Fishbrain to delete the account's content on termination, which would destroy the data being rescued [S1].
5. **Fallback if the export is incomplete: the owner captures their own browser traffic.** The owner browses their own catches on fishbrain.com and saves a HAR file (a recording of the page traffic) from the browser's developer tools. The converter then parses that file offline. This sends no extra traffic to Fishbrain, but it is still not clean under the §3 wording "copy … archive, download". Whether to use it is the owner's call. HAR files contain session tokens, so the tool must strip them and never store or commit them.

## 1. Official routes

### 1.1 In-app or web "download your data": none

- The help centre has 11 sections, including "Account & Login Settings", "Your Profile", "Catches & Tackle box" and "Fishbrain Web". None has an article on exporting or downloading data [S5]. A search of the help centre for "export" returns 25 fuzzy matches about maps, Pro and gear. None is about data export. Searches for "copy of my data" and "backup" return nothing relevant either [S5].
- The account-deletion article explains how to delete "all user data connected to it" and warns that deletion "is irreversible". It mentions no export step [S20].
- Fishbrain's logbook feature page describes the logbook as "tied to your Fishbrain account, not a single device". That means syncing, not export. It says nothing about CSV, download or backup [S37].
- Neither the free nor the Pro plan includes an export feature. Pro adds statistics, private notes, custom gear, waypoints and so on, but no export [S21].
- The website can show your catches: "Click on your username to access an overview of your posts and catches" [S18]. It cannot log catches ("Our website does not include this feature yet") [S7], and it mainly offers the map and the Pro overview [S19].

### 1.2 Data access and portability request: the official route

**What Fishbrain's own documents promise**

- Privacy policy §2, "Your Data Protection Rights at Fishbrain", is written to all users with no jurisdiction limit [S2]:
  - "Right of access: You have a right to know what information we hold about you and to have the information communicated to you. In case you want to exercise this right, please contact us at support@fishbrain.com and let us know what information you would like to receive."
  - "Data Portability: You have the right to receive your personal data in a portable and machine-readable format."
  - Deadline: "We will try to respond to any request as soon as possible, but we will always do so within 30 days of receipt of your request and sufficient evidence of ID."
  - Caveat: "we may not be able to provide all the information you ask for … including if the information includes personal data about another person".
- The community guidelines (dated 1 Oct 2025, also copied in the help centre) are written for EU users who lose access because of regional withdrawal. They say [S4]:
  - "Right to data access: You can request access to your personal data and fishing logs before service termination"
  - "Right to data portability: You can request your data in a portable format to transfer to another service"
  - "Contact us at support@fishbrain.com with "EU Consumer Rights" in the subject line" and "We will respond within 30 days as required by EU law".
- The privacy policy lists "Content Information" among the data collected: "content you create on our Services … and the metadata that is provided with the content". It also lists "Camera and Photos" and "Location Information", including precise GPS location [S2 §3]. Retention covers "content created by you such as posts, photos, and videos (and associated location information)" [S2 §8].
- For general support questions, the terms say "We generally respond to support requests within 10-14 days" [S1 §18].
- No web form or in-app request flow is documented. The route is email, or the live chat on fishbrain.com [S2][S20].

**Who the request goes to**

- Fishbrain AB (Sweden, Reg. No 556796-5370) provides the app and website. Fishbrain Inc. (Delaware) runs only the Shop [S1 preamble][S2 §1].
- For EU, EEA and UK users, the privacy policy names Fishbrain AB as the GDPR controller [S2 §13].
- The terms are governed by Swedish law, except for the Shop [S1 §16].

**What the law adds, depending on the owner's jurisdiction** (not legal advice)

- **GDPR.** Art. 15(3) entitles you to "a copy of the personal data undergoing processing", in "a commonly used electronic form" if you ask electronically. Art. 20(1) gives portability "in a structured, commonly used and machine-readable format" for data you *provided*, where processing rests on consent or contract and is automated. Art. 12(3) sets the deadline: one month, extendable by two more for complex requests. Art. 15(4) says the copy must not adversely affect others, so photos or comments involving other people may be withheld [S35].
  - Art. 3(1) applies the GDPR to processing "in the context of the activities of an establishment of a controller … in the Union, regardless of whether the processing takes place in the Union or not" [S35]. Fishbrain AB is Swedish, so there is a reasonable argument that the GDPR covers non-EU users of the app too. That is an inference, not a settled point.
- **CCPA (California).** A business must answer a right-to-know request within 45 days, extendable once by 45 more. It must deliver the data "in a readily useable format that allows the consumer to transmit this information". A consumer may ask for data older than 12 months, but only for data "collected on or after January 1, 2022" [S36]. Two-plus years of catches fall inside that window.
- **Other US state laws.** Fishbrain's US notice lists the California, Colorado, Connecticut, Virginia and Utah laws [S3]. The public text of the notice gives no separate procedure for using these rights; it points back to the main privacy policy, whose route is the support email [S3].
- **What the request route probably yields.**
  - Under Art. 20 at least, the owner's own inputs fall in scope: catches, photos, captions, notes, gear choices and locations.
  - Derived data, such as weather Fishbrain attached to a catch, is arguably outside Art. 20 but inside the Art. 15 copy.
  - Nothing public describes what Fishbrain actually sends: the file format, whether photos are included or at what resolution, or how long it takes in practice. No forum or Reddit report of a completed Fishbrain request turned up.

### 1.3 Public API: none

- No developer portal or API documentation exists. A third-party API catalogue (API Evangelist, scored 2026-10-17) concludes that Fishbrain "exposes no public developer API — api.fishbrain.com is a private backend for the iOS/Android apps" [S34].
- Fishbrain's public GitHub organisation holds libraries, lint configs and an engineering blog. It has no API client or schema [S31].
- `fishbrain/omniauth-fishbrain` is an OAuth2 sign-in plugin for Fishbrain accounts. Its examples use an AWS Cognito user pool and point at Fishbrain's own staging accounts service, and it has been archived since 2023 [S30]. It is plumbing for Fishbrain's own services, not a public API.
- The terms require Fishbrain's written consent for any "third-party applications that interact with the Services" [S1 §3].

## 2. How the web app serves your catches

All of this is inferred from public sources, not from inspecting a logged-in session.

- **The website.** fishbrain.com is a Next.js web app [S29]. Fishbrain's engineers have written about loading "our posts and our feed" through GraphQL queries, with `Post`, `User` and `edges`/`node` pagination [S27].
- **The API host.** Fishbrain's bug-bounty page lists `rutilus.fishbrain.com` among its production hosts, alongside `fishbrain.com`, `ornatus.fishbrain.com` and others [S25]. Two independent public repos record using `https://rutilus.fishbrain.com/graphql` as the GraphQL endpoint [S32][S33]. One of them states that the endpoint was "publicly reachable … with unauthenticated, read-only queries" as of 2026-09-17, for public, aggregated data [S33].
- **Page paths.** `robots.txt` blocks crawlers from `/catches/`, `/trips/`, `/posts/` and `/waypoints/` [S26]. That suggests each catch, trip and post has its own page on the web app.
- **The data model visible in public code** [S32]:
  - A **Catch** links to species, fishing water, fishing method, user and weather reading.
  - A **Post** carries the text, images, video, gear ("product units"), comments, likes and an optional **trip**.
  - Images are requested at a chosen `width`/`height`/`croppingStrategy` and return `url`, `width` and `height`.
  - Fishbrain resizes user images on request with Thumbor, an image-resizing server [S28].
- **Is automated extraction from your own logged-in account feasible?** Technically, probably yes: the same GraphQL API that serves the website would serve the owner's catches to the owner's session. It was not tested, by design. Under the terms, it is forbidden (see [section 3](#3-what-the-terms-say)). Nobody has published a tool that does it.

## 3. What the terms say

Terms of Service, last updated 3 June 2025 (previous version 5 March 2024) [S1].

**Automated access.** §3 "Use of the services", User conduct:

> You will not use any robot, spider, crawler, scraper, or other automated means or interface to access the Services, gather or extract data, or collect any personal or other information (such as User name and e-mail address) regarding users of our Services;

> You will not decompile, disassemble or reverse engineer the Services or attempt to extract the source code of software that is part of the Services, or circumvent, deactivate or otherwise interfere with any technological measure or security-related feature of the Services;

> You will not copy, modify, distribute, sell, archive, download, upload, syndicate, broadcast, perform, display, make available, or lease any part of our Services or content;

> You will not use or develop any third-party applications that interact with the Services or other users' content or information without our written consent;

**Interfaces.** §11 "Intellectual property":

> You agree not to access the Services by any means other than through the interfaces that are provided by Fishbrain.

**Your own content**

- §2 has no clause saying users keep ownership of their content, and no clause giving a right to export it. Users grant Fishbrain an "unlimited, non-exclusive, irrevocable, worldwide, perpetual, royalty-free, fully sublicensable and fully transferable" licence to their Content. They waive moral rights, and Content is "non-confidential and non-proprietary" as between user and Fishbrain [S1 §2].
- The licence is *non-exclusive*, so the owner is still free to reuse their own photos and records elsewhere.
- Users must use the Services "for your own private, personal purposes only" [S1 §3]. A personal journal fits that.

**Termination**

- Fishbrain may terminate an account "without prior notice" for breach of the terms [S1 §6].
- Termination "may include … (y) deletion of your information, files, and Content associated with your account" [S1 §6].

**Net effect**

- The terms give no contractual route to export. The privacy policy's access and portability rights, and the statutes behind them, are the only sanctioned route [S2].
- Every do-it-yourself route conflicts with the literal wording of §3. That includes a scraper, a GraphQL client and, arguably, even saving pages from the web app.

## 4. Fields and photos by route

**Key to the columns**

- **Logged in app**: what the help centre says a user can enter or what the app records.
- **Fishbrain data model**: field names in Fishbrain's GraphQL schema, as they appear in third-party queries [S32].
- **Data request**: what a request should yield. Nothing is confirmed until a real export arrives.

| Field | Logged in app | Fishbrain data model | Data request |
|---|---|---|---|
| Species | Yes, from suggestions or a list [S6][S7] | `Catch.species { externalId, displayName }` | Expected |
| Weight | Yes [S6][S7] | `Catch.weight` (units unknown) | Expected |
| Length | Yes [S6][S7] | `Catch.length` (units unknown) | Expected |
| Catch time | Date and time, editable; pre-filled from photo EXIF [S6][S12] | `caughtAtGmt`, `caughtAtLocalTimeZone`, `createdAt` | Expected |
| Coordinates | Pin set on a map, pre-filled from EXIF GPS; the owner's Catch Map shows exact positions for all their catches [S7][S12][S15] | `Catch.latitude`, `Catch.longitude`, `hasExactPosition` | Expected (owner's own exact pins) |
| Water or location name | "Fishing Water" (e.g. a lake name) [S9] | `fishingWater { externalId, displayName, latitude, longitude }` | Expected |
| Location privacy | Share Exact Spot / Share Water name / Secret Spot [S9] | `Catch.locationPrivacy` | Expected |
| Hide from feed | Toggle [S7][S9] | Not seen | Unknown |
| Photos | Several per catch [S6] | `Post.images(width, height, croppingStrategy) { url, width, height }`, resized on request [S28] | Ask for originals; may be withheld where others appear [S35 Art. 15(4)] |
| Video | Profiles hold "Trips, posts, and videos" [S13] | `Post.video { originalUrl, hlsUrl, webUrl }` | Ask explicitly |
| Caption | Yes [S6] | `Post.text.text` | Expected |
| Bait, lure and gear | "Add the bait & gear used", picked from Fishbrain's product catalogue; custom gear is Pro and iOS only [S7][S8][S11][S21] | `Post.displayProductUnits → product { displayName, brand { name } }`, plus `model` | Expected |
| Fishing method | Yes [S6][S7] | `Catch.fishingMethod { displayName }` | Expected |
| Kept or released | "Select if your catch was released" [S6][S7] | `Catch.catchAndRelease` | Expected |
| Weather and conditions | Collected automatically for every catch: time of day, moon phase, air temperature, air pressure, wind speed and direction, water temperature [S14] | `weatherAndMarineReading { airTemperature, airPressure, waterTemperature, weatherCondition, windSpeed, windDirection { degrees } }`, `moonIllumination`, `sunPosition` | Likely under Art. 15; ask explicitly |
| Private notes | Pro only, "visible only for the catch owner" [S10][S21] | Not seen in public queries | Ask explicitly |
| Trip or session | Legacy Trips feature (see [section 5](#5-trips-and-sessions)) [S13][S24] | `Post.trip { id, catches { totalCount } }` | Ask explicitly |
| Invalid-catch flag | Catches can be marked Invalid and hidden from others, but stay visible to the owner [S16] | Not seen | Ask that these are included |
| Catches logged in groups | "not shown or counted on your profile" [S17] | Unknown | Ask that these are included |
| Comments and likes | Social features | `Post.comments`, `likesCount` | Others' comments may be withheld [S2][S35] |

**Photo notes**

- Fishbrain says that when a photo is viewed or downloaded from the app or fishbrain.com, "there will be no Exif data in their version of the catch photo". The date and location are pulled out into Fishbrain's database instead [S12].
- So any photo that comes back from Fishbrain, by any route, will probably lack EXIF data. The catch record is the source for time and location.
- Fishbrain serves images resized on the fly with Thumbor [S28]. No public source says whether the full-size original is kept or whether the app shrinks photos before upload.
- Catch photos are chosen from the phone's gallery (one photo per catch in batch logging, with more added later) [S7][S22], and Fishbrain reads their EXIF data. The originals, with EXIF intact, are therefore likely to still be in the owner's photo library or cloud photo backup.

## 5. Trips and sessions

- From July 2022, Fishbrain had **Trips** as records of their own. A trip loaded "all catches made on a fishing trip into one post" and recorded its duration, per-day notes, tagged friends, trip photos and the map areas fished. Trips were stored "on your profile and logbook" [S24].
- **Trips have since been discontinued.** "Any Trips you have previously logged (and catches from those trips) are still available on your profile", under the "Posts" feed [S13]. In the data model, a post carries `trip { id, catches }` [S32].
- Today the closest thing is **batch logging**: up to 30 catches at once [S22], which "will appear together in the feed" [S13]. No public source shows a session-like record for batch-logged catches.
- **What this means for creel:** older trips may map onto creel **sessions**. Newer catches will need sessions inferred, for example by grouping catches on date and water, or created by hand.

## 6. Existing open-source tools

No open-source tool exports your own Fishbrain account. Searches covered GitHub repos, code and issues for "fishbrain" with export, scraper, api, backup, csv and download; npm; PyPI; and the web. What does exist:

| Tool | What it does | Trust and currency |
|---|---|---|
| [`davemfish/fishbrain_query`][S32] | Python script. Splits an area of interest into a grid and pulls **public** catches in each box from `rutilus.fishbrain.com/graphql`, then a second query per catch for details. Writes `catches.csv` and the raw JSON. | One author, 0 stars, **no licence** (all rights reserved, so the code can't be reused). Created Oct 2024, last commit 28 May 2025. It sends no login, so it cannot see private catches or private notes. It breaks ToS §3. Useful only as evidence of the schema; the queries may have broken since. |
| [`Bchodges42/TroutSite`][S33] (research JSON) | Stored results of unauthenticated GraphQL queries for per-water species counts, collected 2026-09-17. | A data dump, not a tool. Confirms the endpoint was still reachable in Sep 2026. Not relevant to exporting your own account. |
| [`fishbrain/omniauth-fishbrain`][S30] | Fishbrain's own OAuth2 sign-in plugin (Ruby, MIT). | Archived. Sign-in only; no data access. Not a public API. |
| Other "fishbrain"-named repos | Unrelated: flash-card apps, zebrafish simulations, a chess engine, a separate fishing PWA called Tailout, Fishbrain's lint configs [S31]. | Not relevant. |

## 7. Notes for the extraction-tool spec

- **Inputs:**
  - (a) Fishbrain's export, in a format still unknown.
  - (b) Optionally, a HAR file the owner records in their own browser, as a fallback.
  - (c) Optionally, the owner's original photo files.
- **Output:** creel's import file. The project plan already commits to CSV import and export.
- **No network access to Fishbrain.** That keeps the tool clear of ToS §3 and §11, and means it still works if the account is later deleted or Fishbrain withdraws from the owner's region. Fishbrain has already withdrawn from some regions since November 2025 [S4][S23].
- **Mapping notes:**
  - Fishbrain species have stable `externalId`s and display names, so creel's species catalogue needs a lookup by common name.
  - Fishbrain gear entries are catalogue products (brand and product name), not the owner's own items. They map onto creel **equipment**, but will need de-duplicating.
  - A Fishbrain fishing water (name plus a representative point) maps onto a creel **location**.
  - Fishbrain's three privacy levels (exact, water name only, secret) map naturally onto creel's planned public visibility and precision settings.
  - Store weather values on the record, as the project plan already says.
- **Secrets:** if the HAR fallback is used, the tool must drop cookies and authorisation headers on read and never write them out.

## Open questions

1. **What does Fishbrain actually send in reply to an access and portability request?** File format, which fields, whether photos are included and at what resolution, whether weather, gear, private notes, trips, invalid catches and catches logged in groups are covered, and how long it takes. Only sending the request will answer this.
2. **Which law should the owner cite?** GDPR, CCPA or another US state law, or only Fishbrain's own policy promise. This depends on where the owner lives, which this repo should not record. Fishbrain's §2 promise applies whatever the answer.
3. **Are the original catch photos still in the owner's phone library or cloud backup, with EXIF intact?** If so, matching on timestamps can restore full-resolution photos, whatever Fishbrain sends.
4. **What units do weight and length use** in Fishbrain's stored data: metric base units, or the user's display units?
5. **Does fishbrain.com show the owner every field** (private notes, weather, gear) on their own catch pages? This decides whether the HAR fallback could fill gaps in the official export.
6. **Is there any session-like grouping for catches batch-logged after Trips ended,** or must creel infer sessions?
7. **Which social data, if any, should creel import?** Captions seem worth keeping. Others' comments and likes probably are not, for a single-owner journal.

## Sources

Fishbrain's own documents:

- **S1**: Fishbrain, *Terms of Service*, last updated 3 June 2025. https://fishbrain.com/terms-of-service
- **S2**: Fishbrain, *Privacy policy*, last updated 3 June 2025. https://fishbrain.com/privacy
- **S3**: Fishbrain, *Regional consumer privacy notice for U.S. residents*. https://fishbrain.com/privacy/regional
- **S4**: Fishbrain, *What are Fishbrain's Guidelines?* (help centre), and the same text as the blog post *Fishbrain community guidelines*, 1 Oct 2025. https://support.fishbrain.com/hc/en-us/articles/22539035568540-What-are-Fishbrain-s-Guidelines and https://fishbrain.com/blog/fishbrain/fishbrain-community-guidelines
- **S5**: Fishbrain support, help centre home and search results for "export", "download", "copy of my data" and "backup". https://support.fishbrain.com/hc/en-us
- **S6**: *How to fill in catch details and what if some information is missing?* https://support.fishbrain.com/hc/en-us/articles/22539042874652-How-to-fill-in-catch-details-and-what-if-some-information-is-missing
- **S7**: *How do I log a catch - iOS?* https://support.fishbrain.com/hc/en-us/articles/22539021061020-How-do-I-log-a-catch-iOS
- **S8**: *How do I log a catch - Android?* https://support.fishbrain.com/hc/en-us/articles/22539074363676-How-do-I-log-a-catch-Android
- **S9**: *Who can see my fishing location?* https://support.fishbrain.com/hc/en-us/articles/22539037050780-Who-can-see-my-fishing-location
- **S10**: *What are Private notes for catches?* https://support.fishbrain.com/hc/en-us/articles/22539077187484-What-are-Private-notes-for-catches
- **S11**: *How does the gear section on logging a catch work?* https://support.fishbrain.com/hc/en-us/articles/22539070059036-How-does-the-gear-section-on-logging-a-catch-work
- **S12**: *How does the Fishbrain app use information from my fishing photos to help me keep track of my catches?* https://support.fishbrain.com/hc/en-us/articles/22539075261468-How-does-the-Fishbrain-app-use-information-from-my-fishing-photos-to-help-me-keep-track-of-my-catches
- **S13**: *What happened to Fishbrain Trips?* https://support.fishbrain.com/hc/en-us/articles/23530621537436-What-happened-to-Fishbrain-Trips
- **S14**: *What are the features available in Statistics and how are they calculated?* https://support.fishbrain.com/hc/en-us/articles/22539067571868-What-are-the-features-available-in-Statistics-and-how-are-they-calculated
- **S15**: *What does the Catch Map show?* https://support.fishbrain.com/hc/en-us/articles/22539036573724-What-does-the-Catch-Map-show
- **S16**: *What are Invalid catches?* https://support.fishbrain.com/hc/en-us/articles/22538995344284-What-are-Invalid-catches
- **S17**: *How does Fishbrain help me track the fish species I've caught?* https://support.fishbrain.com/hc/en-us/articles/22539013912860-How-does-Fishbrain-help-me-track-the-fish-species-I-ve-caught
- **S18**: *How can I manage my account on Fishbrain.com?* https://support.fishbrain.com/hc/en-us/articles/22539050863388-How-can-I-manage-my-account-on-Fishbrain-com
- **S19**: *How can I access Fishbrain on the web and what functionalities do I have there?* https://support.fishbrain.com/hc/en-us/articles/22539022897180-How-can-I-access-Fishbrain-on-the-web-and-what-functionalities-do-I-have-there
- **S20**: *How do I delete my account?* https://support.fishbrain.com/hc/en-us/articles/22539022853020-How-do-I-delete-my-account
- **S21**: *What's the difference between a free account and a Pro membership?* https://support.fishbrain.com/hc/en-us/articles/22539058119836-What-s-the-difference-between-a-free-account-and-a-Pro-membership
- **S22**: *How do I log multiple catches at once?* https://support.fishbrain.com/hc/en-us/articles/22538995693596-How-do-I-log-multiple-catches-at-once
- **S23**: *Where is Fishbrain available?* https://support.fishbrain.com/hc/en-us/articles/22896489182876-Where-is-Fishbrain-available
- **S24**: Fishbrain blog, *New Feature Announcement: Fishing Trips is here*, 19 Jul 2022. https://fishbrain.com/blog/fishbrain/new-feature-announcement-fishing-trips-is-here
- **S25**: Fishbrain, *Bug Bounty Program* (lists in-scope hosts). https://fishbrain.com/security
- **S26**: Fishbrain, `robots.txt`. https://fishbrain.com/robots.txt
- **S27**: Fishbrain engineering blog, *GraphQL Fragments are amazing!*, 5 Jun 2020. https://github.com/fishbrain/engineering-blog/blob/main/posts/graphql-fragments-are-amazing/index.md
- **S28**: Fishbrain engineering blog, *Improving images on fishbrain.com*, 16 Jun 2021 (Thumbor for user images). https://github.com/fishbrain/engineering-blog/blob/main/posts/improving-images-on-fishbrain.com/index.md
- **S29**: Fishbrain engineering blog, *Performance improvements in a Next.js page*, 12 Sep 2022. https://github.com/fishbrain/engineering-blog/blob/main/posts/performance-improvement-in-a-next.js-page/index.md
- **S30**: `fishbrain/omniauth-fishbrain` (archived). https://github.com/fishbrain/omniauth-fishbrain
- **S31**: Fishbrain GitHub organisation, public repos. https://github.com/fishbrain
- **S37**: Fishbrain, *Fishing logbook* feature page. https://fishbrain.com/features/logbook

Third-party code and catalogues:

- **S32**: `davemfish/fishbrain_query`, `queries.py` and `readme.md` (last commit 2025-05-28). https://github.com/davemfish/fishbrain_query/blob/main/queries.py
- **S33**: `Bchodges42/TroutSite`, `fishbrain-tn-graphql-discovery.json` (collected 2026-09-17). https://github.com/Bchodges42/TroutSite/blob/main/packages/content/research/fishbrain-tn-graphql-discovery.json
- **S34**: API Evangelist, *Fishbrain* profile (scored 2026-10-17). https://github.com/api-evangelist/fishbrain

Law:

- **S35**: Regulation (EU) 2016/679 (GDPR), Arts. 3(1), 12(3), 15(3)–(4), 20(1). https://eur-lex.europa.eu/eli/reg/2016/679/oj (readable mirror: https://gdpr-info.eu/art-15-gdpr/, https://gdpr-info.eu/art-20-gdpr/)
- **S36**: California Civil Code §1798.130(a)(2) (CCPA). https://california.public.law/codes/civil_code_section_1798.130 ; California Privacy Protection Agency FAQ: https://cppa.ca.gov/faq.html

[S1]: https://fishbrain.com/terms-of-service
[S2]: https://fishbrain.com/privacy
[S3]: https://fishbrain.com/privacy/regional
[S4]: https://support.fishbrain.com/hc/en-us/articles/22539035568540-What-are-Fishbrain-s-Guidelines
[S5]: https://support.fishbrain.com/hc/en-us
[S6]: https://support.fishbrain.com/hc/en-us/articles/22539042874652-How-to-fill-in-catch-details-and-what-if-some-information-is-missing
[S7]: https://support.fishbrain.com/hc/en-us/articles/22539021061020-How-do-I-log-a-catch-iOS
[S8]: https://support.fishbrain.com/hc/en-us/articles/22539074363676-How-do-I-log-a-catch-Android
[S9]: https://support.fishbrain.com/hc/en-us/articles/22539037050780-Who-can-see-my-fishing-location
[S10]: https://support.fishbrain.com/hc/en-us/articles/22539077187484-What-are-Private-notes-for-catches
[S11]: https://support.fishbrain.com/hc/en-us/articles/22539070059036-How-does-the-gear-section-on-logging-a-catch-work
[S12]: https://support.fishbrain.com/hc/en-us/articles/22539075261468-How-does-the-Fishbrain-app-use-information-from-my-fishing-photos-to-help-me-keep-track-of-my-catches
[S13]: https://support.fishbrain.com/hc/en-us/articles/23530621537436-What-happened-to-Fishbrain-Trips
[S14]: https://support.fishbrain.com/hc/en-us/articles/22539067571868-What-are-the-features-available-in-Statistics-and-how-are-they-calculated
[S15]: https://support.fishbrain.com/hc/en-us/articles/22539036573724-What-does-the-Catch-Map-show
[S16]: https://support.fishbrain.com/hc/en-us/articles/22538995344284-What-are-Invalid-catches
[S17]: https://support.fishbrain.com/hc/en-us/articles/22539013912860-How-does-Fishbrain-help-me-track-the-fish-species-I-ve-caught
[S18]: https://support.fishbrain.com/hc/en-us/articles/22539050863388-How-can-I-manage-my-account-on-Fishbrain-com
[S19]: https://support.fishbrain.com/hc/en-us/articles/22539022897180-How-can-I-access-Fishbrain-on-the-web-and-what-functionalities-do-I-have-there
[S20]: https://support.fishbrain.com/hc/en-us/articles/22539022853020-How-do-I-delete-my-account
[S21]: https://support.fishbrain.com/hc/en-us/articles/22539058119836-What-s-the-difference-between-a-free-account-and-a-Pro-membership
[S22]: https://support.fishbrain.com/hc/en-us/articles/22538995693596-How-do-I-log-multiple-catches-at-once
[S23]: https://support.fishbrain.com/hc/en-us/articles/22896489182876-Where-is-Fishbrain-available
[S24]: https://fishbrain.com/blog/fishbrain/new-feature-announcement-fishing-trips-is-here
[S25]: https://fishbrain.com/security
[S26]: https://fishbrain.com/robots.txt
[S27]: https://github.com/fishbrain/engineering-blog/blob/main/posts/graphql-fragments-are-amazing/index.md
[S28]: https://github.com/fishbrain/engineering-blog/blob/main/posts/improving-images-on-fishbrain.com/index.md
[S29]: https://github.com/fishbrain/engineering-blog/blob/main/posts/performance-improvement-in-a-next.js-page/index.md
[S30]: https://github.com/fishbrain/omniauth-fishbrain
[S31]: https://github.com/fishbrain
[S32]: https://github.com/davemfish/fishbrain_query/blob/main/queries.py
[S33]: https://github.com/Bchodges42/TroutSite/blob/main/packages/content/research/fishbrain-tn-graphql-discovery.json
[S34]: https://github.com/api-evangelist/fishbrain
[S35]: https://eur-lex.europa.eu/eli/reg/2016/679/oj
[S36]: https://california.public.law/codes/civil_code_section_1798.130
[S37]: https://fishbrain.com/features/logbook
