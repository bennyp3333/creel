# Fish species names: which lists exist, what they cover, and under which licences

Research for [Fish species names: which lists exist, what do they cover, and under which licences?](https://github.com/bennyp3333/creel/issues/30). It feeds the grilling [Species catalog: does creel ship a starting list, and what does a species hold?](https://github.com/bennyp3333/creel/issues/34).

Researched 2026-12-12. The counts below were measured on these downloads, not copied from the sources' own claims, unless a line says otherwise:

- ITIS's SQLite download, data of 2026-11-23.
- Wikidata, queried live through its query service on 2026-12-12.
- iNaturalist's taxonomy export, dated 2026-12-01.
- Catalogue of Life 2026 Base Release (issued 2026-12-04), its Extended Release of 2026-11-20, and its FishBase source file of 2026-11-01.
- FAO's ASFIS list, version 2026.1.

The scripts that made the counts were throwaway and aren't committed. Some sites refused automated reading (AFS, the Catalogue of Life website, iNaturalist's web pages, IUCN). Where that left a fact unconfirmed, the text says so.

This is research, not a decision, and not legal advice. The grilling decides with the owner.

## Answer

**Bottom line.** Ship a list, but as a list of suggestions, not as ready-made species. creel creates a species the first time the angler picks it from the list, with its common and scientific names filled in. Nothing appears on the public site until then.

**Recommended source:** ITIS (public domain), with Wikidata (CC0, which means "no rights reserved") filling the gaps. These are the only two good sources whose licence leaves no doubt. ITIS's English names are the American Fisheries Society (AFS) names that North American anglers use. ITIS also records which AFS edition each name comes from, so a script can prefer the official name. Wikidata adds about 9,000 species names that ITIS lacks, and names in other languages.

