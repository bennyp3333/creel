=== creel ===
Contributors: bennyp3333
Tags: fishing, journal, catches, map
Requires at least: 7.0
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 0.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A self-hosted fishing journal: log your fishing sessions and catches, map them and publish them on your own site.

== Description ==

creel is a fishing journal for one angler's own WordPress site. It records fishing sessions and catches, keeps a catalog of the gear you fish with, maps your catches and publishes them as pages on your site. Everything works without outside services.

creel's pages need a block theme, and creel is one journal per site, so it can't be network activated on multisite.

HEIC photos, as iPhones take them, need PHP's Imagick extension with HEIC support: creel converts them to JPEG, or refuses them where the server can't. Tools › Site Health says which.

Videos: creel removes where each clip was filmed before storing it. With ffmpeg with libx264 on the server, found on the system path or named by the CREEL_FFMPEG constant in wp-config.php, it also makes a smaller web version of each clip that plays in every browser. Without it, creel plays clips as uploaded, and refuses those it can't check or browsers can't play. Tools › Site Health says which.

== Installation ==

1. Download creel.zip from creel's latest release: https://github.com/bennyp3333/creel/releases/latest
2. In wp-admin, go to Plugins › Add New Plugin › Upload Plugin, choose creel.zip and click Install Now.
3. Activate creel.

Install creel from its release zip, not from a copy of its git repository, which lacks the built files.

New releases then show as updates on Plugins and Dashboard › Updates, like any plugin's. View details shows a release's notes: if they say Back up first, back up before updating. Automatic updates stay off unless you turn them on.

== External services ==

creel's maps (the Map page, the maps on catch, session, species and location pages and in posts, a catch's edit screen, the private map in wp-admin, the preview in Settings › creel › Maps, and the Map block's picture in the editors) are drawn over a base map's tiles: OpenStreetMap's (tile.openstreetmap.org) unless you pick another in Settings › creel › Maps or on a Map block. The others are OpenTopoMap's (tile.opentopomap.org), the U.S. Geological Survey's National Map (basemap.nationalmap.gov: its topographic map and its imagery, and its rivers and lakes when a map's water is Outlined), and a tile server whose address you give. When a page with a map opens, the reader's browser loads the tiles from that server, which receives the browser's address and the part of the map shown, as with any image on the web. creel sends the tile servers nothing else. See OpenStreetMap's tile usage policy (https://operations.osmfoundation.org/policies/tiles/), the OpenStreetMap Foundation's privacy policy (https://osmfoundation.org/wiki/Privacy_Policy), OpenTopoMap's about page (https://opentopomap.org/about), and the National Map's services (https://apps.nationalmap.gov/services/) and the USGS's policies and notices (https://www.usgs.gov/policies-and-notices).

creel looks up each catch's weather from Open-Meteo's Historical Weather API (archive-api.open-meteo.com), once you tick "Look up the weather" in Settings › creel; until then nothing is sent. In the background, soon after a catch with a date, time and position is saved, and for every catch already in the journal when you tick it, the server asks for the weather on the catch's day at its position rounded to 2 decimal places (about 1 km). Open-Meteo receives those coordinates and dates and the server's address, which it keeps in its logs for up to 90 days, and nothing else about the site, the catch or its photos. Its free service is for non-commercial use only. Its weather is credited "Weather data by Open-Meteo.com" wherever it's shown, as its licence (CC BY 4.0) asks. See Open-Meteo's terms of use (https://open-meteo.com/en/terms#terms) and privacy policy (https://open-meteo.com/en/terms#privacy).

creel looks up each catch's water from the U.S. Geological Survey's Water Data APIs (api.waterdata.usgs.gov), once you tick "Look up river gauges" in Settings › creel; until then nothing is sent. Opening a location's screen in wp-admin asks for the river gauges near its catches, to pick one from: the server sends a box around the catches, at least a fifth of a degree past each and squared to a tenth of a degree, never a position. Then, in the background, soon after a catch with a date and time at a location with a gauge is saved, and for every such catch already in the journal when you tick it, the server asks for the gauge's flow, level and water temperature around the catch's time. Without a key, the USGS answers only a few calls an hour; a free api.data.gov key, given in Settings › creel, goes with each call, and lets the server make more. The calls pass through api.data.gov, which gives the keys. The USGS and api.data.gov receive the box, the gauge, the times, the key if one is given, and the server's address, and nothing else about the site, the catch or its photos. The USGS's data is credited "Water data: U.S. Geological Survey" wherever it's shown. See the USGS's policies and notices (https://www.usgs.gov/policies-and-notices) and privacy policies (https://www.usgs.gov/privacy-policies), and api.data.gov's developer manual (https://api.data.gov/docs/developer-manual/) and GSA's privacy policy (https://www.gsa.gov/website-information/website-policies#privacy).

creel checks GitHub for its own updates. Twice a day, and when you click Check again on Dashboard › Updates, the server asks GitHub's API (api.github.com) for the list of creel's releases (after a check GitHub didn't answer or refused, it may ask again an hour later); updating downloads creel.zip from GitHub. GitHub receives the server's address, as with any request, and nothing about the site or its journal. See GitHub's terms of service (https://docs.github.com/en/site-policy/github-terms/github-terms-of-service) and privacy statement (https://docs.github.com/en/site-policy/privacy-policies/github-general-privacy-statement).

== Credits ==

The species list creel suggests species from is built from the Integrated Taxonomic Information System (ITIS) on-line database, www.itis.gov, CC0, https://doi.org/10.5066/F7KH0KBK, as its data stood on the date given as "sources.itis" in data/species-list.json, with fish and English names from Wikidata (CC0, https://www.wikidata.org). creel's sites never contact either.

creel's size estimates use the standard-weight equations of the R package FSA (https://github.com/fishR-Core-Team/FSA), GPL-2.0-or-later, from its list WSlit as it stood at the commit given as "source" in data/standard-weights.json, where each equation's paper is named beside it.

creel works out the moon's phase with a PHP port of part of SunCalc (https://github.com/mourner/suncalc), copyright (c) 2026 Volodymyr Agafonkin, under the BSD 2-Clause License, whose notice is kept in includes/class-sun-moon.php.
