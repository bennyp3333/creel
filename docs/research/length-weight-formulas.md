# Size estimates: where can creel get length-to-weight formulas, and under what licence?

Research for [Size estimates: where can creel get length-to-weight formulas, and under what licence?](https://github.com/bennyp3333/creel/issues/118). It feeds the grilling [Size estimates: where do they show, and how does the Biggest sort work?](https://github.com/bennyp3333/creel/issues/119).

Researched 2026-12-17. The counts below were measured on these files, not copied from the sources' own claims, unless a line says otherwise:

- FishBase's tables as published on Hugging Face, snapshot v25.04: `poplw` (the length-weight studies), `estimate` (FishBase's one formula per species) and `species` ([Hugging Face: cboettig/fishbase][hf-fishbase]).
- `WSlit.csv`, the list of standard-weight equations in the R package FSA, version 0.10.2 of 2026-11-24 ([FSA: WSlit.csv][fsa-wslit-csv], [FSA: DESCRIPTION][fsa-description]).
- creel's own [`data/species-list.json`][creel-species-list], built 2026-12-13: 38,210 species.
- Wikidata, queried live on 2026-12-17.

The scripts that made the counts were throwaway and aren't committed. Species were matched by scientific name, and FSA's list (which has only English names) by English name through the species list. Some pages refused automated reading (the American Fisheries Society's site, several court-opinion sites, Michigan DNR's manual, EUR-Lex). Where that left a fact unconfirmed, the text says so.

This is research, not a decision, and not legal advice. The grilling decides with the owner.

## Answer

**Bottom line.** There's one source creel can safely ship: the **standard-weight (Ws) equations** that North American fisheries scientists publish for sport fish. A free, maintained list of all of them comes inside the R package FSA, licensed GPL-2.0-or-later, the same licence as creel. That list covers **about 100 species**, nearly all North American freshwater fish. It has **13 of the 14 sport fish** the ticket names. Only coho salmon is missing. Steelhead uses the rainbow trout equation. FishBase covers almost every fish in the world, but its licence forbids commercial use. So creel can't ship FishBase's numbers, and it shouldn't fetch them on the angler's site either.

**In plain terms:**

