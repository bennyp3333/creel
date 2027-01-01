# creel

A self-hosted fishing journal: one angler's record of when and where they fished, what they caught, and what they wrote about it, published on their own website.

## Language

**Journal**:
The whole record an angler keeps on their site: their catches, fishing sessions, gear, species and locations, with their photos and videos, and their posts.
_Avoid_: Log, logbook, database

**Moving a journal**:
Taking a journal to another site: either copying the whole site, or exporting it with Tools › Export and importing it with the WordPress Importer, with creel active on the new site first. A journal moved by export brings its settings. Where creel on the new site is already set up and its settings differ, the moved settings wait for the angler to use them or keep creel's own, and until then each privacy setting is whichever of the two is more private.
_Avoid_: Migration, transfer, backup (a backup is a copy kept to restore from)

**Fishing session**:
One continuous stretch of fishing at one time. A three-day lake trip with fishing every morning and evening is six fishing sessions. A fishing session with no catches still counts. Its notes are where the angler tells the story of that day.
_Avoid_: Trip, outing

**Post**:
A piece of writing the angler publishes that goes beyond one day's fishing, such as a season recap, a gear review or a guide. It can show catches, fishing sessions and gear, but it isn't one of them.
_Avoid_: Article, report (a day's story belongs in its fishing session)

**Mention**:
A post mentions a catch or fishing session when a Catch list, Map or Session list in it shows that one because the angler chose it, a Catch list or Map in it shows that fishing session's catches, or its text links to that one's page. A list of featured catches, or of a species' or a location's, mentions none of them: what it shows changes without the post. The page of a catch or fishing session lists, in its Posts section, the published posts that mention it, and a catch's also those that mention its fishing session, so a visitor who finds a catch on the map finds the write-up.
_Avoid_: Reference, backlink, tag

**Like**:
A visitor's tap on the heart under a published catch, fishing session or post, to show they enjoyed it, with no account. Each browser likes each one once, and a second tap takes the like back. The journal keeps only how many likes each has, never who gave them. A visitor's reply in words is a comment, WordPress's own.
_Avoid_: Favourite, upvote, reaction, kudos

**Catch**:
One fish the angler caught, recorded on its own: what it was, how big, when and where, and what it bit. Fifteen perch logged from a pier are fifteen catches. A catch belongs to one fishing session or to none.
_Avoid_: Entry, log, record

**Featured catch**:
A catch the angler has picked to show off, such as at the top of their site's home page. Any published catch can be featured, and featuring one changes nothing else about it.
_Avoid_: Highlight, pinned, sticky, cover (that's a record's lead photo)

**Catch list**:
Catches shown together on a page of the angler's site, as photo cards or as rows: their featured catches, a fishing session's, a species', a location's, ones the angler picks, or every one. Visitors only ever see published catches in it.
_Avoid_: Gallery, feed, grid, list of catches (that's wp-admin's list, where the angler manages every catch)

**Session list**:
Fishing sessions shown together on a page of the angler's site, as cards: the latest few, or ones the angler picks. Each card shows a session's cover and date, its location (under the title the angler gave it, if any), and how many catches it has and of which species. Visitors only ever see published sessions in it, and never the location of one at a Hidden location.
_Avoid_: Trip list, feed, list of sessions (that's wp-admin's list)

**Catches page**:
The page of the angler's site that lists every published catch, which visitors filter by species, location, year, month, sun stage and moon phase, sort newest first, oldest first or Biggest (every fish by its weight, weighed or estimated), and page through with Load more. A month picked alone is that month of every year; with a year, that month of that year. The angler chooses which filters visitors are offered; one they don't offer still narrows the list when a link picks it, such as a month on the Stats page. What they pick is kept in the page's address, so a filtered list can be shared, and carried to the map. A catch that hides where it was made is listed like any other, but at no location. creel makes it once, when the plugin is first activated, at /catches/; after that it's an ordinary page the angler can edit, move or delete, and any page they make with the same list takes its place.
_Avoid_: Archive, gallery, catch database

**Map page**:
The page of the angler's site that shows the site's header, then an overview map of every published catch that shows where it was made, filling the rest of the window, with the Catches page's filters over it, carried between the two pages in the address. It has no title or footer, so the page doesn't scroll. creel makes it once, when the plugin is first activated, at /map/, with the Map page layout as its template; after that it's an ordinary page the angler can edit, move or delete, and any page they make with the same map takes its place.
_Avoid_: Heatmap, catch map

**Sessions page**:
The page of the angler's site that lists every published fishing session, the newest first, and pages through them with Load more. creel makes it once, when the plugin is first activated, at /sessions/; after that it's an ordinary page the angler can edit, move or delete, and any page they make with the same list takes its place.
_Avoid_: Archive, trip log

**Journal home**:
A home page for the angler's site that creel offers to start from: a landscape photo the angler picks, behind the site's title, then the featured catches, the latest four fishing sessions, and links to the Catches, Sessions, Map and Stats pages. Once inserted it's the angler's own page, which creel never changes.
_Avoid_: Front page template, dashboard

**creel credit**:
A line for the angler's site footer that creel offers to insert: "Fishing journal made with creel", with creel linking to creel's page on GitHub. creel never adds it by itself, and never edits the theme's footer; once inserted it's the angler's own line.
_Avoid_: Footer credit, attribution

**Cover**:
The image that stands for a catch or fishing session wherever it's shown small, such as in lists, map popups and link previews. A catch's cover is its first photo, or its video's poster when it has no photo. A fishing session's cover is the one the angler picks, or else the first photo in its story, or else the cover of its first catch that the public sees and that has one, or else the poster of the first video in its story. A cover never plays.
_Avoid_: Featured image (clashes with featured catch), thumbnail

**Poster**:
The image a video shows before it plays: one frame of the video, picked by creel or by the angler. It's the cover of a catch that has only videos. Where creel couldn't take a frame, a plain placeholder stands in until the angler picks one.
_Avoid_: Thumbnail, still (that's the angler's own photo grabbed from a video), cover

**Web version**:
The copy of a video that creel plays on the site, made in the background after the upload: H.264 in an MP4, small enough to stream. A clip already that small is its own web version. Visitors see a video only once its web version is ready. A site whose server can't make web versions (it has no ffmpeg) has none: each clip plays as uploaded, less where it was made, as soon as it's uploaded, and gets a web version only if the angler asks for one once the server can make them.
_Avoid_: Transcode, rendition, proxy

**Kept original**:
An uploaded video as it came from the phone, less where it was made, kept privately beside its web version when the angler has asked for originals to be kept (so only where creel makes web versions). It's never shown, only downloaded by the angler, and a new web version can be made from it.
_Avoid_: Source, master, raw file

**Location**:
A named place the angler fishes, such as a river, part of a lake or a marina ("Milwaukee River", "McKinley Marina"). It's a name with no boundary or coordinates of its own: it sits wherever its catches are.
_Avoid_: Spot, water, area

**Suggested location**:
The location filled in for a catch that has a position but no location yet: the one with a catch nearest that position, if that catch is within the suggestion distance (2 km by default). Drafts count.
_Avoid_: Nearest location (the nearest may be too far to be suggested), auto-location

**Position**:
The exact GPS point where a catch was made.
_Avoid_: Location, spot, coordinates

**Photo import**:
Making catches from photos, with each catch's date, time and position read from its photos. One fish after a fishing session and hundreds of past catches when back-filling are both photo imports.
_Avoid_: Back-fill (that's one use of it), bulk upload, logging

**Grouping time**:
How close together photos and videos must have been taken to make one catch: 5 minutes until the angler changes it, then whatever they last used. It's set for a whole photo import or, later, for its untouched drafts, and a day can have its own, which it keeps when the time for the rest changes. A still goes with its video whatever the grouping time.
_Avoid_: Gap, interval, threshold

**Group fix**:
A change the angler makes by hand to which photos and videos make a catch: splitting a catch, joining two, or moving a photo to another. It holds when the grouping time changes: what was joined stays together, and what was split stays apart, unless the angler asks to undo their fixes too. Deleting a photo isn't one.
_Avoid_: Correction, override, manual grouping

**Untouched draft**:
A draft catch that holds only what its photos and videos gave it (its date, time and position) and its fishing session. Once the angler saves anything else on it, or changes one of those by hand, it's filled in, and a new grouping time leaves it as it is.
_Avoid_: Empty draft, blank draft, new draft

**Ready**:
Said of an unpublished catch that has what publishing needs: a species and a date. A ready catch may still have missing details.
_Avoid_: Complete, finished, done

**Missing detail**:
An optional detail an unpublished catch doesn't have, such as its bait or its location, which Finish catches points out if the angler asks for it. It never stops the catch being published. A species or a date isn't one: a catch without them isn't ready.
_Avoid_: Flag, warning, required field

**Still**:
A photo grabbed afterwards from a video of a catch, such as a frame of a fish too big to hold for a selfie. It belongs with the video it came from.
_Avoid_: Screenshot, frame grab

### Catch details

**Size**:
A catch's length and weight, either of which may be missing. Its length is always total length: from the nose to the tip of the tail, with the tail lobes pinched together. Where one figure stands for the fish, such as in its title, it's the length, or the weight when there's no length.
_Avoid_: Measurements, dimensions

**Size estimate**:
A catch's missing length or weight, worked out by its species' formula from the figure the angler took, and shown with a "~" in front, greyed. It's the size of a well-fed fish, so an estimated weight leans heavy and an estimated length leans short. A species with no formula, or a fish too small for its formula, gets none.
_Avoid_: Calculated size, approximate size

**Unit system**:
Imperial (inches, pounds and ounces) or Metric (centimetres and kilograms): how a journal shows sizes and conditions and how the angler types them. A journal uses one unit system everywhere, and switching it changes how sizes and conditions read, never the fish.
_Avoid_: Units, measurement system

**Kept or released**:
Whether the angler let the fish go (Released) or took it home (Kept). A catch may leave it unrecorded.
_Avoid_: Harvested, catch and release, C&R

**Made title**:
A catch's title as creel makes it from the species and size, such as "Smallmouth Bass · 17.25 in". It follows any correction to them.
_Avoid_: Auto title, generated title, default title

**Given title**:
A title the angler types for a catch in place of the made title. It stays until the angler clears it, and then the made title comes back.
_Avoid_: Override, custom title

**Notes**:
What the angler writes about a catch or fishing session for readers, in their own words. They're shown as written, with paragraphs and links.
_Avoid_: Description, caption, comments (those are readers')

**Story**:
A fishing session's notes: the angler's telling of that day, written with formatting, with its photos and videos placed in it. A catch's photo or video placed in the story still belongs to the catch, and drops out of the story only if it or its catch is deleted for good. A catch's notes stay plain text.
_Avoid_: Report, write-up (a piece that goes beyond one day is a post)

**Long story**:
A story over about 100 words, or with a photo or video placed in it. Its fishing session's page sets it beside the map, conditions and catches; a shorter story sits under the session's details instead, with the catches under it.
_Avoid_: Full story, real story (every session's notes are its story)

**Private note**:
What the angler writes about a catch or fishing session for themselves alone, such as the exact spot. Readers never see it.
_Avoid_: Hidden notes, secret notes, internal notes

### Species

**Species**:
A kind of fish the angler has caught, with a public page of their catches of it. It's usually picked from the species list, but it can be any name the angler gives it, such as a hybrid ("Tiger Muskie") or a guess ("Unknown bass").
_Avoid_: Fish type, kind

**Species list**:
The list of the world's fish species that comes with creel. A fish on it is only a suggestion until the angler picks it, and then it becomes one of their species.
_Avoid_: Species catalog, fish database, starting list

**Merging**:
Tidying a duplicate species or location away: everything it holds moves to another, which is kept, and it's deleted. A merged species' names become the kept species' other names ("Also called"), and its page's address leads to the kept species' page. A species or location in use is merged, never deleted.
_Avoid_: Combining, joining

### Location privacy

**Privacy level**:
How much the public sees of where a catch was made: Exact, Approximate, Location name only or Hidden. The site, each location and each catch can set one, and the most private applies. A catch or fishing session is a draft or published, never password-protected or Private as WordPress's posts can be: its privacy level keeps where it was made to itself.
_Avoid_: Precision, visibility (whether a catch is published at all)

**Cell**:
A fixed patch of the map, about 1 km across by default. An Approximate catch is shown publicly as the cell its position falls in, never as its position.
_Avoid_: Grid square, area, zone

**Exact period**:
How long after it was caught a catch may show its exact position publicly. After that it fades to a coarser privacy level.
_Avoid_: Delay, freshness window

**Overview map**:
Any map on the angler's site except the one on a catch's own page, such as the Map page, a location's page or a map in a post, even one showing a single catch. It shows cells only, never a position; only a catch's own page can show its position. Zoomed out, neighbouring cells merge into bigger squares, so the shading stays readable.
_Avoid_: Heatmap (that's how it looks, not what it is)

**Map square**:
What an overview map shades and opens a popup for: one cell, or neighbouring cells merged into a bigger square as the map zooms out. On a map of every catch, a species or a location, its popup's "See all N in the list" opens its catches on the Catches page, as an "In one map square" filter. Only catches that show their cell are in a map square.
_Avoid_: Area, region, grid square

**Private map**:
The angler's own map in wp-admin, Catches › Private map, of every catch with a position, published or not, each at its exact position. Pins near each other merge into numbered bubbles, which open as the map zooms in, and each pin links to its catch's edit screen. Only those who may see exact positions can open it, and nothing of it reaches the site. It follows the site's map look, with no settings of its own.
_Avoid_: Admin map, heatmap, catch map

**Base map**:
The map drawn underneath creel's shading: streets, terrain or aerial photos from an outside provider (OpenStreetMap, OpenTopoMap, USGS Topo, USGS Imagery, or a tile address of the angler's own). It's only a background, so changing it never changes a catch. The visitors' switch, when on, lets visitors change to a second base map.
_Avoid_: Tiles, map style, background map

**Map look**:
How a map looks, apart from its catches: its base map, colours (Full colour, Muted or Grey), water (As drawn, Bolder blue or Outlined), shading colour and strength, size, starting view and buttons. Settings › creel › Maps sets the site's; each Map block can change any of it, and otherwise follows the site default.
_Avoid_: Theme, style, skin

**Bolder blue**:
Water repainted in a stronger blue so it stands out, found by the one colour a base map draws water in. So it's only offered on base maps with one known water colour: OpenStreetMap, OpenTopoMap and USGS Topo.
_Avoid_: Water highlight

**Starting view**:
Where a map opens: fitted to all its catches (the default), or a view the angler chose with "Choose starting view". Visitors can pan and zoom from there.
_Avoid_: Default view, initial bounds

### Conditions

**Conditions**:
The weather, sun, moon and water when a fish was caught: the sky, air temperature, wind, and air pressure with whether it was rising, falling or steady; the moon phase and sun stage; and, on a river, its flow, level and water temperature. creel finds them from the catch's time and position and its location's gauge. A condition it can't find is simply missing, never shown empty. Conditions belong to catches. A fishing session has none of its own and shows its catches'.
_Avoid_: Weather (it's only part of it), environment

**Sun stage**:
Where the sun was when a fish was caught: Dawn (from first light until an hour after sunrise), Day, Dusk (from an hour before sunset until last light) or Night.
_Avoid_: Time of day, light

**Moon phase**:
The moon's shape on the day a fish was caught, one of eight in the order of its cycle: New moon, Waxing crescent, First quarter, Waxing gibbous, Full moon, Waning gibbous, Last quarter and Waning crescent. Each is an equal eighth of the cycle, about 3.7 days, centred on its moment, so a fish caught a day and a half after the full moon was caught at Full moon. It needs only the catch's date.
_Avoid_: Lunar phase, moon age

**Gauge**:
A station on a river that measures its flow and level, and sometimes its water temperature. A location on a river can have one gauge, and its catches take their water conditions from it. A location with no gauge isn't treated as a river, so its catches have no water conditions unless the angler types them.
_Avoid_: Station, sensor, nearest gauge (the nearest can be on another stream)

**Correction**:
A condition the angler typed over the one creel found, or in place of one it couldn't find. It stands until the angler puts creel's own value back.
_Avoid_: Override, manual entry

### Gear

**Gear**:
The angler's catalog of what they fish with: combos, rods, reels, lines, baits, terminal tackle and other gear. Each entry is a product the angler uses ("Z-Man TRD Green Pumpkin"), not a counted item in stock.
_Avoid_: Equipment, tackle, inventory

**Combo**:
A rod and reel the angler keeps rigged with a main line and usually a leader, such as "Combo 4". Its parts change over time, and a catch keeps the parts it was caught with.
_Avoid_: Setup, rig, outfit

**Bait**:
What the fish bit: a lure (a soft plastic, a hard bait…) or a natural bait (a nightcrawler, a minnow…).
_Avoid_: Lure, for bait in general

**Terminal tackle**:
The gear between the line and the bait: jig heads, hooks, snaps, sinkers and swivels.
_Avoid_: Hardware

**Gear note**:
What the angler writes about a gear item, such as a bait's colour, a hook's size or a reel's specs, shown to visitors with it. Two items may share a name and differ only by their gear notes. A long one, typed on two or more lines or over 70 characters, folds under a label, "Details" unless the angler words it otherwise, wherever visitors see it.
_Avoid_: Description, specs, variant

**Shop link**:
A link to where a gear item can be bought, labelled with the shop's name ("Bass Pro Shops"). It's often an affiliate link.
_Avoid_: Buy link, product link

**Affiliate link**:
A shop link that earns the angler a commission when a reader buys through it, such as an Amazon Associates or Bass Pro Shops link. Readers see it marked "(paid link)" by default.
_Avoid_: Paid link (that's only the label readers see), sponsored link

**Disclosure**:
The sentence telling readers that the angler earns from the affiliate links in a list of gear. It's shown once with each list of gear that has an affiliate link.
_Avoid_: Disclaimer, tagline

**Carry-over**:
A new catch in a fishing session starting with the gear of the session's previous catch: its combo with the parts it had, its bait and its tackle, since the angler fishes on with them until they change something. A catch made outside a session starts with no gear.
_Avoid_: Defaults, last used

**Combo recall**:
Switching a catch to a combo used earlier in its fishing session, which brings back the parts, bait and tackle of that combo's latest catch before it, since an angler with two or three rigged combos keeps each one's bait on it.
_Avoid_: Preset, loadout

**Retired gear**:
Gear the angler no longer uses. It's gone from the pick lists and the public gear page but still shows on the catches made with it, and in the Gear cards that held it before.
_Avoid_: Deleted, archived

**Active gear**:
Gear that isn't retired: what the angler fishes with now. Whether a catch was made with it doesn't matter.
_Avoid_: In use (that's gear a catch was made with, active or retired), current

**Catch count**:
How many published catches were made with a combo, bait or piece of terminal tackle. Visitors see it beside each one on the Gear page and in Gear cards, and the Gear page lists baits and terminal tackle with the most catches first. Rods, reels and lines show none.
_Avoid_: Uses, times used

**Gear card**:
Gear items the angler picks to show in a post, such as a gear review or a season recap, each shown as a tile with its photo and shop links. A combo in it keeps the parts it had when it was picked, so the post stays as written after the angler re-rigs it, until they pick it again.
_Avoid_: Product box, gear widget

### Feed

**Feed**:
What the angler's site sends to readers who follow it, in a feed reader or later by email: its published fishing sessions, lone catches and posts, the latest first. A fishing session or catch takes its place in it when it's first published, and never again, so one published a few days after it was fished is still new to readers. A fishing session's item tells its story and lists its catches, so a catch in a fishing session goes out only inside it.
_Avoid_: RSS, newsletter (one would be sent from the feed), catch list

**Lone catch**:
A published catch in no fishing session. It goes out in the feed on its own, and leaves it if it later joins a fishing session. A catch whose fishing session is still a draft isn't lone: it waits to go out with its session.
_Avoid_: Single catch, standalone catch, orphan catch

**Back-filled**:
Said of a fishing session or catch first published more than 30 days after it was fished, such as last season's trips entered from old photos. It's on the site like any other, but it never goes out in the feed.
_Avoid_: Old, archived, imported

### Stats

**Stats page**:
The page of the angler's site that counts their published catches: a totals card (catches, species, fishing sessions and days fished), then a graph of how many were caught in each month (in all time, each month over every year together), then a graph of how many were caught in each moon phase, each month or phase with catches opening them on the Catches page, then each species with how many were caught and its best fish (its personal best, or in one year's view that year's biggest), most caught first. On a computer the species sit in a column of their own on the right, beside the rest, the shorter column staying in view; on a narrower screen, or when either side has nothing to show, it's one column in that order. Visitors narrow it to one year, kept in the page's address. A post can show the same counts for one fixed year, such as in a season recap, and they keep up with the journal; there they're one column, unless the angler widens them to two. Either graph can show catches a day fished in place of how many were caught. Any page or post showing them can leave out the totals, either graph or the species. A catch that hides where it was made is counted like any other, since the page shows no locations. creel makes it once, when the plugin is first activated, at /stats/; after that it's an ordinary page the angler can edit, move or delete, and any page they make with the same counts takes its place.
_Avoid_: Statistics page, dashboard, leaderboard

**Personal best**:
A species' one best published catch of all time: the first of its catches in the Biggest sort, unless the angler has set another by hand, such as a big fish they forgot to measure. A hand-set one stands until the angler changes or clears it, and changing the catch's species clears it. Only the current personal best is marked as one; a year's biggest never is.
_Avoid_: PB, record, heaviest, longest

**New species**:
A species the angler caught for the first time in a given year: its earliest published catch falls in that year.
_Avoid_: Lifer, first catch

**Days fished**:
The days on which the angler had a published fishing session or a published catch, each counted once however many sessions it held.
_Avoid_: Trips, outings, sessions (a day can hold several)

**Catches a day fished**:
A month's or a moon phase's published catches divided by the days fished in it, which the Stats page's graphs can show in place of how many were caught: how good the fishing was, not how often the angler went. A day fished is in each moon phase its catches were caught in, or, with none, in the phase at its midday.
_Avoid_: Catch rate, average, CPUE

### Look

**Page layout**:
How one kind of page of the angler's site places its blocks (a catch's, a fishing session's, a species', a location's, the Map page), which the angler changes in the Site Editor. creel brings one for each, and a second for a fishing session with a long story. On a computer a catch's and a fishing session's pages set their blocks in two columns, the shorter staying in view; on a narrower screen, or when a column has nothing to show, the blocks go back to one column in the order they've always had.
_Avoid_: Template (WordPress's word for it), theme

**Card style**:
How one of creel's blocks draws its card: Tint (a faint tint of the text colour, the default), Outline (see-through, with a hairline) or Accent (its header filled with the theme's accent colour, or, where there's none, what each item is in that colour: on a Gear card's tiles each piece's type or kind, in a Catch list's List rows each catch's title, on Session details each fact's label, on the Fishing session block's link card the session's title). A Catch list's filters and "See these on the map", a Catch list's or Session list's Load more, the Fishing session block's link card, the Like button, and the shop links or Where to buy in a gear block take it too, Accent filling Load more, "See these on the map", the Like button, shop links and Where to buy with the accent colour; the link card stays tinted. It's picked on each block, so a block in a page layout sets it for every page made from that layout. The block's own colour, border and padding controls go on top.
_Avoid_: Theme, skin

**Icon style**:
How creel draws its icons, the same on every block and menu icon of the site: Line, Two-tone (the default) or Colour. Settings › creel sets it, with the icon colour that Line and Two-tone take, which starts as the theme's accent colour. Colour icons keep their own colours on every site.
_Avoid_: Icon theme, icon set (that's the drawings themselves)

**Ribbon colour**:
The colour of the ribbon a personal best's trophy hangs from on catch cards and Catch facts, set in Settings › creel under any icon style: Same as icons (the default: blue with Colour icons, the icon colour otherwise), the theme's accent colour, or one the angler picks.
_Avoid_: Badge colour, flag colour

**Menu icon**:
One of creel's icons in front of an item of the site's menu, which the angler picks for that item in the Site Editor from all of creel's icons; an item has none until one is picked. Each menu block (the header's bar, a phone menu) shows its items' icons or hides them, and sets their size, the gap before the words, and whether they sit before or above the words. They take the icon style and the icon colour, or the menu's text colour where the menu has a background of its own. Marking the page a visitor is on is left to the theme.
_Avoid_: Nav icon, menu badge

**Photo viewer**:
The full screen a visitor opens by tapping a photo on a catch's page or in a fishing session's story: each photo or video whole, one at a time, swiped through in the page's order with a count, closed to return to the same place on the page. In a story, a photo of a published catch links to that catch.
_Avoid_: Lightbox, gallery, slideshow
