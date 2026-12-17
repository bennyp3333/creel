# Automatic conditions: sources for weather, sun and moon, water temperature and river flow

Research for [#99](https://github.com/bennyp3333/creel/issues/99), a ticket on the map [#86](https://github.com/bennyp3333/creel/issues/86). Sources were read on 2026-12-16. This file lives on the throwaway branch `research/automatic-conditions` and is never merged; the decision belongs to the grilling ticket #100.

Live checks below used only public example points (Open-Meteo's own Berlin example, and well-known public river gauges), never a fishing spot.

## The question

Which sources can creel use to record the conditions at a catch's time and place, including for catches back-filled from past years? Weather (sky, air temperature, wind, pressure and its trend, precipitation); sun and moon (phase, sunrise and sunset, moonrise and moonset, solunar periods); water (water temperature, river flow and level from the nearest gauge).

## creel's constraints

- WordPress 7.0+, PHP 8.2 to 8.4, calls made by the server only ([OVERVIEW.md](../agents/OVERVIEW.md), "Project facts").
- GPL-2.0-or-later, and no phoning home except to services the owner turns on. Every service is listed in `readme.txt`'s "External services".
- The first-release spec (#36): an outside service's data is saved with the record, and a failed call never blocks one ([OVERVIEW.md](../agents/OVERVIEW.md), "Dependencies").
- creel already runs background work on WP-Cron (web versions, upgrade batches), the natural home for a back-fill queue ([OVERVIEW.md](../agents/OVERVIEW.md), "Structure").
- The owner's site carries affiliate (shop) links, so "non-commercial only" terms need a hard look.
- WordPress.org's plugin rules (creel isn't listed yet, but wants to stay listable): a plugin "may not contact external servers without *explicit* and authorized consent", and a service must be "clearly documented in the readme file … preferably with a link to the service's Terms of Use" ([Detailed Plugin Guidelines](https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/), guidelines 6 and 7).

## Summary

| Need | Best source found | Where | Past data | Key | Commercial use on the free tier |
|---|---|---|---|---|---|
| Weather | Open-Meteo Historical Weather API | Worldwide | Hourly from 1940 (ERA5, 25 km); 9 km from 2017 | None | **No**: free tier is non-commercial. Affiliate links aren't addressed |
| Weather (alternative) | Visual Crossing Timeline API | Worldwide | Hourly from 1970, station-based | Free account | Yes, with attribution |
| Weather (alternative) | OpenWeather One Call 3.0 | Worldwide | From 1979 | Key + payment details | Yes (ODbL), with attribution |
| Sun and moon | Computed in PHP, no service | Anywhere | Any date | None | n/a |
| River flow and level (US) | USGS Water Data APIs | US | 15-minute values for years back (varies by gauge); daily means for decades | Free api.data.gov key (needed past "a few queries per hour") | Public domain |
| River flow and level (Canada) | ECCC MSC GeoMet (Water Survey of Canada) | Canada | Daily means (HYDAT), 1 to 3 years behind; 5-minute values only for the last 30 days | None | Yes, with attribution |
| Water temperature | USGS gauges that measure it; NOAA GLSEA (Great Lakes); NOAA CO-OPS stations | Patchy | Varies | None | Public |

## What Fishbrain shows

The owner wants roughly Fishbrain's set. Fishbrain's own pages say:

- Its logbook lets you "let Fishbrain auto-fill the weather and location for you", and "Time of day, weather, air pressure, and temperature are just some of the conditions you can study for each catch". It "breaks catches down by month, weather, water temperature and more" ([Fishbrain logbook](https://fishbrain.com/features/logbook)).
- Pro statistics are "based on month, time of day, moon phase and water temperature" of your logged catches ([Fishbrain support: Pro features](https://support.fishbrain.com/hc/en-us/articles/22539026153244-How-can-I-use-the-Pro-features)).
- Its forecast shows "the weather, air pressure, sun and moon phase, and tides" (same page). BiteScore uses "water temperature, air temperature, wind, cloud cover, air pressure, and even moon phase" ([What is BiteScore?](https://support.fishbrain.com/hc/en-us/articles/26184333240092-What-is-BiteScore)). BiteTime adds sunrise and sunset and wind direction ([Fishbrain blog, 2021](https://fishbrain.com/blog/fishbrain/bitetime-is-the-right-time)).
- The help article on logging a catch names no weather field to fill in ([How do I log a catch - iOS?](https://support.fishbrain.com/hc/en-us/articles/22539021061020-How-do-I-log-a-catch-iOS)), so the weather is filled in automatically, not typed.

So the Fishbrain-like set is: sky, air temperature, wind, air pressure, moon phase, sun (time of day relative to sunrise and sunset), and water temperature. No public Fishbrain page names river flow or solunar periods. The owner's own Fishbrain catch screen is the final check of exactly what it shows.

## Weather

### Open-Meteo

- **Coverage and history.** The Historical Weather API serves ERA5 (0.25°, about 25 km, hourly, 1940 on), ERA5-Land (0.1°, about 11 km, hourly, 1950 on) and ECMWF IFS (9 km, hourly, 2017 on, "Every 6 hours with no delay"). ERA5 runs 5 days behind. The default "best match" blends IFS, ERA5 and ERA5-Land ([Historical Weather API](https://open-meteo.com/en/docs/historical-weather-api)).
- **Fields.** Hourly `temperature_2m`, `weather_code` (WMO codes), `cloud_cover`, `wind_speed_10m`, `wind_direction_10m`, `wind_gusts_10m` (not in plain ERA5), `pressure_msl`, `surface_pressure`, `precipitation`, `rain`, `snowfall`. Units can be Fahrenheit, mph and inches. Thunderstorms can't be told apart in the weather code ([same page](https://open-meteo.com/en/docs/historical-weather-api)). A live request returned every one of these fields for a 2015 hour at the docs' example point.
- **Accuracy.** ERA5 is "Optimised for long-term consistency rather than day-to-day accuracy". For the last few years, the Historical Forecast API (from 2021 or 2022, down to 2 to 3 km in North America) "Closely tracks actual conditions" ([Historical Forecast API](https://open-meteo.com/en/docs/historical-forecast-api)). The Forecast API's `past_days` reaches back 92 days ([Forecast API](https://open-meteo.com/en/docs)), enough for a catch logged the same week.
- **Grid snapping.** The response's coordinates are "the center of the grid cell used", which "might be a few kilometres away from the requested coordinate". Temperatures are adjusted to the point's elevation from a 90 m elevation model ([Forecast API](https://open-meteo.com/en/docs)). A live test at the docs' example point: rounding the request to 2 decimal places (about 1 km) returned the same grid cell and identical values; rounding to 1 decimal place moved to a neighbouring cell (values here still matched, but the elevation used changed).
- **Key and limits.** No key on the free tier. "Less than 10'000 API calls per day, 5'000 per hour and 600 per minute", 300,000 a month, "applied by IP addresses and application" ([Terms](https://open-meteo.com/en/terms)). A request counts as more than one call only past 10 variables or 2 weeks for one location ([Pricing](https://open-meteo.com/en/pricing)). Several locations fit in one request (comma-separated) ([Historical Weather API](https://open-meteo.com/en/docs/historical-weather-api)).
- **Terms.** "The free API is for non-commercial use" ([Pricing](https://open-meteo.com/en/pricing)). The terms give as commercial "Websites or apps that have subscriptions or display advertisements", as non-commercial "Private or non-profit websites or apps that do not have subscriptions or advertising", allow tip-jar donations, and defer to Creative Commons' meaning of non-commercial ([Terms](https://open-meteo.com/en/terms)). That meaning is "not primarily intended for or directed towards commercial advantage or monetary compensation", judged by a use's primary purpose ([CC NonCommercial interpretation](https://wiki.creativecommons.org/NonCommercial_interpretation)). **Affiliate links aren't mentioned anywhere.** See "The affiliate-link question" below.
- **Paid plans.** API Standard (1M calls a month) **does not include the historical API**; API Professional (5M) does ([Pricing](https://open-meteo.com/en/pricing)). Launch prices were $29 and $99 a month ([Open-Meteo blog, 2023-06-12](https://openmeteo.substack.com/p/api-subscriptions-for-commercial)); the current page lists none. Paid calls go to `customer-`-prefixed hosts with `&apikey=` ([Forecast API](https://open-meteo.com/en/docs)).
- **Attribution.** Data is CC BY 4.0. "You must include a link next to any location Open-Meteo data are displayed", e.g. "Weather data by Open-Meteo.com" ([Licence](https://open-meteo.com/en/licence)). Storing the values with a record is fine under CC BY.
- **Reliability.** The free service's "uninterrupted provision are not guaranteed"; no SLA on paid plans either ([Terms](https://open-meteo.com/en/terms)). The server is open source (AGPLv3) and can be self-hosted ([Pricing](https://open-meteo.com/en/pricing)), which is far too heavy for one angler.
- **What it keeps.** "webserver log files that may contain sensitive information such as geographical coordinates", deleted after 90 days ([Terms](https://open-meteo.com/en/terms)).

### Visual Crossing

- **Coverage and history.** Hourly history from 1 January 1970, worldwide, built from weather stations (NOAA's Integrated Surface Database among them); many stations start later and hourly precipitation is often missing in older years ([availability guide](https://www.visualcrossing.com/resources/documentation/weather-data/visual-crossing-weather-data-availability-guide/), [ISD processing](https://dev.visualcrossing.com/resources/documentation/weather-data/how-we-process-integrated-surface-database-historical-weather-data/)). ERA5 can be asked for instead (`era5core`) ([Timeline API](https://www.visualcrossing.com/resources/documentation/weather-api/timeline-weather-api/)).
- **Fields.** Hourly temp, wind speed, direction and gust, pressure, precip, cloud cover, a conditions text and icon; daily sunrise, sunset and moon phase ([Timeline API](https://www.visualcrossing.com/resources/documentation/weather-api/timeline-weather-api/)).
- **Key and limits.** Free account: "Up to 1,000 records per day" ([free plan](https://www.visualcrossing.com/resources/documentation/visual-crossing-weather-free-plan-free-weather-data-for-analysts-and-api-developers/)). An hour asked for by its time costs 1 record; a full day of hourly data costs 24 ([What is a weather record?](https://www.visualcrossing.com/resources/documentation/weather-data/what-exactly-is-a-weather-record/)). Concurrency 1 ([plans](https://www.visualcrossing.com/weather-data-editions/)).
- **Terms.** The free plan allows commercial use and requires attribution, "Weather Data Provided by Visual Crossing", linked ([plans](https://www.visualcrossing.com/weather-data-editions/)). Data "may be stored in any database"; raw data "may only be shown to the general public for viewing purposes where the data is not readily exportable"; access may be "terminated at any time" ([terms](https://www.visualcrossing.com/weather-services-terms/)). creel's rule that visitors get pages, not data, fits the first; RSS feeds would need a look.
- **Fit.** A commercial-safe fallback, but station-based values can come from a station kilometres away, and it's a company's service with no public-data backstop.

### OpenWeather

- One Call 3.0's Timemachine serves one timestamp at a time "from January 1st, 1979"; no moon data in history ([One Call 3.0](https://openweathermap.org/api/one-call-3)).
- "The first 1,000 API calls per day are free", but "Payment details are required"; set the daily limit to 1,000 to avoid charges (the default is 2,000). Commercial use under ODbL, attribution mandatory: "Weather data provided by OpenWeather", a link and the logo ([FAQ](https://openweathermap.org/faq)).
- Fit: workable, but a card on file is a poor fit for a hobby site, and ODbL is a share-alike database licence.

### NOAA (US)

- **NWS API** (api.weather.gov): free, needs a User-Agent, unpublished rate limits, and "only 7 days of observations are retained" ([NWS API](https://www.weather.gov/documentation/services-web-api)). Useless for back-fill.
- **NCEI Climate Data Online v2**: token required, "five requests per second and 10,000 requests per day", station data (mostly daily summaries), one year per request for daily data ([CDO web services](https://www.ncei.noaa.gov/cdo-web/webservices/v2)). The NCEI Access Data Service currently warns "Many access portals, interactive maps, and data folders are currently unavailable due to the migration" ([ADS docs](https://www.ncei.noaa.gov/support/access-data-service-api-user-documentation)).
- Fit: public data with no commercial question, but station-based, mostly daily, US-only and in flux. Not a primary source.

### Environment and Climate Change Canada

- MSC GeoMet's OGC API (api.weather.gc.ca) has `climate-hourly` (from 1953) and `climate-daily` collections from Canadian stations (live collection list, `api.weather.gc.ca/collections`).
- Licence allows use "including for commercial purposes", with "Data Source: Environment and Climate Change Canada" ([ECCC end-use licence](https://eccc-msc.github.io/open-data/licence/readme_en/)).
- Fit: a station-based option for Canada only.

### Meteostat

- Station data under CC BY 4.0, commercial use allowed with credit to Meteostat and its providers ([licence](https://meteostat.net/docs/license)); the JSON API goes through RapidAPI with "a hard limit of 500 requests per month" free ([JSON API](https://meteostat.net/docs/api)). Its older developer FAQ and GitHub readmes still say CC BY-NC 4.0, so its terms are inconsistent.
- Fit: no better than Visual Crossing, and a third party (RapidAPI) sits in between.

### Sky and pressure trend

- **Sky** comes straight from a weather code: Open-Meteo's `weather_code` is a WMO code (clear, partly cloudy, overcast, drizzle, rain, snow, showers…), Visual Crossing's `conditions` is text. Both are model or station output, not a sky observation at the spot.
- **Pressure trend** is computed, not fetched: the NWS defines pressure tendency over the "usually 3-hour period preceding an observation" ([NWS glossary](https://forecast.weather.gov/glossary.php?word=pressure+tendency)). Asking for the catch's hour and the 3 hours before it is enough (for an early-morning catch, start the request on the day before).

## Sun and moon: computed on the server, no service

Everything here is pure arithmetic on a date and a position. No call leaves the server.

- **Sunrise, sunset, twilight.** PHP's built-in `date_sun_info(int $timestamp, float $latitude, float $longitude): array` returns sunrise, sunset, transit and civil, nautical and astronomical twilight, with `true`/`false` for polar day and night ([PHP manual](https://www.php.net/manual/en/function.date-sun-info.php)). (`date_sunrise()` and `date_sunset()` are deprecated; the same page lists them so.) It comes from timelib's `astro.c` (MIT), whose "Algorithms are taken from a public domain source by Paul Schlyter" ([timelib astro.c](https://github.com/derickr/timelib/blob/master/astro.c)).
- **Moon phase, illumination, moonrise, moonset, transit.** PHP has nothing built in. The candidates:
  - **SunCalc** (JavaScript, BSD-2-Clause, still maintained): `getMoonIllumination()` gives phase (0 new, 0.5 full) and lit fraction; `getMoonTimes()` gives rise, set, `transit`, `lowerTransit`, `alwaysUp`, `alwaysDown`. Formulas from Meeus' *Astronomical Algorithms*; "Rise and set times are accurate to ~15 seconds" ([mourner/suncalc](https://github.com/mourner/suncalc)). BSD-2-Clause is GPL-compatible, so a small PHP port inside creel (keeping the notice) is the low-maintenance route.
  - **suncalc-php** (gregseth): a 2018 port of the old SunCalc, licensed GPL-2.0 per GitHub ([repo](https://github.com/gregseth/suncalc-php)). GPL-2.0-only code would pull creel's "or later" down, and it predates SunCalc's transit support. Not recommended.
  - **Astronomy Engine** (MIT, "accurate to within ±1 arcminute", rise, set and culmination) has no PHP version (C, C#, JavaScript, Python, Kotlin) ([cosinekitty/astronomy](https://github.com/cosinekitty/astronomy)). A port is a bigger job than SunCalc's.
- **Solunar periods** are derived from moon times. Solunar.com (Knight's tables): "The major periods coincide with the upper and lower meridian passage … The minor periods occur when these forces are rising or setting on either horizon" ([The Solunar Theory](https://solunar.com/the_solunar_theory.aspx)), i.e. majors at moon transit and lower transit, minors at moonrise and moonset. Durations aren't fixed: the Knight tables a newspaper still prints say majors "last for an hour and a half or two hours" and minors are "of somewhat shorter duration" ([Arkansas Democrat-Gazette, solunar tables](https://www.arkansasonline.com/news/2022/may/08/solunar-tables/)). It's a fishing tradition with no cited evidence ([Wikipedia: Solunar theory](https://en.wikipedia.org/wiki/Solunar_theory)); creel can compute it and call it that.
- **Checking the arithmetic.** The US Naval Observatory's API gives sun and moon rise, set and transit for a day and the dates of moon phases, 1700 to 2100, no key ([USNO API](https://aa.usno.navy.mil/data/api)). Good for test fixtures, not needed at run time.

## River flow and level

### US: USGS Water Data APIs

- **The old service is ending.** "WaterServices will be permanently shut down on February 22nd, 2027", with "intentional outages beginning in January 2027"; "Users must migrate to https://api.waterdata.usgs.gov" ([waterservices.usgs.gov](https://waterservices.usgs.gov/)). creel must use the new API only.
- **The new API** is an OGC API with collections including `continuous`, `latest-continuous`, `daily`, `monitoring-locations` and `time-series-metadata` (live `/ogcapi/v0/collections` list; `/ogcapi/v1` also answers). Old `/iv` maps to `/continuous`, `/dv` to `/daily` ([migration guide](https://api.waterdata.usgs.gov/docs/ogcapi/migration/)).
- **Resolution and history.** Continuous values are "often at a fixed 15-minute interval" (live collection description). `/continuous` returns "three years of data at a time" ([migration guide](https://api.waterdata.usgs.gov/docs/ogcapi/migration/)). The old IV service promised data from 1 October 2007 ([IV details](https://waterservices.usgs.gov/docs/instantaneous-values/instantaneous-values-details/)); a live query of a long-running public gauge (Potomac River at Little Falls) returned approved 15-minute discharge for 1995, and its time-series metadata lists instantaneous discharge from 1972 and daily means from 1930. History differs gauge by gauge; `time-series-metadata` gives each series' `begin` and `end`.
- **Parameters.** Discharge `00060` (named in the [migration guide](https://api.waterdata.usgs.gov/docs/ogcapi/migration/)), gage height `00065` (used in the [OGC API docs](https://api.waterdata.usgs.gov/docs/ogcapi/)'s example) and water temperature `00010` (live query). Recent values are provisional and may change ([IV details](https://waterservices.usgs.gov/docs/instantaneous-values/instantaneous-values-details/)); each value carries an `approval_status` (live query).
- **Finding the nearest gauge.** `time-series-metadata` accepts a `bbox` and a `parameter_code`, and returns each matching series with its gauge and its begin and end dates (live query). So creel can ask "which gauges near here measured discharge on that date" in one request, then choose the nearest itself.
- **Key and limits.** Anonymous use works, but "you need an API key if you make more than a few queries per hour" ([migration guide](https://api.waterdata.usgs.gov/docs/ogcapi/migration/)). Keys are free from api.data.gov, sent as `api_key=` or `X-Api-Key`, and limits show in `X-RateLimit-*` headers ([keys](https://api.waterdata.usgs.gov/docs/ogcapi/keys/)). api.data.gov's default is 1,000 requests an hour per key, and an agency may set others ([api.data.gov manual](https://api.data.gov/docs/developer-manual/)). USGS publishes no number.
- **Terms and attribution.** USGS-authored information is "considered to be in the U.S. Public Domain"; suggested credit "U.S. Geological Survey" ([USGS copyrights and credits](https://www.usgs.gov/information-policies-and-instructions/copyrights-and-credits)). No commercial question.

### Canada: Water Survey of Canada through MSC GeoMet

- **Real-time** (`hydrometric-realtime`): water level and flow from "over 2100 hydrometric stations across Canada (last 30 days)" (live collection description). The Wateroffice website keeps real-time data for 18 months, but that is a website, not the API ([Wateroffice FAQ](https://wateroffice.ec.gc.ca/contactus/faq_e.html)).
- **Archive** (`hydrometric-daily-mean`, from HYDAT): daily means only. HYDAT is released a few times a year (latest file `Hydat_sqlite3_20261019.zip`, 280 MB, in the [HYDAT directory](https://collaboration.cmc.ec.gc.ca/cmc/hydrometrics/www/)). Approved data lags: live queries on 2026-12-16 found the newest daily mean at 2025-12-31 (Bow River at Calgary), 2025-02-28 (Fraser River at Hope), 2024-12-31 (Ottawa River at Britannia) and 2023-12-31 (Niagara River at Fort Erie).
- **The gap.** A Canadian catch older than 30 days but newer than its station's last approved year gets no river data at back-fill time. It could be filled later, when HYDAT catches up.
- **Water temperature** is "typically not publicly available" ([Wateroffice FAQ](https://wateroffice.ec.gc.ca/contactus/faq_e.html)).
- **Terms.** Commercial use allowed; attribution "Data Source: Environment and Climate Change Canada" ([ECCC end-use licence](https://eccc-msc.github.io/open-data/licence/readme_en/)). No key, no SLA.

## Water temperature

No single source covers it. In the order creel might try them:

1. **The nearest USGS gauge, when it measures `00010`.** Many series are short: in a bounding-box query around a public US city, the first five water-temperature series returned ran from about one to thirteen years each, several of them ended (live query). Some science centers keep unassured temperature data for only 120 days ([IV details](https://waterservices.usgs.gov/docs/instantaneous-values/instantaneous-values-details/)).
2. **Great Lakes: NOAA GLSEA**, a daily satellite map of lake surface temperature ([CoastWatch GLSEA](https://coastwatch.glerl.noaa.gov/satellite-data-products/great-lakes-surface-environmental-analysis-glsea/)). The ACSPO version on ERDDAP runs from 2006-12-11 (to 2026-12-15 when checked) at about 0.014° (1.4 km); its licence says "The data may be used and redistributed for free" (live ERDDAP metadata, `GLSEA_ACSPO_GCS`). It's the lake surface, not the temperature at a river mouth or at depth.
3. **NOAA CO-OPS stations**: the `water_temperature` product, 6-minute or hourly, one month (6-minute) or one year (hourly) per request, no key mentioned ([CO-OPS Data API](https://api.tidesandcurrents.noaa.gov/api/prod/)). 235 stations report it, 22 of them flagged as Great Lakes (live metadata query).
4. **Otherwise, the angler types it.** No worldwide service gives lake or river water temperature; Open-Meteo's Marine API covers sea surface temperature for the oceans ([Marine API](https://open-meteo.com/en/docs/marine-weather-api)).

## What leaves the server

| Call | What the provider receives | Can creel send less? |
|---|---|---|
| Sun and moon | Nothing | n/a |
| Open-Meteo | Latitude, longitude, date range, the server's IP. Coordinates sit in its logs for 90 days ([Terms](https://open-meteo.com/en/terms)) | Yes: round to 2 decimal places (about 1 km). Tested: same grid cell, identical values |
| Visual Crossing, OpenWeather | Position, time, and an account key that names the site owner | Same rounding |
| USGS | A bounding box (for the gauge search), then a gauge ID and date range | The box can be tens of km wide; or fetch a state's gauge list once and choose locally |
| Water Survey of Canada | Same as USGS | Same |

The exact catch position never needs to leave the server: weather models work on 9 to 25 km grids, and a gauge search only needs an area.

One more privacy point for #100: **publishing a catch's conditions can hint at where it was.** A river gauge's name, or a flow value someone can match to a gauge, places the catch on a stretch of river even when creel hides its exact position. Whatever shows on public pages has to go through `Public_View`'s privacy rules and the leak check.

## Back-filling 300+ past catches

- **Group first.** Catches in one session share a day and roughly a place, so one weather request per session-day covers them (an hourly series for the day). 300 catches become maybe 100 to 200 requests.
- **Open-Meteo:** one day, up to 10 variables, one location is one call ([Pricing](https://open-meteo.com/en/pricing)). 200 calls are a third of one minute's allowance and 2% of a day's. Pace them anyway (one every second or two).
- **Visual Crossing:** asking for one hour costs one record, but the pressure trend needs 4 hours: about 4 records a catch, so about 250 catches a day on the free plan ([What is a weather record?](https://www.visualcrossing.com/resources/documentation/weather-data/what-exactly-is-a-weather-record/)). Spread over two days.
- **USGS:** per session, one `time-series-metadata` search plus one `continuous` request per gauge (falling back to `daily` when there's no continuous series): about 2 to 3 requests a session, so 300 to 600 in all. Anonymous limits make that days of trickling; with a free key at api.data.gov's default 1,000 an hour, it finishes within an hour ([migration guide](https://api.waterdata.usgs.gov/docs/ogcapi/migration/), [api.data.gov manual](https://api.data.gov/docs/developer-manual/)). Obey `429` and `Retry-After`.
- **Canada:** daily means for most past catches; recent ones may wait for the next HYDAT release.
- **How:** a WP-Cron queue of small batches, like the web-version and upgrade jobs. Each record keeps what it got, which source and when; a failed call leaves the record as it was and goes back in the queue. Never fetch again what's saved.

## The affiliate-link question

- Open-Meteo is the only strong source whose free tier is non-commercial. Its examples of commercial use are subscriptions and advertising; affiliate links are neither named nor excluded ([Terms](https://open-meteo.com/en/terms)). Under the Creative Commons test it defers to, what counts is the site's primary purpose ([CC NonCommercial interpretation](https://wiki.creativecommons.org/NonCommercial_interpretation)). A personal journal whose primary purpose isn't earning money arguably passes; a journal built around shop links arguably doesn't. Only Open-Meteo can say, and info@open-meteo.com is its contact ([Pricing](https://open-meteo.com/en/pricing)).
- If Open-Meteo says it's commercial, its paid route for past weather is Professional (launched at $99 a month), because Standard leaves out the historical API ([Pricing](https://open-meteo.com/en/pricing), [blog](https://openmeteo.substack.com/p/api-subscriptions-for-commercial)). That's out of proportion for one angler; Visual Crossing's free plan (commercial use allowed) would be the fallback.
- USGS, NOAA and ECCC data are public or openly licensed for commercial use, so the question touches weather only.
- Because creel is a plugin anyone can install, the choice belongs to each site owner. creel can show each service's terms where it's turned on, and take a key where one exists.

## Recommendation (for #100 to decide)

1. **Sun and moon: compute in PHP, no service.** `date_sun_info()` for the sun; a small PHP port of SunCalc's moon functions (BSD-2-Clause) for phase, lit fraction, rise, set and transit; solunar periods derived from those and labelled as a tradition. Test against USNO fixtures. Nothing leaves the server, so this part needs no opt-in and works for every past catch.
2. **Weather: Open-Meteo's Historical Weather API**, if Open-Meteo confirms the owner's site counts as non-commercial. It's worldwide, keyless, hourly, covers every catch back to 1940 (9 km from 2017), has every Fishbrain field, and back-fills 300 catches in minutes. Send coordinates rounded to 2 decimals. Show "Weather data by Open-Meteo.com" wherever its values appear. **Fallback:** Visual Crossing's free plan, with a key the owner enters.
3. **River flow and level: USGS Water Data APIs** (the new OGC API; never the old WaterServices) with a free key the owner enters, and MSC GeoMet for Canada. Nearest gauge with data on that date, found with a bounding box; save the gauge with the value.
4. **Water temperature:** the nearest gauge's `00010` where it exists, maybe GLSEA for Great Lakes catches; otherwise typed by hand. A candidate to defer.
5. **Every service is off until the owner turns it on**, each listed in `readme.txt`'s "External services" with its terms and privacy links, as the WordPress.org rules ask.

### Questions for #100

- Which conditions to record and show: Fishbrain's set (sky, air temperature, wind, pressure and trend, moon phase, sun, water temperature), plus river flow and level?
- Will the owner email Open-Meteo about affiliate links, or start with Visual Crossing?
- Catches, sessions or both? (A session spans hours; a catch is a moment.)
- Can the angler correct or override a fetched value, and does a typed value win?
- What do visitors see, given that a gauge or a flow value can place a catch on a river?
- Is the owner US-only, or are Canadian waters in scope now?
- Solunar periods: worth recording, or just moon phase and times?