1. **A single formula is a fact.** In the US, nobody can copyright a formula or a fact ([section 3.1](#31-is-a-formula-a-fact)). So creel may copy one published formula from the paper that published it.
2. **A whole table of formulas is different.** Someone's collection of formulas can be protected two ways:
   - by copyright, if choosing and estimating the numbers took judgment;
   - in the EU, by a "database right". This right protects the work of building a database, even when every fact in it is free.

   FishBase's table may be protected both ways, and its CC BY-NC licence (non-commercial use only) permits copying it only for non-commercial purposes ([section 3.2](#32-database-rights)).
3. **"Non-commercial" can't be promised for every angler.** creel is GPL software that anyone may use, sell or run on a business site. The GPL also forbids adding a "non-commercial only" condition. A catch page that also shows affiliate links may count as commercial, and creel can't decide that for each site ([sections 3.3–3.5](#33-what-cc-by-nc-allows)).
4. **The Ws equations are free to ship.** Each one is a published formula, and FSA's collection of them is GPL. creel only needs a credit in its readme. The public pages need no credit line ([section 3.6](#36-the-standard-weight-equations)).

**What an estimate from a Ws equation means.** It's the weight of a fish **in good condition**, not of an average fish. Nearly every Ws equation is set at the 75th percentile: heavier than three in four fish populations' averages. For the named sport fish it usually gives 5–28% more than FishBase's average formula. Walleye and chinook salmon come out lighter ([section 4.4](#44-what-the-number-means)). The Ws equations are almost all for **total length** (snout to the tip of the pinched tail), and all 14 named fish's are. Each holds only above a minimum length, such as 6 inches for largemouth bass ([section 4](#4-what-a-formula-assumes)).

**The sources at a glance**

| Source | Licence | Can creel ship its formulas? | Species on creel's species list with a formula | The 14 sport fish the ticket names | Length type, units |
|---|---|---|---|---|---|
| [FishBase](#21-fishbase), its one formula per species | CC BY-NC 4.0 | No | 33,469 (88%). Only 5,569 (15%) rest on that species' own studies; the rest are borrowed from related fish | 14 of 14. Chinook and coho are borrowed from other *Oncorhynchus* | Total length, cm, g |
| [FishBase](#21-fishbase), its table of single studies | CC BY-NC 4.0 (the table) | Not the table. One formula from its original paper, yes | 7,009 (18%) have at least one study | 14 of 14 (chinook and coho: one study each) | Mixed: 65% total, 18% standard, 11% fork length |
| [Ws equations, from FSA](#22-standard-weight-ws-equations) | GPL-2.0-or-later | **Yes** | 96 (0.25%), plus 3 hybrids that aren't on the list | 13 of 14 (no coho; steelhead uses rainbow trout's) | Total length (235 of 257 rows); mm and g, or inches and lb |
| [Wikidata](#23-wikidata) | CC0 | Nothing to ship | 0. It has no property for a formula | 0 | – |
| [NOAA survey report](#24-government-reports) (Northwest Atlantic, 2003) | Public domain | Yes | 74 species (not matched to the list) | Not checked | Not checked |

**Recommendation.** Build creel's formulas from FSA's Ws list as **creel's own small file**, about 100 rows, kept apart from the species list. Each row holds a scientific name, the formula, its length type and minimum length, and the paper it came from ([section 5](#5-upkeep)). Coverage is then the North American freshwater sport fish, and three common hybrids (tiger muskie, saugeye, wiper). Saltwater fish and most fish outside North America get no estimate. Asking FishBase for written permission is the only route to worldwide coverage ([section 6](#6-recommendation)).

The rest of this file gives the evidence.

---

## Words used here

- **Length-weight formula**: weight = a × length^b, one per species (or per population). *a* and *b* are the formula's two numbers. *b* is usually close to 3, since a fish twice as long is roughly eight times as heavy ([Froese, Thorson & Reyes 2014][bayes-lwr]). Scientists often write it with logarithms: log₁₀(W) = log₁₀(a) + b·log₁₀(L).
- **Total length (TL)**: snout to the tip of the tail, mouth closed, tail lobes pressed together. **Fork length (FL)**: snout to the fork of the tail. **Standard length (SL)**: snout to the end of the backbone, tail fin left out. A formula only works with the length type it was made for.
- **Standard weight (Ws)**: the weight of a fish of a given length in good condition. Fisheries biologists compare a fish's real weight with it to judge how well fed a population is. **Relative weight (Wr)** is 100 × the real weight ÷ Ws, so 100 means the fish weighs exactly its standard weight ([FSA: computing relative weights][fsa-wr-article]).
- **Percentile**: the 75th percentile of a set of numbers is the value three quarters of them fall below.
- **Licence words**, as in the [species-list research][sl-research]: **public domain** and **CC0** mean anyone may use it. **CC BY** means free use with credit. **CC BY-NC** means free only for non-commercial use, with credit. **GPL-compatible** means creel may ship it.
- **Database right**: an EU right that protects the work of building a database, separate from copyright ([section 3.2](#32-database-rights)).

## 1. What creel needs

From the decisions so far:

- A catch's **Size** is its length and weight, "either of which may be missing" ([GLOSSARY.md][creel-glossary]). A size estimate fills in the missing one from the other.
- A journal uses one **Unit system**: inches, pounds and ounces, or centimetres and kilograms ([GLOSSARY.md][creel-glossary]). A formula in any units can be converted to either.
- A species remembers its scientific name and the species list's fish it came from, as term meta ([`includes/class-species.php`][creel-class-species]). So creel can find a species' formula by either. A species the angler adds by hand, such as a hybrid ("Tiger Muskie"), has no list fish ([GLOSSARY.md][creel-glossary]).
- creel's data is built by a script before a release, "never on a site" ([README.md][creel-readme]). creel can't depend on an outside service while it runs ([species-list research, section 1][sl-research]).
- The roadmap review brought back size estimates and a "Biggest" sort ([Roadmap: which deferred items come back for this release?][issue-102]).

## 2. The sources

### 2.1 FishBase

FishBase is the best-known fish database. It gathers length-weight formulas from published studies, and works out one formula for every species.

- **Licence: no commercial use.**
  - "This work is licensed under Attribution-NonCommercial 4.0 International."
  - Text and numbers may go on other websites "for non-commercial use", "clearly identified as coming from FishBase" and "with a backward link to the respective source page" ([FishBase: citation][fishbase-cite]).
  - The FishBase API's documentation says it "is free for non-commercial use with attribution", and "Commercial users should first contact Fishbase maintainers" ([FishBase API: license][fishbase-api-license]).
  - FishBase's manual adds that values taken from a FishBase table should cite the original data's authors ([FishBase: how to cite][fishbase-howtocite]).
  - The Hugging Face snapshots of its tables are marked CC BY-NC 4.0 too ([Hugging Face: cboettig/fishbase][hf-fishbase]).
- **Who makes it.** FishBase is hosted by Quantitative Aquatics, a non-profit in the Philippines. A consortium of 12 members guides it, among them GEOMAR in Germany, the Muséum National d'Histoire Naturelle in France and the Swedish Museum of Natural History ([FishBase: home][fishbase-home]).
- **Single studies (measured).** The `poplw` table holds 25,730 formulas for 7,371 species. Each records its study's length type, sex, place, number of fish and length range.
  - Length types: total length 16,613, standard length 4,554, fork length 2,916. Another 1,647 are other types or blank.
  - Studies per species: 3,090 species have one study, 2,959 have 2–4, 831 have 5–9 and 491 have 10 or more.
  - FishBase works in centimetres and grams: "The units of length and weight in FishBase are centimeter and gram" ([FishBase: the LENGTH-WEIGHT table][fishbase-lw-manual]).
- **One formula per species (measured).** The `estimate` table gives a formula for 35,743 species. It says what each formula rests on:

  | What the formula rests on | Species |
  |---|---|
  | Only this species' own studies | 1,070 |
  | This species' studies plus its genus, same body shape | 2,033 |
  | This species' studies plus its family, same body shape | 2,754 |
  | Its genus, same body shape (no studies of its own) | 5,145 |
  | Its family, same body shape | 18,577 |
  | All fish of its body shape | 6,164 |

  So about 5,900 species have a formula that rests at least partly on studies of that species. The rest have one borrowed from relatives of the same shape. The species page shows this formula. For largemouth bass it reads "a=0.01047 (0.00905 - 0.01211), b=3.08 (3.04 - 3.12), in cm total length, based on LWR estimates for this species" ([FishBase: *Micropterus salmoides*][fishbase-lmb]).
- **How it picks one formula.** FishBase uses the Bayesian method of Froese, Thorson & Reyes (2014). It combines all studies of a species, and for data-poor species "studies of closely related species with the same body shape". It gave estimates "for practically all known 32,000 species of fishes" ([Froese, Thorson & Reyes 2014][bayes-lwr]). The paper's rules:
  - It used only studies in total or fork length, fitted the standard way. Studies FishBase staff had marked as questionable were left out.
  - It weighted each study by a quality score, such as how well its formula fitted its data.
  - In 2012 that left 5,150 studies of 1,821 species.
- **Coverage of creel's species list (measured).** Matched by scientific name:
  - 7,009 species (18%) have at least one study. 5,380 have one in total length.
  - 33,469 (88%) have FishBase's one formula. Only 5,569 (15%) of those rest on that species' own studies.
- **The named sport fish.** All 14 have studies, from 84 (brown trout) and 118 (northern pike) down to one each for chinook and coho salmon. FishBase's one formula for 12 of them rests on "LWR estimates for this species". For chinook and coho it rests on "LWR estimates for this Genus-body shape". So those two get the same formula as each other. *Micropterus nigricans*, the 2023 name for largemouth bass, has no FishBase entry in this snapshot. Its formula sits on *M. salmoides*.

### 2.2 Standard-weight (Ws) equations

A standard-weight equation gives the weight of a fish of a given length **in good condition**. Biologists use it to judge how well fed a population is. Each is built from length and weight data from many populations of one species, across its range. A 2026 revision for Northern Pikeminnow, for example, "compiled data from 100,663 Northern Pikeminnow from 114 populations" in four US states and British Columbia ([USGS: Northern Pikeminnow Ws][usgs-pikeminnow]).

- **The 75th percentile.** Most equations use the "regression-line-percentile" (RLP) method of Murphy, Brown & Springer (1990). Newer ones use the "empirical percentile" (EmP) method of Gerow, Anderson-Sprecher & Hubert (2005) ([FSA: WSlit documentation][fsa-wslit-doc]). Both usually take the 75th percentile of the populations' weights at each length. A 2021 US Geological Survey paper, for example, proposes "using the 75th percentile linear EmP Ws equation for Utah Chub between 90 and 410 mm TL" ([USGS: Utah Chub Ws][usgs-utah-chub]). The RLP method "often leads to length-related biases", so newer equations increasingly use EmP ([USGS: Gerow et al. 2005][usgs-gerow]). (The 1990 paper itself is behind a paywall and wasn't read.)
- **Form and units.**
  - Most Ws equations are written log₁₀(Ws) = a′ + b·log₁₀(TL), "where Ws is weight in grams and TL is in millimeters". Each has an English version, in pounds and inches ([USGS: Utah Chub Ws][usgs-utah-chub]). That's the same curve as W = a × L^b, with a = 10^a′.
  - Some newer equations add a third, "quadratic" term. That bends the curve, so it no longer has the W = a × L^b shape ([FSA: computing relative weights][fsa-wr-article]).
- **Length range.** Each equation has a "Minimum total length … for which the equation should be applied", and sometimes a maximum ([FSA: WSlit documentation][fsa-wslit-doc]). FSA drops the standard weight for a fish outside that range ([FSA: computing relative weights][fsa-wr-article]).
- **Where they're published.** Each equation is published in its own paper, mostly in fisheries journals. Neumann, Guy & Willis (2012), a chapter of the American Fisheries Society's book *Fisheries Techniques*, collects them ([FSA: WSlit documentation][fsa-wslit-doc]). Agencies also publish tables from them. Florida's FWC, for example, lists "Standard weights for different sizes of common sport fishes caught in Florida" ([Florida FWC: condition table][fwc-condition]).

**FSA's list of them.** FSA is an R package for fisheries analysis, licensed "GPL (>= 2)" ([FSA: DESCRIPTION][fsa-description]). Its data set `WSlit` holds "Parameters for all known standard weight equations". It notes that most "can be found in Neumann et al. (2012)" ([FSA: WSlit documentation][fsa-wslit-doc]).

- **Contents (measured).** 257 rows, under 128 names. Each row has the species, a sub-group, the length type, units, percentile, method, minimum and maximum length, the two or three numbers, and the paper.
  - **Length type.** Total length in 235 rows, fork length 7, and two others ("BL" and "CL") in 15.
  - **Percentile.** The 75th in 239 rows, the 50th in 11, the 25th in 7.
  - **Method.** RLP 188, EmP 65, other 4.
  - **Quadratic.** 44 of the 154 metric rows have a quadratic term.
  - **Repeats.** Most equations appear twice, in metric and in English units: there are 154 metric rows and 103 English ones. Some sub-groups are listed twice, under a "group" column and in the name, such as "Brook Trout (lotic)".
- **Species.** The 128 names come down to 103 fish once sub-groups are folded in, such as "Rainbow Trout (lentic)" and "(lotic)". Of those 103:
  - 98 are species. "Lake Herring" and "Cisco" are the same species, *Coregonus artedi*.
  - The rest are 3 hybrids under 4 names: Tiger Muskellunge, Saugeye, and Palmetto Bass (also listed as "Striped Bass X White Bass").
  - Most are North American freshwater fish. A few come from elsewhere, such as the European chub, marble trout, Nile tilapia and pejerrey.
- **Coverage of creel's species list (measured).** 96 of the 98 species are on it: 88 matched by English name and 8 more by scientific name. The two not found were the Ankara nase and the South European roach, perhaps under other scientific names. Seven English names match more than one fish on the list. "Rock Bass", for example, matches *Ambloplites rupestris* and three groupers. So the match must be checked by hand. The 3 hybrids aren't on the species list, which holds species only.
- **Kept current.** FSA's maintainers changed `WSlit.csv` nine times between April 2025 and August 2026. They added species (Lake Chubsucker, Northern Snakehead, Goldeye, Flier, Longear Sunfish, a revised Northern Pikeminnow) and made "Updates for Spotted and Alabama Bass" ([FSA: WSlit.csv history][fsa-wslit-history]). The file now marks the 2025 Alabama Bass and Spotted Bass equations "RETRACTED" ([`WSlit.csv`][fsa-wslit-csv]).
- **The named sport fish.** All total length, 75th percentile, no maximum length:

  | Fish | Equation's paper | Method | Minimum length | Sub-groups |
  |---|---|---|---|---|
  | Rainbow trout (steelhead included) | Simpkins and Hubert (1996) | RLP | 4.75 in (120 mm) | Lotic (rivers) and lentic (lakes) |
  | Brown trout | Milewski and Brown (1994); Hyatt and Hubert (2001b) | RLP | 5.5 in (140 mm) | Lotic and lentic, from different papers |
  | Brook trout | Hyatt and Hubert (2001a) | RLP | 4.75 in (120 mm) | One "overall", plus an Appalachian one (Harris et al. 2021, quadratic) |
  | Lake trout | Piccolo et al. (1993) | RLP | 11 in (280 mm) | – |
  | Chinook salmon | Halseth et al. (1990) | RLP | 8 in (200 mm) | – |
  | **Coho salmon** | **None** | – | – | – |
  | Smallmouth bass | Kolander et al. (1993) | RLP | 6 in (150 mm) | – |
  | Largemouth bass | Henson (1991) | RLP | 6 in (150 mm) | – |
  | Walleye | Murphy et al. (1990) | RLP | 6 in (150 mm) | A separate one for 30–149 mm young fish |
  | Northern pike | Anderson and Neumann (1996) | RLP | 4 in (100 mm) | – |
  | Muskellunge | Neumann and Willis (1994) | RLP | 15 in (380 mm) | Male, female and overall |
  | Yellow perch | Willis et al. (1991) | RLP | 4 in (100 mm) | – |
  | Bluegill | Hillman (1982) | Other | 3 in (80 mm) | – |
  | Channel catfish | Brown et al. (1995) | RLP | 2.75 in (70 mm) | – |

  Sources: the rows of [`WSlit.csv`][fsa-wslit-csv].

  - **Steelhead.** creel's species list has "Steelhead" as an English name of *Oncorhynchus mykiss*, beside "Rainbow Trout" ([`data/species-list.json`][creel-species-list]). So a steelhead picked from the list gets the rainbow trout equation. This research didn't check whether that equation's data included sea-run fish.
  - **Largemouth bass.** Henson's equation dates from 1991, before the 2023 split of largemouth bass into *M. nigricans* and *M. salmoides* ([species-list research, section 2.7][sl-research]). creel's species list keeps "Largemouth Bass" on *M. salmoides*, so the two match today.
  - **Hybrids.** Tiger muskellunge (from 9.5 in), saugeye (from 6.75 in) and palmetto bass, or wiper (from 4.5 in), have equations too ([`WSlit.csv`][fsa-wslit-csv]).

### 2.3 Wikidata

- **No formula property.** A search of Wikidata's properties for "length-weight", "length weight relationship", "allometric", "condition factor" and "standard weight" found none ([Wikidata API: property search][wd-prop-search]).
- **A few sizes, no formulas.** It has general properties for "mass" ([P2067][wd-p2067]) and "length" ([P2043][wd-p2043]). Of the fish items with a FishBase ID, only 10 have a mass and 24 a length (query service, 2026-12-17).
- **Verdict:** nothing to use.

### 2.4 Government reports

- **US federal works are public domain** ([17 U.S.C. §105][usc-105]). Federal fisheries scientists publish length-weight formulas from their own surveys.
- **Example.** NOAA Technical Memorandum NMFS-NE-171 (Wigley, McBride & McHugh 2003) has formulas for 74 fish species from bottom-trawl surveys of the Northwest Atlantic. The NOAA library marks it "Public Domain" ([NOAA repository][noaa-tm171]). NOAA still uses it as "the basis of length-weight conversion factors" for estimating discarded fish ([NOAA NEFSC: length-to-weight conversion][noaa-nemis]). Its PDF and data file couldn't be downloaded during this research. So its species, length types and units weren't checked.
- **Use for creel:** a possible way to fill single gaps, such as coho salmon or a saltwater sport fish, if a federal report publishes a formula for it. None was found for coho in this research.

### 2.5 Other compilations

- **Carlander's *Handbook of Freshwater Fishery Biology* (1969)** collects weight-length equations for North American freshwater fish, and was used to build some standard-weight equations. A 2011 paper reports that it "contains numerous errors in listed weight-length equations" ([Daviscourt, Huertas & Courtney 2011][arxiv-carlander]). It's a book, and its licence wasn't checked. Not recommended.

## 3. Licences and creel

### 3.1 Is a formula a fact?

- **In the US, yes.** The US Copyright Office won't register "Mathematical principles, formulas, algorithms, or equations" ([Compendium, §313.3(A)][compendium-300]). "Facts are not copyrightable", and "theories, predictions, or conclusions that are asserted to be facts are uncopyrightable, even if the assertion of fact is erroneous or incorrect" ([Compendium, §313.3(C)][compendium-300]). That rests on the Supreme Court's *Feist* decision: facts "are never original" ([Compendium, §313.3(C)][compendium-300]). So a published formula's two numbers are free to copy, one formula at a time.
- **But a collection can be protected.** A collection of facts is protected "only 'if it features an original selection or arrangement'" ([Compendium, §313.3(C)][compendium-300]).
- **And estimates that took judgment can be protected.** A federal court summed up two appeals-court cases:
  - In *CDN v. Kapes*, a dealer's estimates of what coins are worth "were sufficiently creative to warrant copyright protection".
  - In *CCC v. Maclean Hunter*, the editors' used-car values "were not preexisting facts", but predictions "based on a multitude of data sources as well as professional judgment and expertise".

  That court concluded that a collection may be protected if there is "a minimum level of creativity, either in the production of the data compiled or in the selection and arrangement" ([*Jacobsen v. Katzer*, N.D. Cal. 2009, order of 2009-12-10][jacobsen-order]).
- **What that means here.**
  - Taking one formula from the paper that published it is safe.
  - FishBase's one formula per species is closer to the coin and car estimates. It comes from FishBase's own model, with its choices of prior values, body-shape groups and quality scores ([Froese, Thorson & Reyes 2014][bayes-lwr]). Its table of single studies is a selection of its own too, from which questionable studies are dropped.
  - Whether either is protected in the US is untested. A wholesale copy is the risky case.

### 3.2 Database rights

- **The EU right.** The maker of a database that took "a substantial investment" may "prevent extraction and/or re-utilization of the whole or of a substantial part" of its contents ([Directive 96/9/EC, art. 7(1)][eu-db-art7]).
  - It applies "irrespective of eligibility of the contents … for protection by copyright" (art. 7(4)). So it protects a table of facts.
  - "Repeated and systematic extraction" of small parts isn't allowed either (art. 7(5)).
  - A lawful user may take "insubstantial parts … for any purposes whatsoever" ([art. 8(1)][eu-db-art8]).
  - There's "no bright line test for what constitutes a 'substantial portion'" ([Creative Commons FAQ][cc-faq]).
- **Who has it.** The right covers databases whose makers are EU nationals or residents, or EU companies ([art. 11][eu-db-art11]). FishBase's host is in the Philippines, while several of its consortium members are EU institutions ([FishBase: home][fishbase-home]). Whether FishBase holds the right wasn't settled.
- **In the US,** only copyright ([section 3.1](#31-is-a-formula-a-fact)) protects a database. The Supreme Court rejected protecting work "solely as a 'reward for the hard work'" of making it: "copyright rewards originality, not effort" ([Compendium, §310.7, quoting *Feist*][compendium-300]).

### 3.3 What CC BY-NC allows

- **The definition.** "NonCommercial means not primarily intended for or directed towards commercial advantage or monetary compensation" ([CC BY-NC 4.0, §1][cc-bync-legal]).
- **Database rights.** The licence also covers database rights. It allows extracting "all or a substantial portion of the contents" for non-commercial purposes only ([CC BY-NC 4.0, §4][cc-bync-legal]).
- **Free uses stay free.** Where an exception to copyright applies, "this Public License does not apply" ([§2(a)(2)][cc-bync-legal]). The licence doesn't "reduce, limit, restrict, or impose conditions on any use" that needs no permission ([§8(a)][cc-bync-legal]). Creative Commons' FAQ says "Facts are not subject to copyright". It also says "use of the facts and ideas embedded within the contents will not require attribution" ([Creative Commons FAQ][cc-faq]).
- **So:** copying one fact from FishBase is outside the licence. Copying FishBase's table, or a substantial part of it, is inside it, and must be non-commercial with credit.

### 3.4 Can creel ship FishBase's numbers?

No.

- **The GPL forbids the condition.** creel is GPL-2.0-or-later. The GPL says: "You may not impose any further restrictions on the recipients' exercise of the rights granted herein" ([GPLv2, §6][gpl2]). Anyone may sell copies of creel or run it on a business site. A "non-commercial only" table inside it would take that right away.
- **GNU calls it non-free.** The Free Software Foundation calls CC BY-NC non-free "because there are restrictions on charging money for copies" ([GNU: CC BY-NC][gnu-ccbync]).
- **WordPress.org forbids it.** Its directory requires that "All code, data, and images … must comply with the GPL or a GPL-Compatible license" ([WordPress.org plugin guidelines, 1][wporg-guidelines]). creel ships from GitHub, but the [species-list research][sl-research] keeps that door open.
- **Only FishBase can change this.** Its API documentation asks commercial users to contact the maintainers ([FishBase API: license][fishbase-api-license]). Written permission to ship the formulas under a GPL-compatible licence would change the answer. Nobody has asked yet.

### 3.5 Can the angler's site fetch FishBase's numbers instead?

Not a good idea.

- **It breaks a creel rule.** creel's data is built "never on a site" ([README.md][creel-readme]), and creel doesn't depend on outside services while it runs ([species-list research][sl-research]).
- **The angler becomes the licensee.** Their site would have to be non-commercial. Each page that shows the numbers would need FishBase's credit, "with a backward link to the respective source page" ([FishBase: citation][fishbase-cite]).
- **Is a journal with affiliate links commercial? Nobody can say for sure.**
  - What counts is "the primary purpose of the reuse", and "NonCommercial turns on the use, not the identity of the reuser" ([CC wiki: NonCommercial interpretation][cc-nc-wiki]). Creative Commons' FAQ adds: "Whether a use is commercial will depend on the specifics of the situation and the intentions of the user" ([Creative Commons FAQ][cc-faq]). Neither page gives an example about ads or affiliate links.
  - A creel catch page can show the angler's gear with affiliate links, which earn a commission, and a disclosure saying so ([GLOSSARY.md][creel-glossary], [affiliate-links research][aff-research]). A page whose shop links pay its owner is arguably partly "directed towards … monetary compensation".
  - creel is for any angler, and nothing stops a business, such as a fishing guide, from running it.
  - So creel can't promise any angler that their use is non-commercial.

### 3.6 The standard-weight equations

- **Each one is a published formula.** So it's a fact in the US ([section 3.1](#31-is-a-formula-a-fact)).
- **FSA's collection is GPL.** FSA's `WSlit` is licensed "GPL (>= 2)" ([FSA: DESCRIPTION][fsa-description]). creel is GPL-2.0-or-later, so it may copy the collection as it stands.
- **Database rights don't get in the way.** Whatever rights FSA holds in its collection, its GPL licence allows the copy.
- **Credit.**
  - The law asks for none on the public pages. Facts need no credit. The GPL covers copies of creel, not what a site shows: "the output from the Program is covered only if its contents constitute a work based on the Program" ([GPLv2, §0][gpl2]).
  - The copy in creel must "keep intact all the notices that refer to this License" ([GPLv2, §1][gpl2]). A line in the readme's Credits section crediting FSA, as it already credits ITIS and Wikidata ([README.md][creel-readme]), plus each equation's paper in the data file, covers that.
  - Fisheries scientists cite each equation's paper, as FSA does in its `source` column.

## 4. What a formula assumes

### 4.1 Length type

- **Anglers measure total length.** North Dakota's Game and Fish Department, for example: "lay it flat on its side with its mouth closed", and measure "from the nose to the tip of the tail when the tail lobes are pressed together" ([North Dakota Game and Fish][ndgf-measure]).
- **Some saltwater rules use fork length.** Florida measures amberjacks, cobia, dolphin, bluefish, king and Spanish mackerel and others "to the center of the fork in the tail" ([Florida FWC: fish measurement][fwc-measure]).
- **The Ws equations** are total length in 235 of 257 rows, and in every row for the 14 named fish ([`WSlit.csv`][fsa-wslit-csv]).
- **FishBase's one formula per species** is "in cm total length" ([FishBase: *Micropterus salmoides*][fishbase-lmb]). Its single studies are a mix: 65% total, 18% standard, 11% fork length (measured).
- **So creel's length must mean total length** for an estimate to be right. The glossary's Size doesn't say which length it is today ([GLOSSARY.md][creel-glossary]). A fork length typed into a total-length formula gives too light a fish.

### 4.2 Units

- **FishBase** uses centimetres and grams ([FishBase: the LENGTH-WEIGHT table][fishbase-lw-manual]).
- **Ws equations** use millimetres and grams, with a matching version in inches and pounds ([USGS: Utah Chub Ws][usgs-utah-chub]). They're written with base-10 logarithms: "never use the natural log with standard weight calculations" ([FSA: computing relative weights][fsa-wr-article]).
- **Either converts exactly** to creel's Unit system. Storing one form, such as metric, is enough.

### 4.3 One formula among many studies

- **FishBase** combines every usable study into one formula with its Bayesian method. Better studies count for more, and relatives fill in for species with few studies ([section 2.1](#21-fishbase)).
- **A Ws equation is one formula per species by design.** It's built from many populations at once ([section 2.2](#22-standard-weight-ws-equations)). Where scientists made more than one, they're for sub-groups, which creel must choose between:
  - rivers or lakes (rainbow, brown and cutthroat trout);
  - male, female or overall (muskellunge, paddlefish);
  - a region (Appalachian brook trout);
  - small fish (walleye under 150 mm).

  Newer equations replace older ones, and some are retracted ([FSA: WSlit.csv history][fsa-wslit-history]).

### 4.4 What the number means

- **FishBase's formula is an average fish.** It combines studies of whole samples ([Froese, Thorson & Reyes 2014][bayes-lwr]).
- **A Ws equation is a well-fed fish.** It sits at the 75th percentile ([section 2.2](#22-standard-weight-ws-equations)).
- **The difference, computed for this research** from each source's numbers (FishBase v25.04's one formula; FSA's metric Ws, lotic for rainbow and brown trout, overall for brook trout, walleye and muskellunge). These are worked examples, not weighed fish:

  | Fish | Total length | FishBase | Ws | Ws compared with FishBase |
  |---|---|---|---|---|
  | Largemouth bass | 20 in | 4.14 lb | 4.69 lb | +13% |
  | Smallmouth bass | 18 in | 2.63 lb | 3.36 lb | +28% |
  | Walleye | 24 in | 5.84 lb | 5.58 lb | −4% |
  | Northern pike | 36 in | 10.81 lb | 11.86 lb | +10% |
  | Muskellunge | 45 in | 23.56 lb | 27.88 lb | +18% |
  | Yellow perch | 11 in | 0.67 lb | 0.72 lb | +8% |
  | Bluegill | 8 in | 0.38 lb | 0.42 lb | +11% |
  | Channel catfish | 26 in | 5.88 lb | 6.79 lb | +15% |
  | Rainbow trout | 20 in | 3.03 lb | 3.18 lb | +5% |
  | Brown trout | 20 in | 2.83 lb | 3.06 lb | +8% |
  | Brook trout | 12 in | 0.63 lb | 0.73 lb | +16% |
  | Lake trout | 30 in | 8.85 lb | 10.40 lb | +18% |
  | Chinook salmon | 34 in | 17.77 lb | 15.87 lb | −11% |

- **So an estimate from a Ws equation leans heavy** for most species. A real fish of that length often weighs less. Either way, an estimate needs a mark that says it's one.

### 4.5 The other direction

The formula also gives a length from a weight: L = (W ÷ a)^(1/b). That works for every W = a × L^b equation. Ws equations with a quadratic term ([section 2.2](#22-standard-weight-ws-equations)) can't be turned round that simply. They'd need a small search for the length that gives the weight, or creel could use only the plain ones. None of the 14 named fish needs a quadratic one, except Appalachian brook trout ([`WSlit.csv`][fsa-wslit-csv]).

## 5. Upkeep

### 5.1 The species list's build

- **How it's built.** `bin/species-list/` builds [`data/species-list.json`][creel-species-list] from ITIS and Wikidata, about once a year ([README.md][creel-readme]). Its rows are `["id","scientific","fame","names"]`, matched across sources by ITIS ID or scientific name. Wikidata's fish are found by their FishBase ID, but only the ID is used, not FishBase's data ([`bin/species-list/wikidata.mjs`][creel-wikidata-mjs]).
- **Adding a formula column is possible, but a poor fit:**
  - **FSA's list has no scientific names.** It has English names only ([FSA: WSlit documentation][fsa-wslit-doc]). Seven of them match more than one fish on creel's list ([section 2.2](#22-standard-weight-ws-equations)). So a hand-checked table from FSA's names to scientific names is needed either way.
  - **Hybrids aren't on the list.** Tiger muskie, saugeye and wiper have equations but no row to carry them.
  - **Hand choices.** Sub-groups, quadratic equations and retracted equations need a person's choice, not a join.
  - **Different timing.** About 100 formulas would ride along in a 38,210-row file rebuilt on a different schedule, from different sources.

### 5.2 A list of its own

- **What it is.** A small file in the repository, such as `data/size-formulas.json`, about 100 rows. Each row holds:
  - the scientific name (or names, for a hybrid, or for largemouth bass under both its names);
  - the English name, as FSA gives it;
  - a and b (and the quadratic term, if creel takes those);
  - length type, units and minimum and maximum length;
  - the sub-group chosen;
  - the paper.
- **First build.** By hand or with a short script from FSA's `WSlit.csv`.
- **Yearly check.** Re-read FSA's change history, and apply new, revised or retracted equations. The species-list build could warn when a formula's scientific name has dropped off the list, such as after a rename.
- **Effort (estimate).** A few hours to build once, then under an hour a year, done alongside the species-list run. FSA's file changed nine times in 2025–2026, mostly by adding species ([FSA: WSlit.csv history][fsa-wslit-history]).
- **At run time,** creel finds a species' formula by its scientific name or list ID, which every species from the list already keeps ([`includes/class-species.php`][creel-class-species]).

## 6. Recommendation

1. **Use the standard-weight equations from FSA's `WSlit`**, under its GPL licence, as creel's own small formula list. Credit FSA in the readme, and each equation's paper in the file. The public pages need no credit line.
2. **Expect North American freshwater coverage.** That's about 96 species from creel's species list, plus tiger muskie, saugeye and wiper, and 13 of the 14 sport fish the ticket names. Steelhead picked from the list uses rainbow trout's equation.
3. **No estimate** for:
   - coho salmon;
   - nearly all saltwater fish;
   - most fish outside North America;
   - any fish shorter than its equation's minimum length.
4. **Treat a length as total length** for estimates, and say so where the angler types it. Mark an estimate as one wherever it shows. It describes a well-fed fish, and usually comes out heavier than an average fish.
5. **Don't use FishBase**, neither shipped nor fetched on the angler's site. That changes only if FishBase gives written permission to ship its formulas under a GPL-compatible licence. Then creel could cover 88% of the species list, though only 15% from each species' own studies. Asking costs an email. The answer may take a while, and may be no.
6. **Fill single gaps** (coho, a popular saltwater fish) later, one at a time, from public-domain government reports ([section 2.4](#24-government-reports)), each with its paper.

## Open questions

1. **Coverage.** Is North American freshwater coverage enough for this release? Or should someone ask FishBase for permission first?
2. **Sub-groups.** Which equation does creel use where there are several? Rainbow and brown trout have river and lake ones; muskellunge has male, female and overall. One fixed choice per species (such as "overall", else river), or the angler's pick?
3. **Quadratic equations.** Take them, which makes the weight-to-length direction harder? Or use only plain W = a × L^b equations? None of the 14 named fish needs one.
4. **Total length.** Should the catch editor say that length means total length? What about an angler who measures fork length, as some saltwater rules require?
5. **Hybrids and the angler's own species.** Offer the tiger muskie, saugeye and wiper equations to a species the angler adds by hand? Let the angler pick any formula from creel's list for such a species?
6. **Estimates in the Stats page and Personal bests.** That's for [Size estimates: where do they show, and how does the Biggest sort work?][issue-119].
7. **Coho and saltwater fish.** Leave them out, or fill them one at a time from government reports?
8. **Facts this research couldn't confirm:**
   - The text of Murphy, Brown & Springer (1990) and of Neumann, Guy & Willis (2012) (both behind paywalls).
   - Whether FishBase holds the EU database right.
   - The species, length types and units in NOAA's 2003 report (its PDF wouldn't download).
   - Whether the rainbow trout equation's data included sea-run steelhead.
   - The full opinions in *CDN v. Kapes* and *CCC v. Maclean Hunter*. Their holdings are taken from the 2009 court order that summarises them.

<!-- Link references -->

[issue-102]: https://github.com/bennyp3333/creel/issues/102
[issue-119]: https://github.com/bennyp3333/creel/issues/119
[sl-research]: https://github.com/bennyp3333/creel/blob/research/fish-species-lists/docs/research/fish-species-lists.md
[aff-research]: https://github.com/bennyp3333/creel/blob/research/affiliate-links/docs/research/affiliate-links.md
[creel-glossary]: https://github.com/bennyp3333/creel/blob/main/GLOSSARY.md
[creel-readme]: https://github.com/bennyp3333/creel/blob/main/README.md
[creel-class-species]: https://github.com/bennyp3333/creel/blob/main/includes/class-species.php
[creel-species-list]: https://github.com/bennyp3333/creel/blob/main/data/species-list.json
[creel-wikidata-mjs]: https://github.com/bennyp3333/creel/blob/main/bin/species-list/wikidata.mjs
[hf-fishbase]: https://huggingface.co/datasets/cboettig/fishbase
[fishbase-cite]: https://www.fishbase.se/summary/citation.php
[fishbase-api-license]: https://fishbaseapi.readme.io/docs/license
[fishbase-howtocite]: https://fishbase.se/manual/FishbaseHow_to_cite_FishBase.htm
[fishbase-lw-manual]: https://www.fishbase.se/manual/fishbasethe_length_weight_table.htm
[fishbase-lmb]: https://www.fishbase.se/summary/Micropterus-salmoides.html
[fishbase-home]: https://www.fishbase.se/home.htm
[bayes-lwr]: https://www.fishbase.de/rfroese/BayesianLWR_Final.pdf
[fsa-description]: https://github.com/fishR-Core-Team/FSA/blob/main/DESCRIPTION
[fsa-wslit-csv]: https://github.com/fishR-Core-Team/FSA/blob/main/data-raw/WSlit.csv
[fsa-wslit-doc]: https://github.com/fishR-Core-Team/FSA/blob/main/R/WSlit.R
[fsa-wslit-history]: https://github.com/fishR-Core-Team/FSA/commits/main/data-raw/WSlit.csv
[fsa-wr-article]: https://fishr-core-team.github.io/FSA/articles/Computing_Relative_Weights.html
[usgs-gerow]: https://www.usgs.gov/publications/new-method-compute-standard-weight-equations-reduces-length-related-bias
[usgs-utah-chub]: https://www.usgs.gov/publications/proposed-standard-weight-ws-equation-and-length-categories-utah-chub
[usgs-pikeminnow]: https://www.usgs.gov/publications/revised-length-categories-and-standard-weight-equation-northern-pikeminnow
[fwc-condition]: https://myfwc.com/research/freshwater/fisheries-resources/techniques/condition/
[wd-prop-search]: https://www.wikidata.org/w/api.php?action=wbsearchentities&search=length-weight&language=en&type=property
[wd-p2067]: https://www.wikidata.org/wiki/Property:P2067
[wd-p2043]: https://www.wikidata.org/wiki/Property:P2043
[usc-105]: https://www.law.cornell.edu/uscode/text/17/105
[noaa-tm171]: https://repository.library.noaa.gov/view/noaa/3346
[noaa-nemis]: https://apps-nefsc.fisheries.noaa.gov/nemis/index.php/docs/lwconversion
[arxiv-carlander]: https://arxiv.org/abs/1107.3112
[compendium-300]: https://www.copyright.gov/comp3/chap300/ch300-copyrightable-authorship.pdf
[jacobsen-order]: https://www.govinfo.gov/content/pkg/USCOURTS-cand-3_06-cv-01905/pdf/USCOURTS-cand-3_06-cv-01905-39.pdf
[eu-db-art7]: https://www.legislation.gov.uk/eudr/1996/9/article/7
[eu-db-art8]: https://www.legislation.gov.uk/eudr/1996/9/article/8
[eu-db-art11]: https://www.legislation.gov.uk/eudr/1996/9/article/11
[cc-bync-legal]: https://creativecommons.org/licenses/by-nc/4.0/legalcode.en
[cc-nc-wiki]: https://wiki.creativecommons.org/wiki/NonCommercial_interpretation
[cc-faq]: https://creativecommons.org/faq/
[gpl2]: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
[gnu-ccbync]: https://www.gnu.org/licenses/license-list.html#CC-BY-NC
[wporg-guidelines]: https://developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/
[ndgf-measure]: https://gf.nd.gov/fishing/how-to-measure-fish-length
[fwc-measure]: https://myfwc.com/fishing/saltwater/recreational/measurement/
