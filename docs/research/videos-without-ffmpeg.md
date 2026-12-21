# Videos without ffmpeg: removing a clip's location in PHP, and playing clips as uploaded

Research for [#189](https://github.com/bennyp3333/creel/issues/189). It builds on round 1's video research ([`research/videos`, `docs/research/videos.md`][r1]) and the hosting research ([`research/wordpress-hosts`][r1-hosts]), and on creel's code as of `17ac369` (`includes/class-video-file.php`, `includes/class-ffmpeg.php`, `includes/class-videos.php`). Researched 2026-12-21. Browser data is caniuse as of its 2026-12-15 data update and MDN's `main` branch on that day. No clips were downloaded or run. Claims that need a real clip are listed under Open questions, with public or made-up files to test them on.

This is research, not a decision.

## Answer

- **Yes, PHP can make most clips safe without ffmpeg, in place.** It never loads the frames into memory. It reads the movie's description (`moov`, usually under 1 MB), then writes zeros over everything that isn't needed to play one picture track and one sound track. No byte that a player needs moves, so nothing has to be rewritten.
- **Round 1's PHP plan isn't enough on its own.** It blanked the metadata boxes and refused any clip with an extra track. But extra tracks are normal. iPhones often add Apple metadata tracks (`mebx`). An iPhone 16 or later recording Spatial Audio adds a second sound track and a metadata track. GoPro clips with telemetry have at least four tracks. That rule would refuse a large share of iPhone clips and nearly every GoPro clip.
- **The fix is one rule: keep one picture track, one sound track and their frames, and zero everything else.** The other tracks' frames are found through the sample tables, which say where every frame sits. Zeroing them removes GoPro's GPS track, DJI's flight data, Apple's metadata tracks, dashcam GPS blocks hidden among the frames, and anything else that isn't the picture or the sound.
- **Positions also hide in places round 1 and creel's reader skip:** inside `free` and `skip` padding boxes (some dashcams and DJI models), in trailers stuck on the end of the file (Insta360), and among the frames with no track at all (dashcams' "freeGPS" blocks). The one rule covers the first and the last. Trailers lead to a refusal.
- **creel should refuse a clip it can't account for byte by byte:** fragmented files, a compressed movie description, data stored in another file, boxes that don't end exactly at the end of the file (a trailer), sample tables that point outside the frames' box, and any clip that still holds a position after cleaning.
- **One gap the PHP path shares with ffmpeg's copy:** some camcorders write GPS inside the video frames themselves. Neither a copy with ffmpeg nor the PHP cleaner removes it. Phones, GoPros and DJI drones aren't documented to do this. A cheap check can refuse such clips.
- **Playing clips as uploaded costs size and compatibility, not safety.** An iPhone's default clip (1080p HD at 30 fps, HEVC) is about 65 MB a minute, close to creel's own web version (about 45 MB a minute). Android phones' H.264 is about 2 to 3 times the web version. GoPro and DJI clips at default settings are 10 to 25 times bigger. A 128 MB clip holds about 2 minutes from an iPhone, about a minute from an Android phone, but only about 17 seconds from a GoPro and as little as 7 seconds from a DJI drone.
- **H.264 plays in every browser. HEVC plays almost everywhere, with gaps on Windows.** Edge on Windows needs a paid Microsoft Store extension and a graphics chip that decodes HEVC. Chrome on Windows needs the graphics chip. Firefox on Windows needs the chip or the paid extension. Phones, Macs and every browser on an iPhone or iPad play HEVC. iPhone uploads through Safari most likely arrive as H.264 anyway.
- **Posters in the browser work when that browser can show the clip.** When it can't, the browser draws nothing and raises no error, so creel must check that a real frame arrived. Then creel falls back: let the angler pick one of the catch's photos, or show a plain placeholder, and offer "Take a poster" again later from a phone or a Mac.
- **Prior art:** no PHP library does this. exiftool removes metadata boxes but rewrites the file and can't remove timed tracks. Android's own location redaction zeroes boxes in place, the same idea as creel's. In the browser, mediabunny (MPL-2.0, compatible with GPL-2.0-or-later) can copy a clip into a clean MP4 without re-encoding.
- **Recommendation:** accept videos on hosts without ffmpeg using the in-place cleaner and the refusal rules in section 2.4. Store the clip named `.mp4`, play it as uploaded, warn the angler when a clip is HEVC, and show visitors a message when their browser can't play it. Make posters in the browser, with the fallbacks above. Don't keep an unstripped original on these hosts. Test the cleaner on public sample clips before release (Open questions).

---

## Words used here

Round 1's [Words used here][r1] still apply (container, codec, stream copy, transcode, byte-range request, poster). New here:

- **Box** (Apple says **atom**): a block of the file that starts with its size and a four-letter type. Boxes nest.
- **Track:** one stream in the file: picture (video), sound (audio), or data (timecode, GPS, face boxes...).
- **Sample:** one unit of a track: a video frame, a slice of sound, or one record of data. **Chunk:** a run of samples stored side by side.
- **Sample tables:** the lists inside each track that say where its samples are in the file. `stco` or `co64` give each chunk's position, `stsc` says how many samples each chunk holds, and `stsz` gives each sample's size.
- **`mdat`:** the box that holds the samples of every track. **`moov`:** the box that describes them (the movie's description).
- **Timed metadata track:** a data track whose samples change over time, such as a GPS position for every second.
- **Trailer:** bytes stuck on after the last box, outside the box structure.

## Round 1, checked again

| Round 1 claim | Status on 2026-12-21 |
|---|---|
| Apple stores the position under `com.apple.quicktime.location.ISO6709` in a `meta` box with handler `mdta` (1.1) | Still documented ([Apple: Location metadata][apple-location]). |
| Android's redaction zeroes `loci`, `©xyz`, `gps `, `gps0` and XMP in place (1.3, 6) | Still true on `main` of MediaProvider ([RedactionUtils.java, main][aosp-redact-main]). |
| `free` and `skip` boxes may be skipped; unknown boxes should be ignored (2.2) | Still documented ([Apple: Free space atom][apple-free], [Apple: QuickTime movie files][apple-qt-files]). |
| Safari on iOS asks the photo picker for the "most compatible" version, or transcodes videos to H.264 itself (1.4) | Still in WebKit `main` (last change to the file 2026-11-03) ([WKFileUploadPanel.mm][webkit-panel]). |
| HEVC and H.264 browser support (3.1) | Same picture, with firmer Firefox versions from MDN: 134 on Windows, 136 on macOS, 137 on Linux and Android (section 3.2). |
| WebCodecs in Chrome, Edge, Firefox 130+, Safari 26+, not Firefox for Android (3.6) | Unchanged in caniuse ([caniuse WebCodecs][caniuse-webcodecs]). |
| PHP path: "refuse files with a track that is neither video nor audio" (2.2) | **Not workable.** Ordinary iPhone and GoPro clips have such tracks (section 1). Zeroing their samples is needed from the start (section 2). |
| PHP path: leave `free` boxes alone (2.2) | **Not safe.** Some cameras keep GPS inside `free` and `skip` boxes (section 1.7). |
| MDN: Firefox doesn't play H.264 in QuickTime (3.2) | MDN's table still says so, but Firefox's source accepts `video/quicktime` as an MP4 type (section 3.3). Needs a test. |

## 1. Where clips hold a position

### 1.1 Summary

| Where | Who writes it | In the description (`moov`) or among the frames? | Can PHP blank it in place? |
|---|---|---|---|
| `meta` box keys (`location.ISO6709` and friends) | iPhone, other Apple software | Description | Yes: rename to `free`, zero it |
| `udta/©xyz` | Android phones (Samsung, Pixel), some DJI | Description | Yes: blank `udta` |
| `udta/loci` (3GPP) | ffmpeg, 3GP writers | Description | Yes: blank `udta` |
| XMP (`uuid` box, `udta/XMP_`) | Editing apps, Adobe tools | Description or top level | Yes: blank it |
| Timed metadata track `mebx` | iPhone (faces, orientation, Live Photo; GPS allowed by the format) | Samples among the frames | Yes: zero its samples, blank the track |
| GoPro GPMF track (`gpmd`) | GoPro HERO5 to HERO11, HERO13 | Samples among the frames | Yes: same |
| DJI `djmd` and `dbgi` tracks | Recent DJI drones and Osmo cameras | Samples among the frames | Yes: same |
| Google `camm` track | 360 cameras for Street View | Samples among the frames | Yes: same |
| Subtitle and text tracks (`tx3g`, `text`) | Some drones (Yuneec, Autel), others | Samples among the frames | Yes: same |
| Inside `free` or `skip` boxes | Some dashcams, some DJI models | Either | Yes: zero their contents |
| "freeGPS" blocks with no track | Dashcams (Novatek and others) | Among the frames, unreferenced | Yes: zero every byte no kept track uses |
| Trailer after the last box | Insta360, some dashcams | After the boxes | Truncation is possible; refusing is simpler |
| Inside the video frames (H.264 SEI, "MDPM") | AVCHD camcorders | Inside the kept picture track | No, not cheaply (and ffmpeg's copy keeps it too) |

ExifTool, the reference tool for this, "currently reads 128 different types of timed GPS metadata" ([ExifTool QuickTime Stream Tags][et-qt]). The list above names the kinds that matter for phones, action cameras and drones. The rest is why creel should zero everything it doesn't keep, rather than hunt for known formats.

### 1.2 iPhone

- **Movie-level keys.** The position is a key in the movie's `meta` box, with handler type `mdta` ([Apple: Location metadata][apple-location]). creel's reader already finds it (`Video_File::read_metadata()`).
- **`mebx` timed metadata tracks are common.** An ffmpeg patch from October 2025 says these tracks "often appear on iPhones, especially when shooting cinematic mode", and that ffmpeg drops them when copying ([ffmpeg-devel, 2025-10-21][ffmpeg-mebx]). ExifTool's source names "Apple iPhone7+ hevc 'Core Media Data Handler'" as a source of them ([QuickTimeStream.pl][et-stream-src]). A video player's bug tracker says they carry "video orientation, detected faces, and live photo info" ([Parole #141][parole-mebx]).
- **What a `mebx` track can hold.** Apple's format lets a timed metadata track carry any key that changes over time. Apple lists "Location-based information (such as GPS)" among its examples ([Apple: Overview of timed metadata][apple-timed]). The keys a track uses are declared in its sample description (`keys`), in the movie's description ([Apple: Timed metadata sample description][apple-mebx]). The values are in the samples, among the frames.
- **Does the Camera app put the position there?** No evidence was found. ExifTool lists the iPhone's timed keys as `detected-face`, `live-photo-info`, `scene-illuminance`, `still-image-time` and `video-orientation`. Its location keys are the movie-level, writable ones ([ExifTool QuickTime Keys Tags][et-qt]). But any iPhone app can record timed metadata through `AVCaptureMetadataInput`, "a capture input for providing timed metadata to a capture session" ([Apple: AVCaptureMetadataInput][apple-avcmi]). So creel can't assume a `mebx` track holds no position.
- **Spatial Audio clips have extra tracks.** Apple, WWDC25: "There are two audio tracks: a stereo track in AAC format, and a Spatial Audio track in the new Apple Positional Audio Codec (or APAC) format… The stereo track is included for compatibility with devices that don't support Spatial Audio." Apple adds: "There must be two audio tracks and a metadata track" ([WWDC25 session 251][wwdc25-251]). Browsers play AAC. APAC isn't in MDN's list of web audio codecs ([MDN audio codecs][mdn-audio-codecs]).

### 1.3 Samsung and Pixel

- **Position.** Android's writer stores it as `©xyz` in `udta` (round 1, 1.2). Nothing else was found for Pixel phones. Whether a Pixel clip has extra tracks couldn't be confirmed.
- **Samsung extras.** ExifTool documents a `smta` box in `udta` with the model name and an `svss` value, and a top-level `sefd` "Samsung trailer" box ([ExifTool Samsung Tags][et-samsung], [ExifTool QuickTime Tags][et-qt]). Neither is documented to hold a position. creel already reads Samsung's `com.samsung.android.utc_offset` key.
- **Google's `camm` track** (Camera Motion Metadata, from Street View) has GPS fields: latitude, longitude and altitude in types 5 and 6 ([ExifTool camm tables][et-qt], [Google camm spec][google-camm]). It's written by 360 cameras for Street View, not by phones' camera apps as far as found.

### 1.4 GoPro

- **Tracks.** "Telemetry carrying MP4 files will have a minimum of four tracks: Video, audio, timecode and telemetry (GPMF). A fifth track ('SOS') is used in file recovery in HERO4 and HERO5" ([gpmf-parser README][gpmf]). The telemetry track has handler subtype `meta`, the name "GoPro MET" and sample description type `gpmd`. Its samples are in `mdat`, found through `stco` like any other track's (same source).
- **GPS.** GPMF carries `GPS5` (latitude, longitude, altitude, speeds) and `GPS9`. Cameras with GPS: HERO5 Black (with GPS on), up to HERO11; "No GPS receiver in HERO12"; "GPS returns for HERO13" ([gpmf-parser README][gpmf]). GoPro also writes a `GPMF` box in `udta` with camera settings ([ExifTool GoPro Tags][et-gopro]).
- **Public samples.** gpmf-parser's repo has sample clips (`hero5.mp4` to `hero8.mp4`, `Fusion.mp4`, `max-*.mp4`), licensed Apache-2.0 or MIT ([samples folder][gpmf-samples]). They suit manual tests. They likely hold real positions, so don't copy them into creel's repo or quote what they hold.

### 1.5 DJI drones and cameras

- **`djmd` and `dbgi` tracks.** ExifTool: "Tags found in protobuf-format DJI djmd and dbgi timed metadata." It lists GPS fields for the Avata 2, Air 3, Air 3s, Mavic 3 and 4 Pro, Mini 4 Pro, Mini 5 Pro, Neo, Osmo 360 and Osmo Action 4 to 6, among others ([ExifTool DJI Tags][et-dji]).
- **Other places.** ExifTool reads a `free` box format "(written by some DJI models)", and a non-standard DJI `©mdl` tag in `udta` ([ExifTool QuickTime Tags][et-qt]). Many DJI models also write the flight log as a separate `.SRT` file beside the clip. That file isn't uploaded with the clip.
- **Subtitle tracks.** ExifTool reads "tx3g sbtl timed metadata of Yuneec and Autel drones, and subtitle text in some other videos" ([ExifTool tx3g Tags][et-qt]). Whether older DJI models put GPS in a subtitle track inside the MP4 wasn't confirmed from a primary source.

### 1.6 XMP

ExifTool finds XMP in a `uuid` box (top level or in a track) and in `udta/XMP_` ([ExifTool QuickTime Tags][et-qt]). Android's redaction also blanks XMP in videos ([RedactionUtils.java, main][aosp-redact-main]). XMP can hold `exif:GPSLatitude`. creel's reader already looks for `GPSLatitude` text in boxes it reads.

### 1.7 Padding, trailers and the frames' box

- **`free` and `skip` boxes.** ExifTool reads data from them: `free` holds "Pittasoft" dashcam data, "written by some DJI models", and `skip` can hold "LigoGPSInfo" ([ExifTool QuickTime Tags][et-qt]). creel's reader skips `free`, `skip` and `wide` at the top level (`Video_File::UNREAD_BOXES`).
- **GPS among the frames, with no track.** Dashcams write "freeGPS" blocks into `mdat`. ExifTool finds them with a brute-force scan, because "some videos don't reference all freeGPS info from 'gps ' table… and some videos don't put 'gps ' data in mdat" ([QuickTimeStream.pl][et-stream-src]).
- **Trailers.** ExifTool reads an "Insta360 trailer (INSV, INSP and MP4 files)" found by a magic number at the very end of the file, a RIFF trailer from an Auto-Vox dashcam and a Kenwood dashcam trailer ([QuickTimeStream.pl][et-stream-src]).
- **Inside the frames.** AVCHD camcorders store GPS in the H.264 stream itself, in "the unregistered user data with UUID 17ee8c60f84d11d98cd60800200c9a66 in the H.264 Supplemental Enhancement Information (SEI)" ([ExifTool H264 MDPM Tags][et-h264]). ExifTool can parse SEI in MP4s too ([ExifTool `-ee` option][et-pod]). Phones, GoPros and DJI drones aren't documented to do this.

## 2. Making a clip safe in PHP, in place

### 2.1 The three tools

All three change bytes where they are. None reads the frames into memory, and none moves a byte that a player needs.

1. **Rename a box to `free` and zero its contents.** "Both `free` and `skip` atoms designate unused space… When reading a QuickTime movie, your application may safely skip these atoms" ([Apple: Free space atom][apple-free]). Apple also uses free space "to zero out bytes within a metadata atom after editing and removing elements from it" ([Apple: Metadata atoms][apple-meta]). The MP4 registry lists `free` ("free space") and `skip` as boxes of the ISO standard, ISO/IEC 14496-12 ([MP4RA box list][mp4ra]). The ISO text itself is paid, so it wasn't read for this.
2. **Zero a track's samples.** A sample's position is found from the sample tables: the chunk that holds it (`stsc`), the chunk's position (`stco` or `co64`) and the sizes of the samples before it in the chunk (`stsz`) ([Apple: Using sample atoms][apple-sample-use]). Chunk positions are "file offsets, not the offset into any atom" ([Apple: Chunk offset atom][apple-stco]). So PHP can `fseek` to each chunk and write zeros, without reading it.
3. **Cut a trailer off the end** (`ftruncate`). It's in place, but it needs certainty about where the boxes end. Refusing such files is simpler (section 2.4).

**Overwriting a value with as many bytes** (for example `+00.0000+000.0000/` over a position) also works, but it's not recommended. It leaves the key in place, and 0, 0 is a real point that some readers show as a place. Blanking the whole box leaves nothing.

### 2.2 The rule: keep one picture track, one sound track and their samples

The aim: after cleaning, every byte of the file is either part of the movie's description that playback needs, or a sample of the kept picture or sound track, or zero.

1. **Walk the top-level boxes** (creel's `Video_File::read()` already does). They must end exactly at the end of the file. There must be exactly one `moov`.
2. **Pick the tracks to keep.** The first enabled track with handler `vide` (the picture), and the first enabled track with handler `soun` whose sample description is AAC (`mp4a`). That skips an iPhone's APAC track. A clip with no sound is fine.
3. **Drop every other track.** For each one, read its sample tables and zero its chunks. Then rename its `trak` box to `free` and zero the rest of it. Metadata tracks are small, so this writes little.
4. **Blank the metadata boxes in the description.** Every `udta`, `meta`, `uuid` and `XMP_` box in `moov` and in the kept tracks, as round 1 planned. Also zero the contents of every `free` and `skip` box (section 1.7).
5. **Blank other top-level boxes.** Every top-level box other than `ftyp`, `moov`, `mdat`, `free`, `skip` and `wide` (round 1). Zero the contents of `free`, `skip` and `wide` too.
6. **Zero every byte of `mdat` that no kept chunk covers.** List the kept tracks' chunks (position and length), sort them, and write zeros into the gaps. This removes the dropped tracks' samples a second time, and catches data that no track points at, such as dashcam GPS blocks.
7. **Check.** Read the file again. It must have one picture track, at most one sound track, no metadata boxes other than `free`, and zeros outside the kept chunks. `Video_File::holds_position()` must be false. Otherwise refuse and delete it.

**Keep:** `ftyp`, `mvhd` (it holds the time recording ended, which stays public by decision, [#12](https://github.com/bennyp3333/creel/issues/12)), the kept tracks' `tkhd` (rotation), `edts`, `mdia`, `mdhd`, `hdlr`, `minf` and `stbl` with the sample description (HDR and Dolby Vision settings live there), and `mdat`.

**What it costs.** It reads `moov` (round 1: usually well under 1 MB) and writes only zeros over what it removes. Memory holds the kept tracks' chunk lists: a few thousand numbers for a 2-minute clip. This is an estimate from the box layout, not a measurement. It suits shared hosts' 30-second time limits.

**Why renaming a track to `free` should be safe.** QuickTime readers must ignore unknown boxes: "If your application encounters an unknown atom type in a QuickTime file, it should simply ignore it" ([Apple: QuickTime movie files][apple-qt-files]). A dropped track may still be named by another track's reference (`tref`), such as a GoPro video track's link to its timecode track. Track references only describe relationships, such as timecode or subtitles to sound ([Apple: Track references][apple-tref]). Browsers use only the picture and sound. That a dangling reference is harmless in Chrome, Firefox and Safari is reasoning: test it (Open question 2). The cleaner can also blank `tref` boxes in the kept tracks.

### 2.3 What it can't do

- **Remove GPS inside the frames** (section 1.7). Copying with ffmpeg (`-c copy`, which is creel's `Ffmpeg::rewrap()`) doesn't remove it either. That needs a bitstream filter, which creel doesn't use today. A cheap guard: scan the first megabyte of the picture track for the MDPM UUID and refuse if found.
- **Move the description to the front.** iPhone files may keep `moov` at the end. Browsers then fetch the end with a range request before playing ([MDN: HTTP range requests][mdn-range]), which costs one extra round trip.
- **Change the codec, size or container.** A `.mov` stays QuickTime inside. It can still be named `.mp4` (section 3.3).

### 2.4 Refusal rules

creel refuses a clip, with "creel can't remove where this clip was filmed without ffmpeg on the server" or a more specific message, when:

1. Its top-level boxes don't end exactly at the end of the file. That catches trailers, cut-off uploads and junk.
2. It has no `moov`, more than one `moov`, or a `moov` bigger than creel reads (64 MB today, `Video_File::LONGEST_DESCRIPTION`).
3. It's fragmented: it has a `moof`, `mvex`, `sidx` or `mfra` box.
4. Its description is compressed (`cmov`, listed by [ExifTool][et-qt]). The cleaner couldn't see inside.
5. It has no enabled picture track.
6. A kept track's data isn't in this file (its data reference isn't marked self-contained).
7. A kept track's sample tables don't add up: a chunk outside an `mdat` box's contents, chunks that overlap each other or a dropped track's chunks, or counts that run past the table. The compact sample-size table `stz2` can be refused too, or supported.
8. The guard in section 2.3 finds camcorder GPS in the frames.
9. The check in section 2.2 step 7 fails.
10. It's over the size limit (creel's existing `Videos::size_refusal()`).

A clip with extra tracks is **not** refused: its extra tracks are zeroed.

### 2.5 What this means for creel's code

- `Video_File` already walks boxes and finds positions in the description. The cleaner adds: reading `trak` handlers and sample tables, writing zeros, and the stronger check in step 7. Its "says where" check can't see into `free` boxes or the frames' box today, so it shouldn't be the PHP path's only check.
- **A side finding for the ffmpeg path.** `Ffmpeg::rewrap()` maps `0:a:0?`, the first sound track. On an iPhone clip with Spatial Audio, the first sound track might be APAC, which browsers can't play. Apple doesn't say which comes first ([WWDC25 session 251][wwdc25-251]). An ffmpeg ticket reports that `-map 0:a` doesn't skip disabled tracks ([ffmpeg #11223][ffmpeg-11223]). Check this on a real clip (Open question 5).
- **Kept originals.** The README says creel keeps "videos as they were uploaded, with where they were filmed" in `wp-content/uploads/creel-originals/`, which nginx must refuse to serve. Without ffmpeg there's no web version to keep an original for. On hosts that ignore `.htaccess` (the nginx-based managed hosts in the hosting research), such a folder would be public. So the PHP path shouldn't keep originals.

## 3. Playing clips as uploaded

### 3.1 How big a minute is

| Device, default setting | Bitrate | MB a minute | In 128 MB | In 500 MB (creel's default limit) | Source |
|---|---|---|---|---|---|
| iPhone, 1080p HD at 30 fps, HEVC (the default) | about 8.7 Mbit/s | about 65 | about 2 min | about 7.5 min | [MacRumors][macrumors-size] (the phone shows the figure in Settings › Camera › Record Video) |
| iPhone, H.264 ("Most Compatible", or converted by Safari's upload) | about 2× HEVC | about 130 | about 1 min | about 3.8 min | Estimate: HEVC "theoretically" makes files "half that of AVC" ([MDN][mdn-hevc]) |
| Samsung or Pixel, 1080p at 30 fps, H.264 | 14 to 22 Mbit/s | 105 to 160 | 50 to 75 s | 3 to 4.7 min | GSMArena measurements of older models: Galaxy S10 14, Galaxy S6 17, first Pixel 21.6 Mbit/s ([S10][gsma-s10], [S6][gsma-s6], [Pixel][gsma-pixel]). No current vendor figure was found. |
| GoPro HERO13 Black, "Standard" bit rate (the default) | about 60 Mbit/s | about 450 | about 17 s | about 67 s | Maximum 120 Mbit/s at "High" ([spec sheet][gopro-spec]). That Standard is the default and about half of High is a reviewer's figure, not GoPro's. |
| DJI Mini 4 Pro, highest setting | up to 150 Mbit/s | up to 1,125 | about 7 s | about 27 s | "Max Video Bitrate H.264/H.265: 150 Mbps" ([DJI][dji-mini4]). Its default bitrate isn't published. |
| creel's web version (ffmpeg path), 1080p | at most 6 Mbit/s | at most 45 | | | `Video_Quality` in creel's code |

Notes:

- MB a minute = Mbit/s × 7.5.
- **128 MB is the Media Library's limit** that the README asks for. creel's own uploader sends 16 MB pieces, so its real limit is the Settings › creel › Videos size limit, 500 MB by default (`Videos::DEFAULT_SIZE_LIMIT`).
- For iPhone clips, playing the upload costs little extra size. For Android, about 2 to 3 times the web version. For GoPro and DJI, 10 to 25 times, and the size limit refuses most clips anyway. Anglers can trim or export a shorter clip in the camera's phone app first. Whether those apps keep the GPS track in an export wasn't checked.

### 3.2 Which browsers play HEVC and H.264

HEVC (H.265), as of December 2026:

| | Windows | macOS | Android | iOS and iPadOS |
|---|---|---|---|---|
| **Chrome** | Only with a graphics chip that decodes HEVC | Yes (Big Sur and later) | Yes (Android 5.0 and later) | Yes |
| **Edge** | Only with that chip **and** the paid "HEVC Video Extensions" from the Microsoft Store | Yes | Yes, same as Chrome | Yes |
| **Firefox** | From 134: with that chip, or in software if the user pays for the extension | From 136: yes, in hardware or software | From 137: hardware only | Yes |
| **Safari** | (none) | Yes (High Sierra and later) | (none) | Yes |

Sources: [caniuse HEVC][caniuse-hevc] (data file at [this commit][caniuse-hevc-data]), [MDN video codecs, HEVC][mdn-hevc]. Chrome supports HEVC "for devices with hardware support on Windows 8+… for all devices on macOS Big Sur 11+ and Android 5.0+". Edge on Windows needs hardware and "HEVC video extensions from the Microsoft Store". Firefox: Windows from 134, "on Windows the user must pay for and install an extension" for software decoding; macOS from 136; Android from 137 "using hardware only" ([MDN][mdn-hevc]).

- **iOS:** browsers there use Safari's engine, so all of them play what Safari plays (round 1, 3.1). The EU has allowed other engines since iOS 17.4. Whether any browser ships one in December 2026 wasn't checked.
- **Which chips decode HEVC for Chrome on Windows:** Intel HD 4400 or HD 515 and above, NVIDIA GT 635 or GTX 645 and above, AMD RX 460 and above, Qualcomm Adreno 618 and above ([Chromium HEVC guide][hevc-guide], which caniuse cites). That's most PCs from the last ten years. iPhone HDR clips are 10-bit, which older chips may not decode. The guide's table lists 10-bit support only for newer chips (same source).
- **H.264** plays in every current browser on every system: Chrome, Edge, Safari, and Firefox from 35 (Linux "if the appropriate system libraries are installed") ([caniuse H.264][caniuse-h264]).
- **HDR.** iPhones record HDR "on supported models" unless HDR Video is turned off ([Apple: Change video recording settings][apple-rec-settings]). Played as uploaded, HDR clips depend on the browser's tone mapping. The Chromium HEVC guide says Firefox "doesn't seems able to render HLG/PQ correctly" ([Chromium HEVC guide][hevc-guide]). That's a secondary source, so test it.

### 3.3 `.mov` without converting it

- **Chrome** reads MP4 and QuickTime with the same reader: ffmpeg's `mov` demuxer, which Chromium allows (`"ogg,matroska,wav,flac,mp3,mov"`) and names `"mov,mp4,m4a,3gp,3g2,mj2"` ([ffmpeg_glue.cc][chromium-glue]). Chromium registers `video/mp4` but not `video/quicktime` as a type ([mime_util_internal.cc][chromium-mime]). So a QuickTime file served as `video/mp4` should play in Chrome.
- **Firefox** accepts `video/quicktime` as one of its MP4 types, beside `video/mp4` and `video/x-m4v` ([MP4Decoder.cpp][ff-mp4decoder]). MDN's container table, which says no browser plays H.264 in QuickTime, looks out of date ([MDN containers][mdn-containers]).
- **WordPress** accepts a `.mov` renamed `.mp4`, because only the major type ("video") has to match (round 1, 2.3). Its `[video]` shortcode then plays it (round 1, 3.2).
- So the PHP path can **store the clip named `.mp4`**, keeping QuickTime inside. Whether every browser then plays a real iPhone file is Open question 3.

### 3.4 What visitors see when their browser can't play a clip

- A page can ask first: `HTMLMediaElement.canPlayType()` or `MediaCapabilities.decodingInfo()` with the clip's codec string ([MDN canPlayType][mdn-canplaytype]). creel knows the codec from the clip's sample description.
- A `<video>` that can't play fires an `error` event (`MEDIA_ERR_SRC_NOT_SUPPORTED` or `MEDIA_ERR_DECODE`) ([MDN MediaError][mdn-mediaerror]). Its fallback content is shown only to browsers that have no `<video>` at all.
- So creel's player can show the poster with a short line, such as "This browser can't play this clip", and a link to download it. The angler sees the warning at upload: "Some browsers, including Edge on Windows without a paid extension, can't play this clip" (round 1's wording).

## 4. Posters in the browser

- **A browser draws nothing from a clip it can't decode, and says nothing.** The HTML standard: for a video, "If image's readyState attribute is either HAVE_NOTHING or HAVE_METADATA, then return bad", and `drawImage()` then returns "without drawing anything" ([HTML: canvas][html-canvas]). No error is raised. A blank canvas still becomes a valid, all-black JPEG.
- **So creel must check that a real frame arrived** before saving the poster:
  - wait for `requestVideoFrameCallback()`, which fires when a frame is shown (Chrome 83, Firefox 132, Safari 15.4, [MDN browser data][bcd-rvfc]);
  - check `videoWidth` is above 0 and `readyState` is at least `HAVE_CURRENT_DATA`;
  - treat an `error` event as "can't decode".

  When the picture can't be decoded but the sound can, some browsers may play sound with no picture. That's untested reasoning. The checks above catch it either way.
- **WebCodecs doesn't help.** `VideoDecoder.isConfigSupported()` tells in advance whether HEVC can be decoded (Chrome 94, Firefox 130, Safari 16.4, not Firefox for Android, [MDN browser data][bcd-videodecoder]). But it uses the same decoders as `<video>`. On Chrome, HEVC in WebCodecs needs the same hardware ([Chromium HEVC guide][hevc-guide]).
- **When it happens.** An angler uploading from a phone can decode their own clip: phones play HEVC (section 3.2), and Safari's upload most likely converts to H.264 (round 1, 1.4). The gap is an HEVC clip copied to a Windows PC and uploaded from Edge or Firefox there.
- **Fallbacks, from simplest:**
  1. Use one of the catch's photos as the clip's poster, picked by the angler. creel's poster is an ordinary image attachment.
  2. Show a plain placeholder (creel's own image, with a play symbol and the clip's length, which creel reads from `mvhd`).
  3. Mark the clip "no poster yet", and offer **Take a poster** when the angler next opens the catch in a browser that can play it. creel already has "Use this frame".
  4. Decode in WebAssembly (for example ffmpeg.wasm, or an HEVC decoder such as libde265). It's heavy, it raises HEVC patent questions, and it isn't recommended.
- The poster JPEG holds only pixels, so it carries no GPS (round 1, 5.2).

## 5. Prior art

| Tool | What it does | In place? | Timed tracks? | Licence (fits GPL-2.0-or-later?) |
|---|---|---|---|---|
| [ExifTool][et-home] (Perl; version 13.69, 2026-12-15) | Deletes QuickTime metadata (`-all=`). "Deleting ItemList also deletes Keys tags" ([docs][et-pod]) | No: rewrites the file and fixes chunk offsets (`stco`, `co64`) ([WriteQuickTime.pl][et-writeqt]) | No: they are "timed metadata that are not yet writable" ([ExifTool Keys][et-qt]), and its timed GPS tags are all listed as not writable | "Same terms as Perl itself" (Artistic or GPL): yes. Needs Perl and `exec()`, which managed hosts switch off |
| [AtomicParsley][atomicparsley] (C) | `--metaEnema` "douches away every atom under moov.udta.meta.ilst"; `--manualAtomRemove` | Only "if possible, padding will be used to update without a full rewrite" | No | GPL-2.0: yes as a program. Needs `exec()` |
| [Android MediaProvider][aosp-redact-main] | Zeroes `loci`, `©xyz`, `gps `, `gps0` and XMP ranges when an app without location permission reads a clip | Yes (at read time) | No | Apache-2.0: compatible with GPLv3, not GPLv2 ([FSF][fsf-apache]). Borrow the idea, not the code |
| [@xoi/gps-metadata-remover][xoi] (JavaScript) | Overwrites the `meta` position, XMP and `©xyz` in MOV and MP4 | Yes | No | Apache-2.0 (as above). Last updated 2024 |
| [mediabunny][mediabunny] (TypeScript, 1.66.8, 2026-12-15) | Converts in the browser. Copies without re-encoding by default; `tracks: 'primary'` keeps the main picture and sound; `tags: {}` "remove[s] all metadata"; `fastStart` puts the description first ([conversion guide][mb-conv], [output formats][mb-out]) | No: writes a new MP4 in the browser | Drops them | MPL-2.0. GPL-2.0-or-later is a "Secondary License", so it can ship with creel ([MPL-2.0 §1.12, §3.3][mpl]) |
| [mp4box.js][mp4boxjs] | Reads and segments MP4 in the browser | (Not checked for writing) | | BSD-3-Clause: yes |
| [gpmf-parser][gpmf] | Reads GoPro telemetry | Reads only | | Apache-2.0 or MIT: yes (MIT) |
| getID3 (bundled with WordPress) | Reads metadata, including positions | Reads only (round 1, 1.5) | | |
| [belisoful/php-image][php-image] | PHP image metadata editing, v0.1.0 from 2026-09 | Its description lists image formats only | | BSD-3-Clause. Too young to rely on |

- **No PHP library** was found that removes a clip's position, in place or not.
- **Android's redaction is the model** for the in-place idea. creel's cleaner extends it to Apple's keys, timed tracks and gap zeroing.
- **A browser-side option.** WordPress 7.1 already uses mediabunny to convert GIFs in Chromium browsers (round 1, 3.6). creel's uploader could do the same with a clip before sending it: copy it into a clean MP4 with one picture track and one sound track, no metadata, and the description first. That would also turn a `.mov` into a real MP4 and speed up playback. The server must still clean and check every clip, because uploads also arrive through WordPress's own screens and from other clients. Whether mediabunny's copy works where WebCodecs is missing (Firefox for Android), and its memory use on a phone for a 128 MB clip, weren't checked. This fits a later release.

## Open questions

Test with public sample clips or made-up files only. Never commit clips that hold a real position, and don't quote positions from them.

1. **Do ordinary iPhone, Samsung and Pixel clips have extra tracks, and what's in them?** Use `ffprobe` or `exiftool -ee` on public sample clips, or on the owner's own clips kept off the repo. Count the tracks. Check whether any `mebx` track declares a location key.
2. **Do browsers play a cleaned file?** Build test files by hand in PHP (creel's tests already make box structures): a dropped track renamed `free`, a dangling `tref`, zeroed gaps in `mdat`. Play them in Chrome, Edge, Firefox and Safari.
3. **Does a QuickTime file named `.mp4` and served as `video/mp4` play** in Firefox and Chrome? Try one H.264 and one HEVC iPhone clip.
4. **GoPro:** run the cleaner on gpmf-parser's public samples ([samples][gpmf-samples]) and check with `exiftool -ee` that no GPS is left. Keep the files out of the repo.
5. **Spatial Audio:** on an iPhone 16 or later clip, which sound track comes first, and which does `Ffmpeg::rewrap()`'s `0:a:0?` pick?
6. **Which phone apps keep the GPS track** when exporting a trimmed GoPro or DJI clip (GoPro Quik, DJI Fly)?
7. **The browser-side option:** does mediabunny's copy work in Firefox for Android, and how much memory does a 128 MB clip need on a phone?
8. **Camcorder GPS in frames:** is a scan of the first megabyte enough to catch MDPM, or does it appear later in a clip?

## Sources

[r1]: https://github.com/bennyp3333/creel/blob/research/videos/docs/research/videos.md
[r1-hosts]: https://github.com/bennyp3333/creel/blob/research/wordpress-hosts/docs/research/wordpress-hosts.md
[apple-location]: https://developer.apple.com/documentation/quicktime-file-format/location_metadata
[apple-free]: https://developer.apple.com/documentation/quicktime-file-format/free_space_atom
[apple-qt-files]: https://developer.apple.com/documentation/quicktime-file-format/quicktime_movie_files
[apple-meta]: https://developer.apple.com/documentation/quicktime-file-format/metadata_atoms_and_types
[apple-timed]: https://developer.apple.com/documentation/quicktime-file-format/overview_of_timed_metadata
[apple-mebx]: https://developer.apple.com/documentation/quicktime-file-format/timed_metadata_sample_descriptions
[apple-avcmi]: https://developer.apple.com/documentation/avfoundation/avcapturemetadatainput
[apple-sample-use]: https://developer.apple.com/documentation/quicktime-file-format/using_sample_atoms
[apple-stco]: https://developer.apple.com/documentation/quicktime-file-format/chunk_offset_atom
[apple-tref]: https://developer.apple.com/documentation/quicktime-file-format/track_references
[apple-rec-settings]: https://support.apple.com/guide/iphone/change-video-recording-settings-iphc1827d32f/ios
[wwdc25-251]: https://developer.apple.com/videos/play/wwdc2025/251/?time=130
[aosp-redact-main]: https://android.googlesource.com/platform/packages/providers/MediaProvider/+/refs/heads/main/src/com/android/providers/media/util/RedactionUtils.java
[webkit-panel]: https://github.com/WebKit/WebKit/blob/09aafa4d672b6b580670b81344b33b67b792f41d/Source/WebKit/UIProcess/ios/forms/WKFileUploadPanel.mm#L690-L705
[et-home]: https://exiftool.org/
[et-qt]: https://exiftool.org/TagNames/QuickTime.html
[et-gopro]: https://exiftool.org/TagNames/GoPro.html
[et-dji]: https://exiftool.org/TagNames/DJI.html
[et-samsung]: https://exiftool.org/TagNames/Samsung.html
[et-h264]: https://exiftool.org/TagNames/H264.html
[et-pod]: https://exiftool.org/exiftool_pod.html
[et-stream-src]: https://github.com/exiftool/exiftool/blob/master/lib/Image/ExifTool/QuickTimeStream.pl
[et-writeqt]: https://github.com/exiftool/exiftool/blob/master/lib/Image/ExifTool/WriteQuickTime.pl
[ffmpeg-mebx]: https://go.mail-archive.com/ffmpeg-devel@ffmpeg.org/msg186032.html
[ffmpeg-11223]: https://lists.ffmpeg.org/archives/list/ffmpeg-trac@ffmpeg.org/thread/LG427WOUOLTDCT45UQGOCJK2IPFUOSHJ/
[parole-mebx]: https://gitlab.xfce.org/apps/parole/-/issues/141
[google-camm]: https://developers.google.com/streetview/publish/camm-spec
[gpmf]: https://github.com/gopro/gpmf-parser
[gpmf-samples]: https://github.com/gopro/gpmf-parser/tree/main/samples
[mp4ra]: https://mp4ra.org/registered-types/boxes
[macrumors-size]: https://www.macrumors.com/how-to/save-storage-space-recording-video-iphone-ipad/
[gsma-s10]: https://www.gsmarena.com/samsung_galaxy_s10-review-1903p8.php
[gsma-s6]: https://www.gsmarena.com/samsung_galaxy_s6-review-1227p9.php
[gsma-pixel]: https://www.gsmarena.com/google_pixel-review-1518p8.php
[gopro-spec]: https://cliftoncameras.co.uk/uploads/downloads/Product%20Specifications/GoPro/GoPro%20Hero13%20Black%20Full%20Spec.pdf
[dji-mini4]: https://www.dji.com/mini-4-pro/specs
[caniuse-hevc]: https://caniuse.com/hevc
[caniuse-hevc-data]: https://github.com/Fyrd/caniuse/blob/040570e64bf3f8a3198ccf8e860934d88f971d7d/features-json/hevc.json
[caniuse-h264]: https://caniuse.com/mpeg4
[caniuse-webcodecs]: https://caniuse.com/webcodecs
[mdn-hevc]: https://developer.mozilla.org/en-US/docs/Web/Media/Guides/Formats/Video_codecs#hevc_h.265
[mdn-audio-codecs]: https://developer.mozilla.org/en-US/docs/Web/Media/Guides/Formats/Audio_codecs
[mdn-containers]: https://developer.mozilla.org/en-US/docs/Web/Media/Guides/Formats/Containers#quicktime
[mdn-range]: https://developer.mozilla.org/en-US/docs/Web/HTTP/Guides/Range_requests
[mdn-canplaytype]: https://developer.mozilla.org/en-US/docs/Web/API/HTMLMediaElement/canPlayType
[mdn-mediaerror]: https://developer.mozilla.org/en-US/docs/Web/API/MediaError
[hevc-guide]: https://github.com/StaZhu/enable-chromium-hevc-hardware-decoding
[chromium-glue]: https://github.com/chromium/chromium/blob/main/media/filters/ffmpeg_glue.cc
[chromium-mime]: https://github.com/chromium/chromium/blob/main/media/base/mime_util_internal.cc
[ff-mp4decoder]: https://github.com/mozilla-firefox/firefox/blob/main/dom/media/mp4/MP4Decoder.cpp
[html-canvas]: https://html.spec.whatwg.org/multipage/canvas.html#check-the-usability-of-the-image-argument
[bcd-rvfc]: https://github.com/mdn/browser-compat-data/blob/main/api/HTMLVideoElement.json
[bcd-videodecoder]: https://github.com/mdn/browser-compat-data/blob/main/api/VideoDecoder.json
[atomicparsley]: https://github.com/wez/atomicparsley
[xoi]: https://github.com/kousun12/gps-metadata-remover
[mediabunny]: https://github.com/Vanilagy/mediabunny
[mb-conv]: https://github.com/Vanilagy/mediabunny/blob/main/docs/guide/converting-media-files.md
[mb-out]: https://github.com/Vanilagy/mediabunny/blob/main/docs/guide/output-formats.md
[mpl]: https://www.mozilla.org/en-US/MPL/2.0/
[mp4boxjs]: https://github.com/gpac/mp4box.js
[php-image]: https://packagist.org/packages/belisoful/php-image
[fsf-apache]: https://www.gnu.org/licenses/license-list.html#apache2

- Round 1 video research: [docs/research/videos.md on research/videos][r1]. Hosting research: [docs/research/wordpress-hosts.md][r1-hosts].
- Apple: [Location metadata][apple-location], [Free space atom][apple-free], [QuickTime movie files][apple-qt-files], [Metadata atoms and types][apple-meta], [Overview of timed metadata][apple-timed], [Timed metadata sample description][apple-mebx], [AVCaptureMetadataInput][apple-avcmi], [Using sample atoms][apple-sample-use], [Chunk offset atom][apple-stco], [Track references][apple-tref], [Change video recording settings][apple-rec-settings], [WWDC25 session 251][wwdc25-251].
- Android: [RedactionUtils.java on main][aosp-redact-main]. Google: [Camera Motion Metadata spec][google-camm].
- WebKit: [WKFileUploadPanel.mm][webkit-panel]. Chromium: [ffmpeg_glue.cc][chromium-glue], [mime_util_internal.cc][chromium-mime]. Firefox: [MP4Decoder.cpp][ff-mp4decoder].
- ExifTool: [home and licence][et-home], [QuickTime tags][et-qt], [GoPro tags][et-gopro], [DJI tags][et-dji], [Samsung tags][et-samsung], [H264 tags][et-h264], [application docs][et-pod], [QuickTimeStream.pl][et-stream-src], [WriteQuickTime.pl][et-writeqt].
- ffmpeg: [mebx patch, 2025-10-21][ffmpeg-mebx], [ticket #11223][ffmpeg-11223]. Parole: [issue #141][parole-mebx].
- GoPro: [gpmf-parser][gpmf], [samples][gpmf-samples], [HERO13 Black spec sheet][gopro-spec]. DJI: [Mini 4 Pro specs][dji-mini4].
- Sizes (secondary): [MacRumors][macrumors-size], GSMArena ([Galaxy S10][gsma-s10], [Galaxy S6][gsma-s6], [Pixel][gsma-pixel]).
- Browsers: [caniuse HEVC][caniuse-hevc] ([data][caniuse-hevc-data]), [caniuse H.264][caniuse-h264], [caniuse WebCodecs][caniuse-webcodecs], MDN ([HEVC][mdn-hevc], [audio codecs][mdn-audio-codecs], [containers][mdn-containers], [range requests][mdn-range], [canPlayType][mdn-canplaytype], [MediaError][mdn-mediaerror]), MDN browser data ([HTMLVideoElement][bcd-rvfc], [VideoDecoder][bcd-videodecoder]), [Chromium HEVC guide][hevc-guide], [HTML standard: canvas][html-canvas].
- Libraries: [AtomicParsley][atomicparsley], [@xoi/gps-metadata-remover][xoi], [mediabunny][mediabunny] ([conversion][mb-conv], [output formats][mb-out]), [MPL-2.0][mpl], [mp4box.js][mp4boxjs], [php-image][php-image], [FSF licence list][fsf-apache]. Box registry: [MP4RA][mp4ra].