**Size:** every fish species in the world. That's about 38,700 scientific names, about 12,900 of them with an English common name. As a data file it's roughly 1.5–2 MB, or about 0.5 MB compressed in the release zip. (Measured on a similar list built from iNaturalist's export: 37,279 species took 1.6–1.9 MB, 0.46–0.55 MB gzipped.)

**Cost to keep up to date:** a build script in the repository, run before a release, never on the angler's server. Refresh it about once a year. Each refresh means: run the script, read the changes, commit. That's an estimated hour a year once the script exists. A refresh must never rename species the angler already has.

**The strongest alternative** is iNaturalist's taxonomy export. It has the best names: 19,140 fish species with an English name, names in 412 languages, and it already uses the 2023 AFS names. Its only problem is the licence. The export states none, and only says taxonomy "may not be subject to intellectual property restrictions in many jurisdictions". If iNaturalist confirms in writing that the export may be bundled, it's the simpler and better single source.

**Not in the first release:** regional "sport fish" packs. No open source marks which species are sport fish (FishBase does, but its licence rules it out). So each regional pack needs a person who knows the region, and someone has to keep it current.

**The sources at a glance**

| Source | Licence | Can creel ship a list from it? | Fish species | With an English name | Other languages | Current names? | How to get it |
|---|---|---|---|---|---|---|---|
| [ITIS](#21-itis) | Public domain (US government) | Yes | 29,314 | 7,740 (26%) | Spanish 2,738, French 677 | Partly. Largemouth Bass is still *Micropterus salmoides* | 215 MB SQLite zip, loaded monthly |
| [Wikidata](#22-wikidata) | CC0 | Yes | 35,000 | 8,926 | Many. Common names: Chinese 3,603, Spanish 3,111, French 2,145 | Mixed | Query service (each query must finish in 60 s) |
| [iNaturalist](#23-inaturalist) | None stated | Probably. Ask first | 37,279 | 19,140 (51%) | 412 languages | Yes | 82 MB zip |
| [Catalogue of Life](#24-catalogue-of-life) (fish from FishBase) | CC BY 4.0 as published, but its fish source file says CC BY-NC | Unclear | 37,915 | 5,376 (14%) | Japanese 3,887, Spanish 2,363, French 1,204 | Partly | 12 MB source zip, free API |
| [FishBase](#25-fishbase) | CC BY-NC 4.0 (no commercial use) | No | about 38,000 | Not measured. 306,369 names in 344 languages (2015 figures) | Many | Not checked | Data snapshots in Parquet files |
| [GBIF Backbone](#26-gbif-backbone-taxonomy) | CC BY 4.0 | Yes, but it's frozen | (not counted) | (not counted) | Many | No. Last updated 2023-08-28 | 971 MB zip |
| [AFS *Names of Fishes*, 8th ed.](#27-american-fisheries-society-names-of-fishes) | Copyrighted book | No, not as a list | 5,089 (US, Canada, Mexico) | All, one official name each | Spanish, French | Yes (2023) | Book only |
| [Eschmeyer's Catalog of Fishes](#28-eschmeyers-catalog-of-fishes) | All rights reserved | No | 37,819 valid | None. Scientific names only | None | Yes, monthly | No bulk download |
| [FAO ASFIS](#29-fao-asfis-list) | Probably CC BY 4.0 (FAO's general terms) | Probably, with credit | 8,737 | 6,255 (trade names) | French 2,800, Spanish 2,373, Chinese 1,197, Arabic 739, Russian 372 | Yearly | 2 MB zip with a CSV |

Any of these sources may be used to look up the name of one fish for a public species page. Single names aren't protected by copyright in the US ([section 3](#3-licences-and-creel)). The licence matters only when creel copies a whole list into its zip.

The rest of this file gives the evidence.

---

## Words used here

- **Scientific name**: the two-part Latin name, such as *Micropterus nigricans*. Scientists keep one accepted scientific name per species. Older names for the same fish become **synonyms**.
- **Common name** (or vernacular name): an everyday name, such as "Largemouth Bass". One fish can have many, in many languages.
- **Taxonomy** has two meanings here. In biology, it's the classification of living things. In WordPress, it's a way to group posts, like categories and tags. creel's species are a WordPress taxonomy: each species is a **term** with its own public page.
- **Licence words.** **Public domain**: nobody owns it, so anyone may use it. **CC0**: the owner gave up all rights, so it works like public domain. **CC BY**: free to use, including commercially, but credit the source. **CC BY-NC**: free only for non-commercial use. **GPL-compatible**: may be shipped inside a GPL program such as creel.
- **API**: a web address that programs ask for data. **Dump** or **export**: one big file of a whole database.
- **AFS**: the American Fisheries Society. With the American Society of Ichthyologists and Herpetologists (ASIH), it publishes the official common names of North American fishes.

## 1. What creel needs from a list

From the decisions so far:

- Species are a WordPress taxonomy, and each species has a public page ([ADR 0001](../adr/0001-wordpress-native-storage.md)). creel creates no database tables of its own in the first release.
- A catch needs a species before it can be published.
- Photo import's Fill in step offers recently used species as one-tap chips. Back-filling 300+ past catches makes picking a species quickly matter.
- creel can't depend on an outside service while it runs. So a list must ship inside the plugin, or be typed in by the angler.
- creel ships no personal data. Anglers in other regions must be able to use it as shipped. A list of one region's fish would favour that region.

## 2. The sources

### 2.1 ITIS

The Integrated Taxonomic Information System is run by US federal agencies.

- **Licence.** ITIS says its work "is free of known copyright restrictions" and that its information "is considered public information and may be distributed or copied". It asks users to cite it ([ITIS: terms][itis-terms]). Works of the US government can't be copyrighted at all ([17 U.S.C. §105][usc-105]). ITIS adds that some of its pages hold material "copyrighted by others and used by ITIS with permission".
- **Download.** The whole database comes as Informix, MS SQL, MySQL, PostgreSQL or SQLite ([ITIS: downloads][itis-downloads]). The [SQLite zip][itis-sqlite] was 225,627,626 bytes (about 215 MB), and unpacks to 887 MB. The copy downloaded held data of 2026-11-23. ITIS loads new data about monthly, and updates fish families a few at a time. In 2026 it updated, for example, flying fishes and jawfishes in February and the Synbranchiformes in April ([ITIS: what's new][itis-whatsnew]).
- **Coverage (measured).** 29,314 valid fish species worldwide, fresh and salt water:
  - 28,231 ray-finned fishes, 963 sharks, rays and chimaeras, 112 hagfishes and lampreys, and 8 coelacanths and lungfishes.
  - 7,740 species (26%) have at least one English name. There are 9,962 English names in all.
  - 2,738 species have a Spanish name and 677 a French name. Other languages are almost absent.
- **Worldwide, but complete only on paper.** ITIS rates its ray-finned fish coverage "complete", with a last review in 2017 ([ITIS: Actinopterygii report][itis-actino]). Yet it holds about 29,300 species, while Eschmeyer's Catalog counts 37,819. So about 8,500 species are missing.
- **North American focus.** The names come mostly from the AFS lists. ITIS records the source of each common name. Its fish names cite the AFS editions of 1980, 1991, 2004 (6,758 name links) and 2013. About 280 links cite the 2023 edition. ITIS also tags where species live: for example, 842 species are tagged native to the continental US, 229 native to Canada, and 399 native to Mexico.
- **Not fully current.** ITIS hasn't adopted the 2023 split of the largemouth bass. "Largemouth Bass" is still on *Micropterus salmoides*, and *Micropterus nigricans* isn't in ITIS at all. The AFS 2023 list moved "Largemouth Bass" to *M. nigricans* ([section 2.7](#27-american-fisheries-society-names-of-fishes)).
- **Messy name lists.** *Morone saxatilis* has nine English names. "Striped Bass" is cited to the AFS lists, and the others include "rockfish" and six hybrid names ("Wiper hybrid", "Sunshine Bass hybrid" and so on). A build script must choose a name, and the AFS citation is the best guide. Most English names are stored in lower case ("walleye", "northern pike"), while AFS writes "Walleye" and "Northern Pike". The text is valid UTF-8 (French "doré jaune" is stored correctly).

### 2.2 Wikidata

Wikidata is the structured-data sister of Wikipedia.

- **Licence.** Its structured data is "released into the public domain under Creative Commons Zero" ([Wikidata: licensing][wd-licensing]). CC0 is GPL-compatible ([GNU: CC0][gnu-cc0]).
- **Coverage (measured).** These counts use fish items that carry a FishBase ID (property P938), which is the most reliable fish filter. Fish without that ID aren't counted.
  - 35,000 items of species rank.
  - English: 8,926 species have an English "taxon common name" (property P1843). Only 3,923 have an English label that differs from the scientific name. Most fish are labelled with their scientific name. 19,204 have an English Wikipedia article, but many of those are titled with the scientific name too.
  - Common names in other languages: Chinese 3,603, Spanish 3,111, French 2,145, Norwegian 350, German 290. Labels in the reader's language are often better: in a test set of 42 sport fish, 33 had a real German label, such as "Hecht" for pike ([section 4](#4-head-to-head-42-popular-sport-fish)).
  - 25,711 of the species also carry an ITIS ID. That makes merging the two sources easier.
- **Mixed quality.** The *Micropterus salmoides* item is labelled "Florida bass", which follows the 2023 AFS names. But its common names still include "Largemouth Bass" ([Q755105][wd-q755105]). A separate *M. nigricans* item is labelled "largemouth bass", but it has no FishBase ID ([Q142210935][wd-q142210935]). The first English common name listed for yellowfin tuna is "Allison's Tuna".
- **Getting the data.** Use the public query service. Each query has a 60-second deadline. Each client gets 60 seconds of processing per minute and 5 parallel queries, and is throttled with HTTP 429 when over ([WDQS user manual][wdqs-manual]). In this research, fetching all 35,000 fish with their English labels took 44 seconds. Counting English labels that differ from the scientific name timed out. So a build script must split its queries, for example by family. The alternative, Wikidata's full dumps, is far too big for this job.

### 2.3 iNaturalist

iNaturalist is a citizen-science site where people record wildlife sightings. Its community curates a taxonomy with common names.

- **Download.** A Darwin Core Archive (a standard zip of CSV files) at [inaturalist-taxonomy.dwca.zip][inat-dwca]. It was 81,561,232 bytes (about 82 MB), dated 2026-12-01. It holds one names file per language.
- **Licence: not stated.** The export's own metadata says only: "Taxonomic information should not represent creative work and thus may not be subject to intellectual property restrictions in many jurisdictions." There's no licence field. ChecklistBank, the Catalogue of Life's data platform, lists the dataset as CC BY ([ChecklistBank: iNaturalist Taxonomy][cb-inat]). iNaturalist's Terms of Service page refused automated reading, so its wording wasn't checked.
- **Coverage (measured).**
  - 37,279 fish species.
  - 19,140 (51%) have an English name.
  - 412 languages have at least one fish name. Czech 20,084, Portuguese 11,089, Simplified Chinese 10,625, Russian 7,725, Japanese 5,826, Spanish 5,760, Finnish 4,715, French 3,622, German 2,971.
  - Names can be tied to places. For example, "Large-mouth Black Bass" is marked as the name used in Southern Africa.
- **Current.** It uses the 2023 AFS names. "Largemouth Bass" and "Northern Largemouth Bass" are on *M. nigricans*, and "Florida Bass" on *M. salmoides*.
- **No "preferred name" in the export.** The files have no column that marks the main name, and file order doesn't help. The first English name listed is "Green Fish" for Murray cod, "Outside salmon" for Atlantic salmon, and "Leather Carp" for common carp. iNaturalist's API does return a `preferred_common_name`. But its rules say the API "is intended to support application development, not data scraping", with a limit of 100 requests a minute (please keep under 60) and 10,000 a day ([iNaturalist API docs][inat-api-doc]). So a build would use the export and its own rule to pick a name, or make a careful, slow pass through the API.

### 2.4 Catalogue of Life

The Catalogue of Life (COL) assembles expert checklists into one list of all known species. GBIF, the big biodiversity data network, now uses it as its taxonomy.

- **Licence.** COL publishes under CC BY 4.0. The 2023 release was the first "issued with a CC-BY license" ([COL news, 2023][col-2023-news]), and the 2025 release repeats it ([COL news, 2025][col-2025-news]). The 2026 releases are marked `cc by` in ChecklistBank ([Base][col-api-base], [Extended][col-api-xr]), and in COL's code that value means CC BY 4.0 ([COL: licence list][col-license-enum]). COL requires its sources to be "publicly available under a CC-0 or CC-BY license" ([COL: assembly][col-assembly]).
- **Its fish come from FishBase.** Every accepted species of ray-finned fish and of shark, ray and chimaera in the 2026 Base Release comes from one source: dataset 1010, "FishBase", alias "WoRMS FishBase", version 2026-11-01 ([ChecklistBank: dataset 1010][cb-1010]). Since 2025-05-01 that file has been generated from Aphia, the platform behind the World Register of Marine Species (WoRMS).
- **A licence conflict.** ChecklistBank lists dataset 1010 as `cc by`. But the metadata inside its own [source archive][cb-1010-archive] says `license: CC-BY-NC`. FishBase itself is CC BY-NC ([section 2.5](#25-fishbase)). WoRMS's text is CC BY 4.0, but "re-distribution of the entire database is not permitted, unless by prior written agreement" ([WoRMS: about][worms-about]). So whether COL's fish names may ship under CC BY is unclear. Only COL or FishBase can settle it.
- **Coverage (measured on the source archive).** 37,915 living species, plus 289 marked extinct. Only 5,376 species (14%) have an English name. Japanese 3,887, Spanish 2,363, French 1,204, Russian 1,146. The Base Release search tags ray-finned fishes as freshwater (19,301), marine (18,098) or brackish (3,502); a species can have more than one tag ([search with counts][cb-search-example]).
- **Partly current.** COL accepts *M. nigricans*, but gives it no English name, and keeps "largemouth bass" on *M. salmoides*.
- **The Extended Release** adds names from 62,734 more sources ([COL XR metadata][col-api-xr]). For fish, these include iNaturalist, the IUCN Red List and WoRMS. *M. nigricans* gets "Largemouth Bass" there, from iNaturalist. But it inherits each source's doubts. ChecklistBank also lists the IUCN Red List as `cc by` ([ChecklistBank: IUCN][cb-iucn]), and IUCN's own terms page refused automated reading, so that wasn't checked.
- **Getting the data.** Whole releases download as zips in several formats. A part of the tree, such as fishes only, can be exported through ChecklistBank with a free GBIF account ([COL: download][col-download]). The fish source archive alone is a 12.3 MB zip from the free API ([source archive][cb-1010-archive]). The Catalogue of Life website itself blocked automated reading during this research.

### 2.5 FishBase

FishBase is the best-known fish database.

- **Licence: no commercial use.** "This work is licensed under Attribution-NonCommercial 4.0 International". Its text, numbers and maps may be used on websites "for non-commercial use", with a link back to the source page. Photos "have their own copyright statements" ([FishBase: citation][fishbase-cite]). GBIF lists the FishBase dataset as CC BY-NC 4.0 too ([GBIF API: FishBase][gbif-api-fishbase]).
- **Why that rules it out.** The Free Software Foundation lists CC BY-NC as a non-free licence, "because there are restrictions on charging money for copies" ([GNU: CC BY-NC][gnu-ccbync]). A CC BY-NC list in creel's zip would stop anglers who run ads or affiliate links from using it, and creel plans affiliate links.
- **Coverage.** The home page's statistics are dated October 2015: 33,230 species and 306,369 common names in 344 languages ([FishBase: home][fishbase-home]). The 2026 source file in COL holds about 38,000 species, so today's totals are higher. They weren't measured.
- **Data.** Snapshots of the FishBase tables are published as Parquet files (a compact table format) on Hugging Face, also marked CC BY-NC 4.0. The latest is v25.04. The common-names table is 14.3 MB and the species table 5.3 MB ([Hugging Face: cboettig/fishbase][hf-fishbase]). The species table has columns `GameFish`, `Fresh`, `Brack` and `Saltwater`. That's exactly what a "sport fish of one region" list would need, if the licence allowed it.

### 2.6 GBIF Backbone Taxonomy

- **Licence:** CC BY 4.0 ([GBIF API: Backbone][gbif-api-backbone]).
- **Frozen.** It was last updated in 2023. GBIF says it "will not be updated again", and GBIF.org now uses the Catalogue of Life Extended Release instead ([GBIF data blog, 2026-06-23][gbif-blog-xr]). The download files are dated 2023-08-28. The full `backbone.zip` is 971,465,842 bytes (about 970 MB) ([backbone.zip][gbif-backbone-zip]).
- **Verdict:** use the Catalogue of Life instead. Its fish counts weren't measured.

### 2.7 American Fisheries Society *Names of Fishes*

*Common and Scientific Names of Fishes from the United States, Canada, and Mexico* is the official list of North American fish names. It's prepared by the joint ASIH–AFS names committee ([ASIH: Names of Fishes committee][nfjc]).

- **8th edition (Page et al. 2023, AFS Special Publication 37).** 5,089 species in 333 families, up from 3,875 in 260 in the 2013 edition. It now includes the species of the three countries' exclusive economic zones (the sea out to 200 nautical miles). Freshwater and marine. Common names in English, French and Spanish ([AFS Ontario chapter: name changes][afs-oc]).
- **Notable 2023 changes:** Largemouth Bass became *Micropterus nigricans*. Bowfin became Emerald Bowfin (*Amia ocellicauda*). The minnow family was split, and Blacknose Dace became Western Blacknose Dace ([AFS Ontario chapter][afs-oc]). A 2025 article of addenda and corrections followed ([ASIH][nfjc]).
- **Licence.** It's a copyrighted book that AFS sells. The AFS store page refused automated reading, so its terms weren't checked. creel can't copy the whole list. But single names aren't copyrightable in the US ([section 3](#3-licences-and-creel)). ITIS carries the AFS names with citations, so ITIS is the open route to them, up to the edition ITIS has absorbed.
- **Coverage:** North America only. Every species has exactly one recommended name. That's the main strength no open source matches.

### 2.8 Eschmeyer's Catalog of Fishes

- **What it is:** the reference list of valid scientific names, kept by the California Academy of Sciences. It records 37,819 valid species as of 18 Nov 2026: 19,385 tagged freshwater and 19,379 marine ([Catalog: species by family][eschmeyer-counts]). It's updated around the turn of each month ([Catalog: about][eschmeyer]).
- **No common names, no bulk download.** The footer says "© California Academy of Sciences. All rights reserved." ([Catalog: about][eschmeyer]).
- **Use:** only as a yardstick for how complete the other lists are.

### 2.9 FAO ASFIS list

The UN Food and Agriculture Organization's *ASFIS List of Species for Fishery Statistics Purposes*.

- **Download.** A 2 MB [zip][asfis-zip] holding a CSV and an Excel file, version 2026.1. A new version comes out each year around May–June ([FAO: methods and standards][fao-methods]).
- **Coverage (measured).** 13,965 entries, which include shellfish, other invertebrates and water plants. 8,737 are fish species. 6,255 have an English name, 2,800 French, 2,373 Spanish, 1,197 Chinese, 739 Arabic and 372 Russian.
- **Names are trade and statistics names**, not anglers' names. Examples: "Largemouth black bass", "Chinook(=Spring=King) salmon", "Lake trout(=Char)".
- **Licence: probably CC BY 4.0.** FAO's database terms put "all datasets disseminated through FAO corporate statistical databases" under CC BY 4.0, "unless specified otherwise in their metadata or webpage". They add that the data can't be used to promote a commercial enterprise or to suggest FAO endorses a product ([FAO: database terms of use][fao-db-terms]). The ASFIS page itself names no licence. Whether those extra terms fit the GPL's "no further restrictions" rule is unclear.

### 2.10 Regional and state lists

- **ITIS's place tags** (continental US, Alaska, Hawaii, Canada, Mexico, US territories) can cut a North American list ([section 2.1](#21-itis)). But they cover every fish, minnows and darters included, not sport fish.
- **iNaturalist's species counts by place.** The API can rank the fish species most often recorded in a place. One example, for Ontario, Canada: 169 fish species have research-grade records. The top 25 mix sport fish (Smallmouth Bass, Largemouth Bass, Northern Pike, Walleye, Chinook Salmon) with minnows, Round Goby and darters ([API query][inat-api-species-counts]). Records of fish people saw aren't the same as fish people catch. So such a list still needs a human pass. Calls like this would happen at build time only, within the API limits.
- **FishBase country checklists** with its `GameFish` column would do the job, but they're CC BY-NC.
- **State and provincial agency lists.** Many agencies publish fish lists, such as record-fish lists. US federal works are public domain ([17 U.S.C. §105][usc-105]), but state works aren't covered by that rule, so copyright depends on each state. No state list was checked one by one.
- **Practicality.** One regional list is a few hours' work for someone who knows the fish there. Keeping many regions current is ongoing work that needs contributors. It also tilts creel towards the regions someone happened to curate.

## 3. Licences and creel

- **What creel may bundle.** The Free Software Foundation lists these as compatible with every GPL version: CC BY 4.0 ([GNU: CC BY][gnu-ccby]), CC0 ([GNU: CC0][gnu-cc0]) and public domain material ([GNU: public domain][gnu-pd]). CC BY-SA 4.0 is "one-way compatible with the GNU GPL version 3" only ([GNU: CC BY-SA][gnu-ccbysa]). creel is "GPL-2.0-or-later", so CC BY-SA data would push it to GPLv3. CC BY-NC is non-free ([GNU: CC BY-NC][gnu-ccbync]).
- **WordPress.org's rule.** "All code, data, and images … must comply with the GPL or a GPL-Compatible license" ([WordPress.org plugin guidelines, 1][wporg-guidelines]). creel ships from GitHub, not WordPress.org. But following the rule keeps that door open.
- **Credit.** Public domain and CC0 need no credit by law. ITIS asks for a citation, which a credits section in the readme can give. CC BY sources (COL, ASFIS) require credit in what ships.
- **Names on public species pages.** In the US, "words and short phrases such as names, titles, and slogans" can't be copyrighted ([37 CFR 202.1(a)][cfr-202-1]). So a species page may show "Largemouth Bass" or *Micropterus nigricans*, whichever list the name came from. What a licence or copyright protects is the list as a whole. In the EU there's also a "database right": the maker of a database can stop others from extracting "a substantial part" of it ([Directive 96/9/EC, art. 7][eu-db-directive]). It lasts fifteen years from completion, and longer when the database keeps being updated in a big way (art. 10). That matters for copying FishBase or the AFS list wholesale. It doesn't stop using public-domain, CC0 or CC BY data under their terms.
- **Descriptions and photos are a separate matter.** Don't ship them from these sources. FishBase photos carry their own copyrights ([FishBase][fishbase-cite]). WoRMS images are CC BY-NC-SA 4.0 by default ([WoRMS][worms-about]). A species page's description and photo are best left to the angler.

## 4. Head-to-head: 42 popular sport fish

To see how the sources do on fish that anglers actually catch, 42 popular sport fish were looked up in each one. The list: 15 North American freshwater, 9 North American saltwater, 9 European, and 9 from Australia, Asia, Africa and South America. A 43rd species, Australasian snapper, was dropped because the sources file it under different scientific names.

**Species with a common name, out of 42**

| Source | English | German | Spanish |
|---|---|---|---|
| ITIS | 36 | – | – |
| Wikidata | 35 (common-name property), 27 (label) | 33 (label) | – |
| ITIS + Wikidata together | 41 | – | – |
| iNaturalist | 42 | 39 | 41 |
| COL (FishBase) | 37 | – | – |
| FAO ASFIS | 40 (trade names) | – | – |

**The misses** (✓ = has an English name, – = species missing, ✗ = species present, no English name)

| Species | ITIS | Wikidata | iNaturalist | COL (FishBase) | ASFIS |
|---|---|---|---|---|---|
| *Micropterus nigricans*, Largemouth Bass (2023 name) | – | ✓ label (no FishBase ID) | ✓ | ✗ | – |
| *Micropterus salmoides* | ✓ "Largemouth Bass" | ✓ "Florida bass" | ✓ "Florida Bass" | ✓ "largemouth bass" | ✓ "Largemouth black bass" |
| *Hydrocynus vittatus*, tigerfish | ✗ | ✓ | ✓ | ✗ | ✓ |
| *Lates niloticus*, Nile perch | ✗ | ✓ ("African Snook") | ✓ | ✓ | ✓ |
| *Hucho taimen*, taimen | ✗ | ✓ | ✓ | ✗ | ✓ |
| *Arapaima gigas*, arapaima | ✗ | ✓ | ✓ | ✗ | ✓ |
| *Salminus brasiliensis*, golden dorado | ✗ | ✗ | ✓ | ✗ | ✓ |

ITIS has an English name for 23 of the 24 North American species (all but *M. nigricans*, which it lacks) and for all 9 European ones. Its other gaps are in South America, Africa and Asia, which is where Wikidata helps. Note that the Wikidata item for *M. nigricans* was found by name: it has no FishBase ID, so a build that picks fish by FishBase ID would miss it.

**Picking the right name is its own problem.** Every source lists several English names for a popular fish, and none marks the main one in its bulk files:

- ITIS: "Striped Bass" sits among eight other names, but it's the one cited to AFS.
- iNaturalist: "Green Fish" is the first name listed for Murray cod.
- COL: "steelhead trout" comes before "rainbow trout".
- Wikidata: "Allison's Tuna" is the first common name listed for yellowfin tuna.

The AFS citations in ITIS and Wikidata's labels are the best signals for picking a name.

## 5. Making and keeping a list

- **Suggestions, not ready-made species.** If creel made all 38,000 species as terms on activation, it would create 38,000 public species pages for fish the angler never caught, and long pick-lists in the admin. ADR 0001 also rules out a creel table for the list. So the list is a data file in the plugin. creel searches it when the angler types, and creates a species term only when one is picked. The species then holds its own names, so later list updates don't change it unasked.
- **Size.** Measured on the iNaturalist export, with scientific name, family and English names:

  | What's in it | Species | Size | Gzipped |
  |---|---|---|---|
  | One English name each | 37,279 | 1.6 MB | 0.46 MB |
  | All English names | 37,279 | 1.9 MB | 0.55 MB |
  | Only species with an English name | 19,017 | 1.3 MB | 0.40 MB |

  A list built from ITIS and Wikidata would be about the same size. Each extra language adds to it.
- **Searching it.** It's small enough to search on the server as the angler types, or to send to the browser once (about 0.5 MB). The front-end decisions will settle which. Typing "bass" will match many species worldwide, so results need a sensible order: the angler's own species first, then species with an official or English name. A popularity score per species, such as iNaturalist record counts, could come later.
- **The build script** lives in the repo and runs before a release (in CI, the automated build, or by hand), never on the angler's server:
  1. Download ITIS's SQLite zip (215 MB). Select the fish species, their English, Spanish and French names, and which AFS edition each name cites.
  2. Run a handful of Wikidata queries, split so each finishes inside 60 seconds. Fetch fish species with their ITIS IDs, labels and common names.
  3. Merge on the ITIS ID or the scientific name. ITIS wins where both have a species. Pick one display name per species: the AFS-cited name, else Wikidata's label if it isn't just the scientific name, else the first common name.
  4. Write the data file and a short report of what changed since the last release.
- **Refreshing.** Once a year is enough. Sport fish rarely change names, and when they do (Largemouth Bass in 2023) it's news among anglers. ITIS loads data monthly, and the AFS list appears about once a decade with addenda in between. Each refresh: run the script, read the report, commit. Estimate: about an hour a year.
- **Name changes must not rewrite the angler's data.** When a refresh renames a species the angler already has, creel can offer the new name. It shouldn't apply it silently. Storing the source's ID (ITIS ID or Wikidata ID) on each species makes that possible.
- **Regional packs** ([section 2.10](#210-regional-and-state-lists)): doable by hand, one region at a time. Not needed while search plus recent-species chips make picking fast.

## 6. Prior art

- **Fishbrain** (closed source, the biggest fishing app). It has its own species database: each species has a stable ID and a display name ([Fishbrain research](https://github.com/bennyp3333/creel/blob/research/fishbrain-data/docs/research/fishbrain-data.md)). When the angler logs a catch, it suggests species from the photo and the location. Location "can narrow down which species are found in that region, or state specifically". Its photo identification covers "over 300 species", up from about 80 US game fish, and it also suggests species from the angler's earlier catches ([Fishbrain: fish identification][fishbrain-id-blog]).
- **Anglers' Log** (open source, GPL-3.0, Flutter phone app). A species is just a name the angler types. No bundled species list was found in its app code. The only species list in the repo is demo data for its store screenshots ([species manager][anglers-log-species], [repository][anglers-log]).
- **Selfhostable Fishing Logbook** (open source, Apache-2.0). It ships 22 starter species as plain common names, all North American freshwater fish plus "Anything", and the angler edits them under Settings → Categories ([default list][shfl-defaults]).
- **WordPress.org.** On 2026-12-12, searches for "fishing log", "fishing", "angler", "fish catch" and "fish species" found no fishing-journal plugin ([plugin directory API][wporg-api-search]). The one species plugin, TankBud Species Cards, is for aquariums. It shows "live" cards from its own online catalog ([TankBud Species Cards][tankbud]), which is the runtime dependence creel rules out.
- **Pattern:** big apps keep a large proprietary list and lean on suggestions (location, photo, recent catches). Small open-source logs ship nothing, or a few hand-picked names for their author's region. None of the open-source ones found ships scientific names.

## 7. Recommendation for the grilling

1. **Ship a list.** It saves typing during the 300-catch back-fill, gives every species a correct scientific name, and avoids duplicates like "Smallie" next to "Smallmouth Bass". The angler can still add any species that's missing.
2. **As suggestions only.** A species becomes a creel species, with a public page, the first time it's picked.
3. **All fish species worldwide.** About 38,700 scientific names and about 12,900 English names, roughly 0.5 MB compressed. English names first. Spanish and French from ITIS, and other languages from Wikidata labels, can come later.
4. **From ITIS, filled in from Wikidata.** Both are licence-safe for a GPL plugin and need no credit by law. Credit ITIS anyway, as it asks.
5. **Kept current by a build script**, refreshed about once a year, for about an hour's work each time. Never rename the angler's species unasked.
6. **Alternatives the grilling may prefer:**
   - **iNaturalist alone.** Better names (twice the English coverage, 412 languages, already on the 2023 names) and one source instead of two. Pick it only if iNaturalist confirms in writing that its export may be bundled.
   - **ITIS alone.** The simplest first step: one download and no merging. North American names are fully covered. Elsewhere, anglers type more of their own species.
   - **No list.** Zero upkeep. The angler types each species once, and recent-species chips handle repeats. The angler fills in scientific names by hand.

## Open questions

1. **List or no list?** Ship a suggestion list (recommended), or start empty?
2. **Which source?** ITIS plus Wikidata (no licence doubt, recommended), iNaturalist (better names, licence unconfirmed), or ITIS alone (simplest)? If iNaturalist, who asks them, and is an email reply enough?
3. **When sources disagree on a scientific name**, which wins? ITIS still puts Largemouth Bass on *Micropterus salmoides*, while the 2023 AFS list says *M. nigricans*. Follow ITIS until it catches up, or keep a small hand-made list of corrections taken from the AFS changes?
4. **Name style:** AFS capitals ("Largemouth Bass"), or as each source stores it (ITIS mostly "largemouth bass")?
5. **Languages in the first release:** English only, or also ITIS's Spanish and French, or Wikidata labels in the site's language?
6. **Search order:** what puts "Largemouth Bass" above the other "bass" species when the angler types "bass"? The angler's own species first, then AFS-named ones, then the rest? Is a popularity score worth adding later?
7. **List updates and existing species:** when a refresh renames a species the angler already has, does creel offer the new name, ignore it, or show it as an "also known as" name?
8. **What a species stores from the list:** common name, scientific name, other names, the source's ID (ITIS or Wikidata), family? This overlaps with [Species catalog: does creel ship a starting list, and what does a species hold?](https://github.com/bennyp3333/creel/issues/34).
9. **Hybrids and "not sure" entries.** Anglers catch hybrids such as wipers, saugeyes and tiger muskies. ITIS files hybrid names under one parent species ("Wiper hybrid" under Striped Bass). Should creel allow a "species" that isn't a species, such as a hybrid or "Unknown bass"?
10. **Where the list is searched:** on the server as the angler types, or sent to the browser once? This is for the front-end work, not this list.
11. **Regional sport-fish packs:** leave them out of the first release (recommended)? Later, should they be contributed per region by anglers who know their waters?
12. **Facts this research couldn't confirm:**
    - AFS's own reuse terms (its site refused automated reading).
    - iNaturalist's Terms of Service wording on taxonomy data (same).
    - The IUCN Red List's terms (same).
    - Whether COL's fish names are truly CC BY, given that the FishBase source file says CC BY-NC.
    - A licence statement on the ASFIS page itself.
    - Today's FishBase totals (its published figures are from 2015).

<!-- Link references -->

[itis-terms]: https://www.itis.gov/privacy.html
[itis-downloads]: https://www.itis.gov/downloads/index.html
[itis-sqlite]: https://www.itis.gov/downloads/itisSqlite.zip
[itis-actino]: https://www.itis.gov/servlet/SingleRpt/SingleRpt?search_topic=TSN&search_value=161061
[itis-whatsnew]: https://www.itis.gov/whatsnew.html
[wd-licensing]: https://www.wikidata.org/wiki/Wikidata:Licensing
[wdqs-manual]: https://www.mediawiki.org/wiki/Wikidata_Query_Service/User_Manual
[wd-q755105]: https://www.wikidata.org/wiki/Q755105
[wd-q142210935]: https://www.wikidata.org/wiki/Q142210935
[inat-dwca]: https://www.inaturalist.org/taxa/inaturalist-taxonomy.dwca.zip
[inat-api-doc]: https://github.com/inaturalist/iNaturalistAPI/blob/main/lib/views/swagger_v1.yml.ejs
[inat-api-species-counts]: https://api.inaturalist.org/v1/observations/species_counts?taxon_id=47178&place_id=6883&quality_grade=research
[cb-inat]: https://api.checklistbank.org/dataset/139831
[col-2023-news]: https://github.com/CatalogueOfLife/portal/blob/master/src/content/news/2023-06-27-annual-release.md
[col-2025-news]: https://github.com/CatalogueOfLife/portal/blob/master/src/content/news/2025-07-09-annual-release.md
[col-api-base]: https://api.checklistbank.org/dataset/3LR
[col-api-xr]: https://api.checklistbank.org/dataset/3LXR
[col-license-enum]: https://github.com/CatalogueOfLife/backend/blob/master/vocab/src/main/java/life/catalogue/api/vocab/License.java
[col-assembly]: https://github.com/CatalogueOfLife/portal/blob/master/src/content/articles/building/assembly.md
[col-download]: https://github.com/CatalogueOfLife/portal/blob/master/src/content/articles/data/download.mdx
[cb-1010]: https://api.checklistbank.org/dataset/1010
[cb-1010-archive]: https://api.checklistbank.org/dataset/1010/archive
[cb-iucn]: https://api.checklistbank.org/dataset/53131
[cb-search-example]: https://api.checklistbank.org/dataset/3LR/nameusage/search?TAXON_ID=8VR36&rank=species&status=accepted&limit=0&facet=environment
[worms-about]: https://www.marinespecies.org/about.php
[fishbase-cite]: https://www.fishbase.se/summary/citation.php
[fishbase-home]: https://www.fishbase.se/home.htm
[gbif-api-fishbase]: https://api.gbif.org/v1/dataset/197908d0-5565-11d8-b290-b8a03c50a862
[hf-fishbase]: https://huggingface.co/datasets/cboettig/fishbase
[gbif-api-backbone]: https://api.gbif.org/v1/dataset/d7dddbf4-2cf0-4f39-9b2a-bb099caae36c
[gbif-blog-xr]: https://data-blog.gbif.org/post/catalogue-of-life-taxonomic-backbone/
[gbif-backbone-zip]: https://hosted-datasets.gbif.org/datasets/backbone/current/backbone.zip
[nfjc]: https://www.asih.org/nfjc
[afs-oc]: https://afs-oc.org/changes-to-fish-names-2023
[eschmeyer]: https://www.calacademy.org/scientists/projects/eschmeyers-catalog-of-fishes
[eschmeyer-counts]: https://researcharchive.calacademy.org/research/ichthyology/catalog/SpeciesByFamily.asp
[asfis-zip]: https://www.fao.org/fishery/static/ASFIS/ASFIS_sp.zip
[fao-methods]: https://www.fao.org/statistics/methods-and-standards/fishery-and-aquaculture/en
[fao-db-terms]: https://www.fao.org/contact-us/terms/db-terms-of-use/en/
[usc-105]: https://www.law.cornell.edu/uscode/text/17/105
[gnu-ccby]: https://www.gnu.org/licenses/license-list.html#ccby
[gnu-cc0]: https://www.gnu.org/licenses/license-list.html#CC0
[gnu-ccbysa]: https://www.gnu.org/licenses/license-list.html#ccbysa
[gnu-ccbync]: https://www.gnu.org/licenses/license-list.html#CC-BY-NC
[gnu-pd]: https://www.gnu.org/licenses/license-list.html#PublicDomain
[wporg-guidelines]: https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/
[cfr-202-1]: https://www.law.cornell.edu/cfr/text/37/202.1
[eu-db-directive]: https://eur-lex.europa.eu/legal-content/EN/TXT/?uri=CELEX:31996L0009
[fishbrain-id-blog]: https://fishbrain.com/blog/fishing-news/new-and-improved-fish-identification
[anglers-log]: https://github.com/cohenadair/anglers-log
[anglers-log-species]: https://github.com/cohenadair/anglers-log/blob/master/mobile/lib/species_manager.dart
[shfl-defaults]: https://github.com/cacher300/Selfhostable-Fishing-Logbook/blob/main/schema/default-logbook.json
[wporg-api-search]: https://api.wordpress.org/plugins/info/1.2/?action=query_plugins&request%5Bsearch%5D=fishing%20log
[tankbud]: https://wordpress.org/plugins/tankbud-species-cards/
