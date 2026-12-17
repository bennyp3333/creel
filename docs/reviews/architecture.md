# Architecture review: where creel drifted while it was built ticket by ticket

Review for [#87](https://github.com/bennyp3333/creel/issues/87), on `main` at `6037bd0` (2026-12-17). The cleanups it
recommends are decided in [#88](https://github.com/bennyp3333/creel/issues/88). This branch is never merged.

## How to read this

Creel was built in one ticket per session (#37 to #78, then #82 to #85). Each ticket was coherent
on its own. This review looks for what only shows when the whole is read at once: the same job done
twice, modules that grew to hold several jobs, and code more complicated than its job.

It uses the words of the `codebase-design` skill:

- A **module** is anything with an **interface** (everything a caller must know to use it) and an
  **implementation** (the code inside).
- A module is **deep** when a lot of behaviour sits behind a small interface, and **shallow** when
  its interface is nearly as big as what it does.
- **Locality**: a change, or a bug, sits in one place rather than in several.
- A **seam** is where a module's interface sits: the place where behaviour can be changed without
  editing the callers.
- **The deletion test**: imagine deleting the module. If complexity vanishes, it was a
  pass-through. If the same complexity reappears in each caller, it was earning its keep.

Sizes are rough: **S** is under a day (a small ticket), **M** is a ticket, **L** is several.

What was read: every class's size and public functions, every hook `Plugin::boot()` adds, the
scripts in `src/` and which screens load them, the upgrade machinery, the tests' and CI's shape,
and, in detail, the modules each finding names. The four bug tickets fixed today (#82 to #85) were
the best evidence: each touched the code this review is about.

## Summary, worst first

| # | Finding | Kind | Size |
|---|---------|------|------|
| 1 | Two catch editors: every catch field is built twice | duplication | L (planned in #93) |
| 2 | `Catches` holds five jobs behind 55 public functions; `Sessions` repeats its files job | shallow, wide module | M |
| 3 | The three-step save is written three times (`Catches`, `Sessions`, `Gear`) | duplication | M |
| 4 | Term visibility is written twice (`Public_Locations`, `Species_Visibility`) | duplication | S |
| 5 | Maps' resize watcher outlives the map, and throws | bug | S |
| 6 | Resuming an upload the server already holds whole sends an empty piece, and is refused | bug | S |
| 7 | `Settings` is the settings screen, the settings and the data version in one | wide module | M |
| 8 | "Which output is this?" is answered in two places (`Rest_Lockdown`, `Blocks`) | locality | S |
| 9 | An upgrade step for test data (`Record_Visibility_Upgrade_Step`) | removable | S |
| 10 | Two tabs uploading the same file at once share one upload | edge case | S |

Looked at and kept as they are: see the last section.

---

## 1. Two catch editors: every catch field is built twice

**Where.** The classic catch edit screen and photo import's Fill in each have their own version of
every catch field:

| Field | Classic edit screen | Fill in |
|-------|---------------------|---------|
| Species | `src/species-picker.js` (vanilla JS, 357 lines) | `src/photo-import/species-field.js` (React, 302) |
| Position | `src/catch-position.js` | `PositionField` in `src/photo-import/fill-in-fields.js` |
| Photos & videos | `src/catch-photos.js` (846) + `catch-photos.css` | `src/photo-import/fill-in-photos.js` (738) |
| Gear and carry-over | `src/gear-picker.js` + `gear-picker/combo-switch.js`, and the no-script path in `Catch_Edit_Screen::gear_changes()` | `comboChanges()` and `prefilled()` in `src/photo-import/fill-in.js`, through the prefill route |
| Location | `src/location-picker.js` (follows the pin) | `LocationField`, with the prefill route's suggestion |

On the server, `includes/class-catch-edit-screen.php` (1,147 lines) draws the classic boxes and
reads their form. `Catch_Rest` and `Import_Routes` are two more ways in. About 3,050 lines on the
classic side mirror about 2,800 in Fill in.

**What's wrong.** A change to how a catch is filled in has to be made twice, and tested twice. The
shared pure modules (`species-picker/search.js`, `uploader/`, `catch-photos/cover.js`) keep the
rules in one place, but everything the angler touches (keyboard handling, lists, ARIA, layout) is
written once in vanilla JavaScript and once in React. Today's #82 is the pattern: the location
field's fix had to go into both editors. The two species pickers, written for different screens,
already disagree: on the edit screen a name typed over the species picked is saved as typed, while
in Fill in the catch has no species until one is picked.

**Recommended cleanup.** Round 2 already decided that Fill in is the one catch editor (#93). Make
retiring the classic side part of that build, not a later cleanup:

- Delete the classic boxes from `Catch_Edit_Screen` and the scripts only it loads:
  `catch-position.js`, `location-picker.js`, `gear-picker.js` (with `gear-picker/`), and
  `catch-photos.js` (with its CSS).
- Move what only the classic screen does into Fill in or the server first. The no-script gear
  carry-over in `Catch_Edit_Screen::gear_changes()` goes away with the screen, since Fill in has
  no no-script path. `Publish_Notice`'s "Saved as a draft" notice needs Fill in's equivalent.
- `species-picker.js` has a second user: Catches › Species adds species with it
  (`species-screen.js`). Either keep it there alone, or give that screen Fill in's species field.
- Once one editor is left, the two dropdowns it holds (the species field's own list and
  `location-picker/dropdown.js`) are one module's job: a combobox list with keyboard and ARIA,
  given its options. Fold them into one.

**Size.** L, but mostly deletion, and it belongs inside #93 and #94, whose specs should name the
files to delete.

---

## 2. `Catches` holds five jobs behind 55 public functions; `Sessions` repeats its files job

**Where.** `includes/class-catches.php`: 2,207 lines, 55 public functions (nine of them hook
callbacks). Grouped by job:

- **The catch data layer**: `create`, `get`, `update`, `publish`, `validate`, `declare_changes`, …
- **A catch's files**: `add_file`, `fill_in`, `move_files`, `remove_files`, `split_off`, `merge`,
  `let_go_of_file(s)`, `delete_files`, `delete_all`, `status_of_file`, `cover`, `remake_cover`,
  `catch_of_file`
- **Gear carry-over**: `starting_fields`, `carried_over_gear`, `recalled_gear`,
  `recalled_gear_by_combo`, `gear_in_use`
- **Privacy helpers**: `position`, `with_position`, `cell`, `effective_level(_of)`, `remake_cells`,
  `not_hidden_by_own_level`, `featured_only`
- **Publishing rules**: `missing_to_publish`, `publish_refusal`, `count_unpublished`

`includes/class-sessions.php` repeats the files job for sessions: `add_file`, `session_of_file`,
`let_go_of_file`, `delete_all`, `files_to_place`, and `Story_Files` holds the rest.

**What's wrong.** The interface is nearly as big as the class, so `Catches` is wide rather than
deep: a caller has to know which of 55 functions to use, and in what order (`move_files` then
`remake_cover`, `let_go_of_file` versus `delete_files`). The rules about a record's files are the
subtlest in creel (see the overview's gotchas: a trashed post's attachments, video posters one
level up, `status_of_file()`). They live in two data layers, so a fix to one record's files can
miss the other's.

**Recommended cleanup.** Pull "a record's files" out into one module that serves both catches and
sessions, `Record_Files`, with a small interface: add, move, let go, the cover, and the status a
file inherits. Its implementation holds today's rules, and its tests move with it. `Catches` and
`Sessions` call it. Gear carry-over can follow as `Gear_Carry_Over` once #93 settles how Fill in
asks for it (finding 1). Leave the data layer's own functions where they are.

**Size.** M for the files, S for carry-over. Do it after finding 1, which deletes some callers.

---

## 3. The three-step save is written three times

**Where.** `Catches`, `Sessions` and `Gear` each implement the save the overview describes:
`declare_changes()` keeps the changes in a static array (`$declared` / `$saving`),
`derive_post_fields()` on `wp_insert_post_data` sets the post's own fields (title, date, slug),
and `write_declared_changes()` on `save_post_<type>` writes the meta and then forgets the changes.

**What's wrong.** The type-specific part, which fields go where, differs as it should. But the
plumbing is copied three times: keeping changes between two WordPress hooks, consuming them
exactly once, and skipping derivation during an import, which `Catches` and `Sessions` do and
`Gear` doesn't, already a drift between the copies. A fourth post type would copy it again. A bug in the hand-off has to be found
and fixed three times.

**Recommended cleanup.** One small module, `Declared_Changes`, that holds pending changes per post
type and hands them over once: `declare( type, changes )`, `take( type, post_id )`, plus the
import check. Each data layer keeps its own `derive_post_fields()` and field writing, and calls it.
This is a deepening: three copies of fiddly state become one tested module.

**Size.** M. The integration tests on each data layer already cover the behaviour.

---

## 4. Term visibility is written twice

**Where.** `includes/class-public-locations.php` (180 lines) and
`includes/class-species-visibility.php` (172 lines). Both hook `request`
(`refuse_unseen_addresses`) and `terms_clauses` (`leave_unseen_out_of_term_queries`), and both
parse a query variable that can name several terms (`a,b` or `a+b`).

**What's wrong.** It's the same rule written twice: a taxonomy's terms that visitors may not see
are refused at their addresses and left out of term queries. The copies differ only in the taxonomy
and in how "seen" is decided (`Public_View::location()` or `Public_View::species()`, plus
species' merged-address redirect). A third public taxonomy would copy it again, and a WordPress
query variable one copy forgets is a leak.

**Recommended cleanup.** One module, `Public_Terms`, given the taxonomy and its "seen" rule, hooked
once per public taxonomy. `Species_Visibility` keeps only what is species-only (redirects from
merged addresses, `status_of_photo`), and `Public_Locations` only `show_records_locations` and
the catch-list rule. The leak check already covers both, so it proves the merge.

**Size.** S.

---

## 5. Maps' resize watcher outlives the map, and throws

**Where.** `createMap()` in `src/map/base-map.js` starts a `ResizeObserver` that calls
`map.invalidateSize()` and is never disconnected.

**What's wrong.** Fill in's position map (`fill-in-fields.js`), the Map block's editor picture
(`map-block.js`) and Settings › creel › Maps' preview (`map-settings.js`) all `remove()` a map and
make another. The old observer keeps firing on the removed map, and Leaflet throws
`TypeError: Cannot read properties of undefined (reading '_leaflet_pos')`. Seen today in Fill in's
browser test traces. It's harmless to the angler for now, but it leaks an observer per map made
and fills the console.

**Recommended cleanup.** Disconnect the observer when the map unloads
(`map.on( 'unload', () => observer.disconnect() )`), in `createMap()`, the one place every map is
made. A browser test that opens and leaves Fill in's position map can listen for page errors.

**Size.** S. A bug ticket.

---

## 6. Resuming an upload the server already holds whole sends an empty piece, and is refused

**Where.** `tryToSend()` in `src/uploader/uploader.js`, with `Uploads::resumable()`.

**What's wrong.** If a connection drops after the server has every byte of a file but before it
finishes it, the next check answers `resume` with `received` equal to the file's size. The uploader
then sends `file.slice( size, … )`, an empty piece. The server refuses it
(`creel_upload_piece`: "A piece must hold at least one byte…"), and the file "needs a look"
although the server holds it whole. Seen today when two browser tests resumed each other's uploads
(finding 10).

**Recommended cleanup.** When a resumed upload is already whole, send its last byte again
(`offset = size - 1`), which the server takes and finishes. Or have the check finish an upload it
finds whole. Add an uploader test with the fake server.

**Size.** S. A bug ticket.

---

## 7. `Settings` is the settings screen, the settings and the data version in one

**Where.** `includes/class-settings.php`: 1,251 lines, 46 public functions. Of these, 24 are
`render_*` callbacks for Settings › creel's fields, which WordPress's settings API needs public,
plus `sanitize` and the import notice. The rest are what other code reads (`privacy()`, `maps()`,
`units()`, `video_size_limit()`, …) and the data version (`data_version()`,
`set_data_version()`, `data_version_release()`), which only `Upgrades` and moving a journal use.

**What's wrong.** Three jobs with different callers. The code that reads a setting (11 places call
`privacy()`) shares an interface with 24 functions only the screen uses. The data version is
upgrade bookkeeping stored inside the settings option, so the settings form's sanitize callback
has to carry it through every write, and moving a journal has to leave it out (`NOT_MOVED`).

**Recommended cleanup.** Split by caller: `Settings_Screen` for the page (the `render_*`
functions, `sanitize`, the notices), and `Settings` for reading and writing settings. Move the data
version into `Upgrades`' own option, which also stops the settings form's `sanitize` from having
to carry it. No stored data changes for anglers, as there's no release yet.

**Size.** M, mostly moving code. Worth doing before the screen changes round 2 brings (#95 and
others touch Settings).

---

## 8. "Which output is this?" is answered in two places

**Where.** `Rest_Lockdown::note_answer_start()`/`note_answer_end()`/`is_answering_rest()` keep
a stack of "answering an editors-only REST route" flags, and to fill it they know about
`Upload_Routes`' namespace and `Like_Routes`. `Blocks::note_preview_start()`/`note_preview_end()`
keep an "editor preview" flag on the same two hooks, and `Blocks::is_feed_or_rest()` and
`may_show_shop_links()` combine both.

**What's wrong.** Every public output asks the same question, "who will see what I'm making: a
visitor's page, a feed, the REST API, an editor's preview?", but the answer is put together from
two modules' private state, and the list of editors-only routes sits in the lockdown rather than
with the routes. A new route or output has to know to update both.

**Recommended cleanup.** One module, `Output_Context`, that hooks the REST callbacks once and
answers `is_editor_preview()`, `is_feed_or_rest()` and `is_editors_only_rest()`. Each route class
says whether it's editors-only (a constant beside its namespace), so the list lives with the routes.

**Size.** S.

---

## 9. An upgrade step for test data

**Where.** `Upgrades::steps()` holds one step, `Record_Visibility_Upgrade_Step` (data version 2,
from #78), with its tests in `Data_Upgrades_Test` and `Journal_Test_Case::lock_as_an_older_creel_did()`.

**What's wrong.** Nothing is released yet (no tag, no GitHub release), so the only journal the step
ever upgrades is the dev site's, which the map (#86) settled is test data. Its cost is small but
real: data version 2 as the baseline, a step to keep working as `Record_Visibility` changes, and
test helpers that fake an older creel.

**Recommended cleanup.** Delete the step and its test helpers, and start the first release at data
version 1. Keep the upgrade framework (`Upgrades`, `Upgrade_Step`, `Catch_Upgrade_Step`, the status
and notice, `tests/upgrade/`, `bin/check-upgrade.sh`, CI's upgrade job): the first release needs it
from its first data change, its tests use a test step of their own (`Test_Upgrade_Step`), and CI's
upgrade job turns itself on with the first release. Reset the dev site's journal once.

**Size.** S.

---

## 10. Two tabs uploading the same file at once share one upload

**Where.** `Uploads::resumable()` matches an unfinished upload by user, record, file name, size and
last-changed time.

**What's wrong.** Two uploads of the same file at the same moment (two tabs, or photo import and a
catch's Photos & videos box) find each other's unfinished upload and resume it, and one ends refused
(finding 6). It's rare for an angler. It happened in the browser tests, whose PC and phone sample
files had the same names, sizes and times; that was fixed today in the samples
(`997f129`).

**Recommended cleanup.** None needed beyond finding 6, which makes the meeting harmless. If it
matters later, the check can skip an upload whose last piece arrived in the last few seconds (still
on its way).

**Size.** S, optional.

---

## Looked at and kept as they are

- **Two read models per type** (`Catch_Fields` for editors, `Public_Catch` for visitors, and so on
  for sessions, species and gear). They look duplicated, but they're the privacy seam (ADR 0003):
  editors' read models never pass through `Public_View`, and visitors' always do. Keep.
- **The small gear read models** (`Gear_List`, `Gear_Used`, `Gear_Card`, `Public_Gear`). Small
  modules, but each has one caller (`Public_View`) and passes the deletion test: without them, each
  block's render would rebuild the same privacy-checked lists.
- **`Public_View` itself** (943 lines, 25 public functions). Wide, but deep where it counts: every
  public read goes through it, and the leak check tests it as one seam.
- **The upgrade framework** (see finding 9).
- **`src/catch-filters/address.js`** mirrors `Catch_Filters::address()`: one function on each side,
  each tested. Keep, as the page swaps results in without reloading.
- **110 `phpcs:ignore` comments** in `includes/`. A sample showed they're mostly documented
  (escaping that WordPress does, slow-query warnings for meta queries creel runs once). Not drift.
- **`Leak_Check_Test`** (1,946 lines) and **`Journal_Test_Case`** (1,430). Large, but each is one
  seam's tests (every public output; the journal's helpers). Splitting them would spread the
  `seed_journal()` and `public_outputs()` lists the overview tells tickets to extend.
- **CI** (`ci.yml`, 465 lines, 11 jobs). Each job checks a distinct promise (Debian 12 and 13,
  arm64, nightly WordPress, the zip, Plugin Check, install, browser, upgrade). No drift found.
