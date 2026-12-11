# Uploaded videos: removing location data, playback, size limits and serving from a home server

Research for [#24](https://github.com/bennyp3333/creel/issues/24). It feeds the grilling [Videos: what happens to a video when it's uploaded, and how is it shown?](https://github.com/bennyp3333/creel/issues/25) and the install-script grilling ([#21](https://github.com/bennyp3333/creel/issues/21)). Researched 2026-12-11 against WordPress 7.2.0 and the getID3 1.9.28 it bundles (core links pinned to the `7.2.0` tag), ffmpeg 7.1 (the version in Debian 13, source pinned to the `release/7.1` branch), Apple's QuickTime File Format and support docs, Android's API docs and AOSP source, WebKit source, MDN and caniuse (browser data as of 2026-12-07), the nginx and PHP manuals, and Debian 13 packaging. No sample videos were downloaded or run; claims that need a real phone clip are listed under Open questions.

This is research, not a decision. A later grilling ticket decides with the owner.

## Answer

**Bottom line.** Uploaded phone videos are workable in the first release, but creel must never store a video exactly as the phone made it. Phone videos carry the GPS position in the file. Many are in a format (HEVC) that some browsers can't play, and they are big: a 2-minute clip is roughly 120–750 MB, depending on the phone's settings. The recommended model:

1. **Upload in chunks** (pieces of a few MB) from creel's own uploader, into a private temporary folder that has no public URL. No PHP or nginx limit then has to be bigger than one chunk, and uploads still work behind Cloudflare's 100 MB request cap and on shared hosting.
2. **Read first, then strip.** Read the capture time and GPS with getID3 (the library WordPress already uses for video), then remove all metadata before the file enters the Media Library.
3. **With ffmpeg** (the owner's server): rewrap the file as MP4 without re-encoding it, which takes seconds and loses no quality. This drops all metadata and any extra tracks, and moves the index to the front so playback starts quickly. If the video isn't already H.264 at 1080p or less, a **background job** then makes a web version (H.264/AAC MP4, at most 1080p and about 6 Mbit/s) and a poster image.
4. **Without ffmpeg** (shared hosting): blank the metadata boxes in place with a small PHP routine. It renames each metadata box to `free` and zeroes its contents, so no other byte in the file moves. Files it can't vouch for are refused. H.264 clips play everywhere. HEVC clips are kept, with a warning that some browsers can't play them. The poster is captured in the owner's browser at upload.
5. **Serve the file as a plain static file** from nginx, which handles the byte-range requests that video seeking needs out of the box. Use `preload="none"` plus a poster, so pages with several videos don't pull megabytes until someone presses play.

**What creel does to a video on upload**

| Step | With ffmpeg (owner's server) | Without ffmpeg (shared hosting) |
|---|---|---|
| Receive | Chunked upload into a private temp folder (`WP_TEMP_DIR`). Videos uploaded through WordPress's own screens are caught in the `wp_handle_upload_prefilter` hook, while still in PHP's temp folder. | Same |
| Read time and GPS | getID3 on the untouched file. Apple's `creationdate` key gives local time with a UTC offset. Android gives only a UTC time in the `mvhd` header. GPS comes from Apple's `location.ISO6709` key or the `©xyz` box (section 1). | Same |
| Remove location | `ffmpeg -map 0:v:0 -map 0:a:0? -c copy -map_metadata -1 -map_chapters -1 -movflags +faststart` into a new `.mp4` (section 2.1) | Rename `udta`, `meta` and XMP `uuid` boxes to `free` and zero their bytes, in place. Refuse fragmented files and files with extra (non-audio, non-video) tracks (section 2.2). |
| Check | Scan the result: no location boxes or keys, and no text shaped like an ISO 6709 position. Refuse the file if anything is found. | Same |
| Store | `media_handle_sideload()` into the catch or session, as an `.mp4` | Same. An iPhone `.mov` stays `.mov`, unless the rename test passes (Open question 4). |
| Make it playable | If not H.264, 8-bit, standard range (SDR), ≤1080p and ≤ about 8 Mbit/s: a background job (WP-Cron, run by the install script's systemd timer through WP-CLI) transcodes to H.264/AAC, at most 1080p, about 6 Mbit/s, tone-mapping HDR to SDR. The web version then replaces the file. | Accept as is. HEVC gets an admin warning: "some browsers, including Edge on Windows without a paid extension, can't play this clip". |
| Poster | ffmpeg grabs a frame (`-ss 1 -frames:v 1`), saved as an image attachment and set as the video attachment's featured image, the way core already handles embedded cover art | The uploader draws a frame to a canvas in the browser and uploads it as JPEG. Where the browser can't decode the clip, there's no poster. |

**What the install script adds** (Debian 13 or Raspberry Pi OS trixie; details in section 4.6):

- `apt install --no-install-recommends ffmpeg` (Debian 13 has 7.1.5, built with libx264 and the zimg library that ffmpeg's tone-mapping filters use).
- PHP-FPM settings in a `conf.d` file: `upload_max_filesize = 128M`, `post_max_size = 128M`, `memory_limit = 256M`, and `upload_tmp_dir` set to a folder on disk. Debian 13 keeps `/tmp` in RAM.
- `define( 'WP_TEMP_DIR', … )` in `wp-config.php`, pointing at the same disk folder, outside the web root.
- nginx `client_max_body_size 128m;` (the default, 1 MB, rejects even a chunk). Range requests, the MP4 MIME type and `sendfile` already work in Debian's nginx.
- The systemd timer from the install-script research, running `wp cron event run --due-now`, so transcodes run in PHP's command-line mode, which has no time limit, and never inside a web request.

**Phone settings that help** (optional, and essential on hosts without ffmpeg): on iPhone, turn off **Settings → Camera → Record Video → HDR Video**. "Formats → Most Compatible" makes the camera record H.264, but iPhone uploads through Safari most likely arrive as H.264 anyway (section 1.4). On Android, leave any "HEVC" or "high efficiency" and "HDR10+" camera options off. Every Android phone must be able to record H.264.

The rest of this file gives the evidence.

---

## Words used here

- **Container**: the file wrapper (`.mov`, `.mp4`). It holds the tracks plus an index and metadata, arranged as nested "boxes" (Apple calls them "atoms"). Each box starts with its size and a four-letter type.
- **Codec**: how the pictures inside are compressed. **H.264** (also called AVC) plays everywhere. **HEVC** (H.265) makes files about half the size at the same quality, but doesn't play everywhere.
- **Stream copy (remux)**: copying the compressed video and audio into a new container without decoding them. It's fast and lossless.
- **Transcode**: decoding and re-encoding. It's slow, costs CPU and loses a little quality, but it can change the codec, size and bitrate.
- **Byte-range request**: the browser asks the server for one slice of a file ("bytes 5,000,000 to 6,000,000"). Seeking in a video depends on it.
- **Poster**: the still image shown before a video plays.

## 1. Where phone videos keep location and time

### 1.1 iPhone (`.mov`, HEVC or H.264)

- **Metadata box.** Apple's QuickTime format stores metadata as key–value pairs in a `meta` box. That box holds a handler (`hdlr`, type `mdta`), a key list (`keys`) and a value list (`ilst`). It "can be stored within a movie atom (`'moov'`), a track atom (`'trak'`) or a media atom (`'mdia'`)" ([Apple: Metadata atoms and types][apple-qt-meta]). Each value in `ilst` is labelled with the 1-based index of its key in `keys` ([Apple: Metadata item atom][apple-qt-item]).
- **Location.** `com.apple.quicktime.location.ISO6709` holds a "geographic point location by coordinates as defined in ISO 6709:2008", in the form `±DD.DDDD±DDD.DDDD±AAA.AAA/` (latitude, longitude, optional altitude). Auxiliary keys exist for a place name, body, note, role and date: `location.name`, `location.body`, `location.note`, `location.role` and `location.date` ([Apple: QuickTime metadata keys][apple-qt-keys]).
- **Time.** `com.apple.quicktime.creationdate` holds "the date the movie file content was created" as a text string ([Apple: QuickTime metadata keys][apple-qt-keys]). The iPhone example in getID3's source has the form `YYYY-MM-DDThh:mm:ss+hhmm`, a local time with its UTC offset ([getID3 source][src-getid3-data]). That is exactly what creel needs, since catch times are local time at the water.
- **Device.** The same list carries `make`, `model` and `software` ([Apple: QuickTime metadata keys][apple-qt-keys]). These aren't location, but they don't need to be public either.
- **Header time.** The movie header (`mvhd`) has creation and modification times, which should be set "with coordinated universal time (UTC)". Older files often used local time instead ([Apple: Movie header atom][apple-qt-mvhd]).

### 1.2 Android (`.mp4`)

- **Location.** `MediaRecorder.setLocation()` stores "the geodata (latitude and longitude) in the output file… in udta box if the output format is… MPEG_4… according to ISO-6709 standard" ([MediaRecorder][android-mediarecorder]). `MediaMuxer.setLocation()` says the same for apps that write MP4s themselves ([MediaMuxer][android-mediamuxer]).
- **What the writer actually produces.** Android's MP4 writer puts a `udta` box in `moov` only when a location was set. Inside it is a single `©xyz` box with the ISO 6709 text ([MPEG4Writer.cpp, moov][aosp-mp4w-moov], [`©xyz`][aosp-mp4w-xyz]). The position is stored as whole numbers of 1/10,000 of a degree, about 11 m ([setGeoData][aosp-mp4w-geo]).
- **Time.** The `mvhd` creation time is the system clock (`time(NULL)`, UTC) at the moment the header is written ([MPEG4Writer.cpp, mvhd][aosp-mp4w-mvhd]). The header is written when the file is finished, so this is reasoning, not a quote: it's probably the time recording *stopped*, and it has no time-zone offset.
- **Device.** A `meta` box with keys such as `com.android.manufacturer`, `com.android.model` and `com.android.capture.fps` ([MPEG4Writer.cpp, keys][aosp-mp4w-keys]).

### 1.3 Other places a position can hide

- **3GPP `loci`** ("media location information"), a registered box in `udta` ([MP4RA box list][mp4ra-boxes]). Note that ffmpeg itself writes a `loci` box when it makes an MP4 from a file that had a location (section 2.1).
- **XMP**: Adobe's metadata as XML, in a `uuid` box or a QuickTime `XMP_` box. Editing apps may add GPS here.
- **Vendor boxes.** Android's own location-redaction code, which zeroes positions when an app without the location permission reads a file, lists exactly these: `loci`, `©xyz`, `gps `, `gps0` and the XMP `uuid` box ([RedactionUtils.java][aosp-redact], [IsoInterface.java][aosp-iso]). `gps ` and `gps0` are dashcam formats that getID3 also parses ([getID3 source][src-getid3-xyz]).
- **Timed metadata tracks.** These are extra tracks whose samples are data rather than pictures. ExifTool documents Apple's `mebx` tracks as carrying QuickTime Keys, so in principle any key, and Google's `camm` camera-motion tracks as having GPS fields ([ExifTool QuickTime tags][exiftool-qt]). Whether ordinary iPhone or Android clips put a position in such a track is **unverified** (Open question 2). The safe rule is to keep only the main video and audio tracks.
- **Not location, but kept public by decision:** the time of day ([#12](https://github.com/bennyp3333/creel/issues/12), "Time of day stays public").

### 1.4 What happens on the way from the phone to the server

- **iPhone (every browser on iOS uses WebKit).** When Safari's photo picker supplies a file, WebKit asks for the "most compatible" representation by default ([WebKit source][webkit-mode], [Apple: compatible mode][apple-phpicker-compatible]). If it gets the original instead, WebKit transcodes videos itself with `AVAssetExportPresetHighestQuality` into a QuickTime `.mov` ([WebKit source][webkit-export]), and that preset "compresses video in H.264 format and audio in AAC format" ([Apple: export preset][apple-export-highest]). Apple's own support page agrees that media shared by other routes "might automatically be shared in a more compatible format, such as JPEG or H.264" ([Apple: HEIF and HEVC][apple-heif-hevc]). So iPhone uploads most likely arrive as **H.264 in a `.mov`**, whatever the camera setting. Whether the location survives that conversion isn't documented (Open question 1).
- **Android.** Android redacts video positions (`©xyz`, `loci`, XMP) for apps that read media without the `ACCESS_MEDIA_LOCATION` permission ([RedactionUtils.java][aosp-redact]). The phone-logging research found that Chrome's manifest doesn't request it. A Chrome upload may therefore arrive with the position already zeroed. That's untested (Open question 1).
- **Consequence for creel.** Stripping on the server stays mandatory, because files also arrive from computers and other apps. But the GPS auto-fill from a video may often find nothing. Positions should keep coming from the phone's location when the catch is logged, as the phone-logging research recommends for photos.

### 1.5 Reading time and GPS first (getID3, bundled with WordPress)

- WordPress reads video metadata with `wp_read_video_metadata()`, which runs getID3. It stores length, size, dimensions, codec and `created_timestamp`, but **not GPS** ([source][src-read-video-meta]). `created_timestamp` comes from the `mvhd` time for QuickTime and MP4 files, so it's UTC ([source][src-creation-ts]). The function passes getID3's full raw output to the `wp_read_video_metadata` filter, so a plugin can read more from it (same source).
- **getID3 already parses positions.** `©xyz` becomes `comments.gps_latitude`/`gps_longitude`/`gps_altitude` ([source][src-getid3-xyz]). Apple's `location.ISO6709` key is parsed into the same fields, including the degree-minute-second variants of ISO 6709 ([source][src-getid3-iso6709]). Apple keys lose their `com.apple.quicktime.` prefix, so the local time is in `comments.creationdate` ([source][src-getid3-data]).
- **Caveat.** getID3 pairs Apple values with keys by counting them in order (`metaDATAkey++`) ([source][src-getid3-data], [keys][src-getid3-keys]). Apple's spec instead labels each value with its key's index ([Apple][apple-qt-item]). On normal iPhone files the two agree. creel should still check that the values look right, for example that the position parses as ISO 6709 and the date parses as a date. Alternatively, creel can read the keys with its own box walker, which it needs anyway for the PHP stripping path.
- **When to read.** On the untouched file, before stripping. Running getID3 directly (`new getID3()`, `analyze()`) on the temp file needs no WordPress attachment.

## 2. Removing it

### 2.1 With ffmpeg: stream copy into a clean MP4

```sh
ffmpeg -nostdin -hide_banner -f mov -i INPUT \
  -map 0:v:0 -map 0:a:0? -c copy \
  -map_metadata -1 -map_chapters -1 \
  -fflags +bitexact -movflags +faststart \
  OUTPUT.mp4
```

What each part does, and why:

- **`-c copy`**: streamcopy copies packets "without decoding, filtering, or encoding them". It's "useful for… modifying container-level metadata" ([ffmpeg: Streamcopy][ffmpeg-streamcopy]). No quality is lost, and it's limited by disk speed, not CPU.
- **`-map_metadata -1`**: by default, "global metadata is copied from the first input file, per-stream and per-chapter metadata is copied along with streams/chapters"; "a negative file index can be used to create a dummy mapping that just disables automatic copying" ([ffmpeg: Main options][ffmpeg-main]). In ffmpeg 7.1's code, a `-1` with no specifier turns off all three default copies: global, per-stream and per-chapter ([source][ffmpeg-src-mapmeta]).
- **Why it matters.** ffmpeg reads `©xyz` as a metadata entry called `location` ([mov.c][ffmpeg-src-movxyz]). When it writes an MP4, it turns a `location` entry back into a 3GPP `loci` box ([movenc.c][ffmpeg-src-loci]). **A remux or transcode without `-map_metadata -1` therefore carries the position into the new file.**
- **`-map 0:v:0 -map 0:a:0?`**: keep only the first video track and the first audio track, if there is one. The trailing `?` makes the map optional "if the map matches no streams" ([ffmpeg: Advanced options][ffmpeg-advanced]). Data tracks are never picked automatically anyway ([ffmpeg: Automatic stream selection][ffmpeg-autoselect]). Naming the tracks makes it explicit that timed metadata tracks are dropped.
- **`-movflags +faststart`**: moves the index (`moov`) to the start of the file, "for better playback". Normally it is written at the end ([ffmpeg: mov/mp4 muxer][ffmpeg-mov-muxer]). With the index at the front, a browser can start playing before it has fetched the end of the file.
- **`-f mov`** forces the QuickTime/MP4 reader ([ffmpeg: Main options][ffmpeg-main]). ffmpeg then won't treat a disguised file as a playlist or another format that can read other files or URLs. **`-fflags +bitexact`** stops ffmpeg writing its own version string ([ffmpeg: Format options][ffmpeg-format-opts]). **`-nostdin`** is for running in the background ([ffmpeg: stdin option][ffmpeg-main]).
- **Rotation.** Portrait phone clips are stored sideways, with a rotation matrix in the track header (`tkhd`). ffmpeg 7.1 doesn't treat that matrix as metadata, so `-map_metadata -1` doesn't touch it:
  - the MP4 reader turns it into a "display matrix" attached to the stream ([mov.c][ffmpeg-src-movmatrix]);
  - stream copy copies all such attached data to the output ([ffmpeg_mux_init.c][ffmpeg-src-sidedata]);
  - the MP4 writer puts it back into the track header ([movenc.c][ffmpeg-src-tkhd]).

  Portrait clips should therefore stay upright. Still, check one real clip (Open question 3).
- **Running ffmpeg from PHP.** `proc_open()` accepts the command as an array, in which case "the process will be opened directly (without going through a shell)" and PHP escapes the arguments ([PHP manual][php-proc-open]). There's no shell-quoting to get wrong. Wrap the command in `nice`, so the website stays responsive.

### 2.2 Without ffmpeg: blank the metadata boxes in place, in PHP

The idea: change nothing a player needs, and turn every metadata box into empty padding.

- **Why it's safe for playback.** `free` and `skip` boxes "designate unused space"; "when reading a QuickTime movie, your application may safely skip these atoms" ([Apple: Free space atom][apple-qt-free]). Apple even describes using free space "to zero out bytes within a metadata atom after editing and removing elements from it" ([Apple: Metadata atoms and types][apple-qt-meta]). MP4 defines the same `free` and `skip` boxes ([MP4RA][mp4ra-boxes]). QuickTime readers must also ignore unknown boxes: "unknown atom types should be ignored" ([Apple: QuickTime movie files][apple-qt-movie-files]).
- **Why nothing else moves.** The box keeps its size, and only its four-letter type and its contents change. The sample tables, which point at exact byte positions in the media data, stay correct. No offsets need rewriting, unlike the much harder job of deleting a box. Android's redactor works the same way: it overwrites the type and contents of the boxes and leaves their sizes ([RedactionUtils.java][aosp-redact]).
- **The routine.** It walks the box tree with `fopen`/`fseek`/`fread`, then writes `free` plus zeros over:
  - every `udta`, `meta` and `uuid` box inside `moov`, `trak` and `mdia` (the three places Apple allows metadata, [Apple][apple-qt-meta], [user data][apple-qt-udta]);
  - every top-level box other than `ftyp`, `moov`, `mdat`, `free`, `skip` and `wide`. That covers a top-level XMP `uuid` or `meta`, and vendor trailers.
- **Keep** `mvhd`, `trak`/`tkhd` (which holds the rotation), `edts`, `mdia`/`mdhd`/`hdlr`/`minf` and `mdat`. Only the `moov` region (usually well under 1 MB) is read and written, so it takes milliseconds even for a large file.
- **Refuse what it can't vouch for:**
  - **Fragmented MP4s** (`moof` boxes): their layout differs.
  - **Files with a track that is neither video nor audio** (a timed metadata track): its samples sit in the media data, and blanking the track's description would leave the samples behind. Zeroing them through the sample tables is possible, but it's more code than release 1 needs.

  The message can say "this clip needs ffmpeg on the server; re-export it from the phone as a normal video".
- **Gotcha when reading.** A `meta` box is laid out differently in QuickTime files than in ISO MP4 files: the MP4 form has 4 extra version/flags bytes. Android's parser checks which one it has before reading the children ([IsoInterface.java][aosp-iso-meta]). Blanking the whole box avoids the problem. Reading keys from it doesn't.
- **What it can't do:** change the codec, size or bitrate, or move the index to the front. `.mov` stays `.mov`.

### 2.3 Where in WordPress's upload flow to do it

- **WordPress's own uploaders** (Media Library, block editor) call `wp_handle_upload_prefilter` with the `$_FILES` entry while the file is still in PHP's temp folder ([file.php][src-prefilter]). The file is moved into the public uploads folder only later ([file.php][src-move-upload]). creel can strip there, for every video upload on the site (the same rule as photos in [#12](https://github.com/bennyp3333/creel/issues/12) point 8). With ffmpeg, it rewrites the temp file in place. `wp_handle_sideload_prefilter` covers sideloads.
- **creel's own uploader**: assemble the chunks in `get_temp_dir()` and strip them there. Then create the attachment with `media_handle_sideload()` ([media.php][src-media-sideload]). That runs `wp_read_video_metadata()` on the clean file, so WordPress still stores length, size and dimensions.
- **Renaming `.mov` to `.mp4` passes WordPress's checks.** For video, only the major type ("video") has to match the real content: "some media files are commonly named with the wrong extension (.mov instead of .mp4)" ([functions.php][src-mime-leeway]).
- **Don't upload large files as a raw REST body.** `POST /wp/v2/media` with a raw body hands the whole body to PHP as one string before writing it to disk ([REST attachments controller][src-rest-raw-body]). Multipart uploads go to a temp file instead.

## 3. Playback

### 3.1 Which browsers play HEVC and H.264 in `<video>`

| Browser | HEVC (H.265) | H.264 |
|---|---|---|
| Safari, macOS | Yes, all devices (macOS High Sierra or later) | Yes |
| Safari, iOS and iPadOS (every iOS browser uses WebKit) | Yes | Yes |
| Chrome, macOS (Big Sur+) and Android (5.0+) | Yes, all devices | Yes |
| Chrome, Windows, Linux and ChromeOS | Only with hardware decoding | Yes |
| Edge, Windows | Only with hardware decoding **and** the "HEVC Video Extensions" from the Microsoft Store | Yes |
| Firefox | Partial, from 137: hardware, "software fallback in some cases". On Windows, software decoding needs a paid extension. On Android, hardware only. | Yes |
| Samsung Internet | Yes | Yes |

Sources: [caniuse HEVC][caniuse-hevc] (data pinned in [caniuse data][caniuse-hevc-data]), [MDN video codecs][mdn-codecs-hevc] and [caniuse H.264][caniuse-mpeg4].

- **Takeaway.** HEVC plays for most visitors, but not all. The gaps are Edge on Windows without the paid extension, older PCs without hardware decoding, and some Linux and Firefox setups. MDN's web recommendation is "an MP4 container and the AVC (H.264) video codec, ideally with AAC… a broadly-supported combination—by every major browser" ([MDN][mdn-codecs-web]). So creel's web version should be **H.264/AAC in MP4**.
- **10-bit.** H.264's 10-bit "High 10" profile exists ([MDN][mdn-codecs-avc]), but browsers' hardware decoders target ordinary 8-bit 4:2:0 H.264. The web version should be 8-bit `yuv420p`. That's reasoning based on the profile list; check it in browsers.

### 3.2 `.mov` versus `.mp4`

- MDN: QuickTime "is, for all intents and purposes, primarily available on Apple devices… Apple itself generally now uses MP4 for video". It lists Firefox as not supporting H.264 in a QuickTime container ([MDN containers][mdn-containers-qt]).
- WordPress's `[video]` shortcode only accepts `mp4`, `m4v`, `webm`, `ogv` and `flv` ([source][src-video-ext]). A `.mov` source is printed as a plain link ([source][src-video-sc-mov]).
- **So the ffmpeg path always writes `.mp4`.** The PHP path can't convert. Whether simply renaming an iPhone H.264 `.mov` to `.mp4` makes Firefox play it is Open question 4.

### 3.3 HDR

- Recent iPhones "can record video in Dolby Vision HDR" when **Settings → Camera → Record Video → HDR Video** is on ([Apple: Edit HDR video][apple-hdr-edit], [iPhone User Guide][apple-iphone-video]). Android 13 and later can also capture HDR video. Android's photo picker even offers to transcode HDR to SDR for apps that can't handle it ([Android photo picker][android-photopicker]).
- An HDR clip transcoded to ordinary H.264 needs tone mapping, or it looks washed out. ffmpeg documents the filter chain: `zscale=transfer=linear,tonemap=clip,zscale=transfer=bt709,format=yuv420p` ([ffmpeg tonemap][ffmpeg-tonemap]). Debian's ffmpeg is built with `--enable-libzimg`, which `zscale` needs ([Debian ffmpeg rules][debian-ffmpeg-rules]). Tone-mapping is the slowest part of a transcode on a Pi. Turning HDR off on the phone avoids it.

### 3.4 Can the phone record or share H.264?

- **iPhone:** **Settings → Camera → Formats → Most Compatible**: "All new photos and videos will now use JPEG or H.264 format" ([Apple: HEIF and HEVC][apple-heif-hevc]). This also turns photos into JPEG. Through a browser, uploads most likely arrive as H.264 anyway (section 1.4), so this setting matters mostly for files copied off the phone by USB, AirDrop or a computer.
- **Android:** handheld devices "MUST support" H.264 AVC encoding. HEVC is required only for decoding ([Android 16 CDD][android-cdd]), so recording HEVC is a per-phone option.

### 3.5 What transcoding costs on a Pi 4, a Pi 5 and an LXC

- **Pi 4 (BCM2711):** hardware "H.264 (1080p60 decode, 1080p30 encode)" and "H.265 (4Kp60 decode)" ([Raspberry Pi processors][rpi-processors]).
- **Pi 5 (BCM2712):** "4Kp60 HEVC hardware decode"; "other CODECs run in software". H.264 1080p30 encoding from the camera takes "~30–40% CPU" ([Raspberry Pi processors][rpi-processors]). Software encoding "will still easily achieve 1080p30" ([Raspberry Pi camera software][rpi-camera]). The CPU is "2–3× the speed of the previous generation" ([Raspberry Pi 5][rpi5]).
- **Which ffmpeg.** Debian 13 has ffmpeg 7.1.5 with `libx264` ([Debian sources][debian-ffmpeg-versions], [rules][debian-ffmpeg-rules]). Raspberry Pi OS trixie ships Raspberry Pi's own rebuild, `8:7.1.6-0+deb13u1+rpt1`, whose higher epoch makes it replace Debian's ([Raspberry Pi archive][rpi-archive]). The same command lines work on both.
- **Estimate (reasoning, not measured).**
  - **Pi 5:** encoding a 2-minute 1080p30 clip with x264's faster presets is probably 1–3 minutes, since a Pi 5 encodes 1080p30 in real time with CPU to spare.
  - **Pi 4:** about 2–3 times that, in software. Its hardware H.264 encoder is faster but lower quality.
  - **Extra costs:** decoding a 10-bit HDR HEVC source in software and tone-mapping it can double these times. A 4K source has four times the pixels to decode and scale.
  - **x86 LXC:** a small LXC with 2 modern x86 cores should be at or faster than real time.
  - **All of these** need measuring with `ffmpeg -benchmark` on the owner's hardware (Open question 5). A queued background job makes the exact time matter little.
- **Keep it in the background.** A web request through nginx gives up after 60 seconds without a response from PHP (`fastcgi_read_timeout`, [nginx][nginx-fastcgi-read]). WP-CLI runs PHP from the command line, where `max_execution_time` defaults to 0 ([PHP manual][php-max-exec]). `wp cron event run --due-now` runs whatever WP-Cron jobs are due ([WP-CLI][wpcli-cron-run]), and the install script's systemd timer already calls it ([system task scheduler][wp-cron-system]). Shared hosts without ffmpeg don't need any of this.

### 3.6 Doing it in the browser instead (a later option)

WordPress 7.1 already converts animated GIFs to MP4 or WebM in the browser with "the native WebCodecs APIs and the mediabunny library". It also makes a first-frame poster, and both are uploaded as companion files. This runs only in Chromium 137+ ([7.1 dev note][wp-71-csmp]). WebCodecs itself is in Chrome, Edge, Firefox 130+ and Safari 26+, though not Firefox for Android ([caniuse][caniuse-webcodecs]). A browser-side H.264 conversion would bring transcoding to hosts without ffmpeg. But it puts a large JavaScript library and a long encode on the phone, and it isn't needed for the owner's server. It's not recommended for release 1.

## 4. Upload limits

### 4.1 How big is a 30-second to 2-minute clip?

Estimates from typical phone bitrates. Measure the owner's own clips before fixing limits (Open question 5).

| Recording | Approx. bitrate | 30 s | 2 min |
|---|---|---|---|
| 1080p 30 fps, HEVC | ~8 Mbit/s | ~30 MB | ~120 MB |
| 1080p 30 fps, H.264 | ~16 Mbit/s | ~60 MB | ~240 MB |
| 4K 30 fps, HEVC | ~25 Mbit/s | ~95 MB | ~375 MB |
| 4K 60 fps, HEVC | ~50 Mbit/s | ~190 MB | ~750 MB |
| creel web version, 1080p, ≤6 Mbit/s | ≤6 Mbit/s | ≤23 MB | ≤90 MB |
| creel web version, 720p, ≤3 Mbit/s | ≤3 Mbit/s | ≤11 MB | ≤45 MB |

### 4.2 The limits a clip runs into

| Layer | Setting | Default on Debian 13 | What happens when exceeded |
|---|---|---|---|
| nginx | `client_max_body_size` | 1 MB ([nginx][nginx-cmbs]) | `413 Request Entity Too Large`. "Browsers cannot correctly display this error" (same source), so creel's JavaScript must catch it and say so. |
| nginx | `client_body_timeout` | 60 s, "only for a period between two successive read operations, not for the transmission of the whole request body" ([nginx][nginx-cbt]) | 408. A slow upload is fine as long as data keeps flowing. |
| nginx → PHP | `fastcgi_request_buffering` | on: "the entire request body is read from the client before sending the request" to PHP ([nginx][nginx-fastcgi-buffering]) | The slow phone upload happens in nginx, which writes the body to `/var/lib/nginx/body` on disk ([Debian nginx build][debian-nginx-rules]). PHP's own input timers only see a fast local hand-over. |
| PHP | `upload_max_filesize` | 2M ([php.ini-production][php-ini-prod-upload], which Debian installs for FPM, [Debian rules][debian-php-rules]) | The file is rejected with error 1, and WordPress shows "The uploaded file exceeds the upload_max_filesize directive in php.ini" ([file.php][src-upload-errors]). |
| PHP | `post_max_size` | 8M ([php.ini-production][php-ini-prod-post]) | "The $_POST and $_FILES superglobals are empty" ([PHP manual][php-post-max]). WordPress then sees no file at all, a confusing failure. |
| PHP | `max_execution_time` | 30 s ([php.ini-production][php-ini-prod-exec]) | On Linux, it counts CPU time in PHP, not time spent waiting on system calls ([PHP manual][php-max-exec]). Waiting on an ffmpeg child process barely counts, but nginx's 60-second `fastcgi_read_timeout` still applies. |
| PHP | `max_input_time` | 60 s ([php.ini-production][php-ini-prod-input]) | Covers parsing the input "from the moment PHP is invoked" ([PHP manual][php-max-input]). With nginx buffering, that's the fast local hand-over, not the phone's upload. |
| PHP | `upload_tmp_dir` | Unset, so the system temp folder ([PHP manual][php-upload-tmp]) | On Debian 13, `/tmp` is a RAM disk by default, sized at "up to 50% of memory" ([Debian 13 release notes][debian-tmpfs]). A 300 MB upload then sits in RAM. On a 2 GB Pi, a few large uploads can fill it. |
| WordPress | `wp_max_upload_size()` | The smaller of `upload_max_filesize` and `post_max_size`, filterable with `upload_size_limit` ([source][src-max-upload]) | The Media Library uploader refuses larger files before sending ([plupload settings][src-plupload]). |
| Cloudflare (if the site sits behind a Cloudflare Tunnel or proxy) | Plan limit | 100 MB on Free and Pro ([Cloudflare][cloudflare-413]) | `413` for any single request over 100 MB, whatever the server allows. |

### 4.3 Chunked uploads

- **WordPress core doesn't chunk.**
  - The Media Library uploader (Plupload) is set up with only a `max_file_size` filter and no chunk size ([source][src-plupload]). Plupload's chunking is off by default ("0 (disabled)"), and turning it on needs server-side reassembly ([Plupload options][plupload-options]).
  - In WordPress 7.2, "Audio, video, PDF, SVG" still "upload through `async-upload.php` as before". The new client-side processing covers images only ([Media changes in 7.2][wp-72-media]).
- **Prior art.** The Big File Uploads plugin (100,000+ installs, updated 2026-12-07) adds "file chunking to avoid server timeout errors" to the core uploader. A user review quoted on its page credits it with getting past "the Cloudflare upload limit" ([Big File Uploads][bfu]).
- **For creel.** creel already plans its own drop-on-the-catch media box ([#14](https://github.com/bennyp3333/creel/issues/14)) and a phone PWA ([phone-logging research](https://github.com/bennyp3333/creel/blob/research/phone-logging/docs/research/phone-logging.md)). Both can send a file in pieces with `Blob.slice()` ([MDN][mdn-blob-slice]) to one creel REST route, using multipart chunks of, for example, `min(16 MB, 80% of wp_max_upload_size())`.
  - **The server side:** append each chunk to a file in `get_temp_dir()`, and on the last chunk run the pipeline in the Answer.
  - **What this gives:** it works with stock PHP settings on any host and through Cloudflare. A dropped connection only resends the current chunk.
  - **What it costs:** one JavaScript function, one REST route, and a daily clean-up of abandoned partial files.

### 4.4 Temporary files

- WordPress's temp folder is `WP_TEMP_DIR` if defined. Otherwise it's PHP's system temp folder, `upload_tmp_dir`, or `wp-content` ([get_temp_dir][src-temp-dir]).
- On the owner's server, both `WP_TEMP_DIR` and `upload_tmp_dir` should point at one folder **on disk, outside the web root**, owned by the site user. It stays private, survives a reboot mid-upload and doesn't eat RAM.
- On other hosts, `get_temp_dir()` is normally outside the web root already.

### 4.5 What creel shows the owner

- **Before sending:** compare the file size with creel's own cap (a grilling decision, Open question 9) and refuse with a plain message.
- **During the upload:** progress per chunk.
- **After the upload, with ffmpeg:** the clip appears straight away in its stripped form, marked "making web version…". Then the web version and the poster replace it.
- **Health check:** report whether video processing is "full (ffmpeg found)" or "basic (no ffmpeg)" in Site Health. Plugins add their own checks with the `site_status_tests` filter ([source][src-site-health-filter]). Core already checks that `post_max_size` isn't smaller than `upload_max_filesize` ([source][src-site-health-uploads]).
- **ffmpeg detection:** `function_exists( 'proc_open' )` (as of PHP 8, a disabled function is removed entirely, [PHP manual][php-disable-functions]), then run `ffmpeg -version` and check that `libx264` is listed.

### 4.6 What the install script should set

```ini
; /etc/php/8.4/fpm/conf.d/99-creel.ini
upload_max_filesize = 128M   ; creel's chunks are far smaller. This lets core's own uploader take short clips in posts.
post_max_size = 128M
memory_limit = 256M          ; WordPress hosting handbook's recommendation (install-script research)
upload_tmp_dir = /var/lib/creel/tmp   ; on disk: Debian 13's /tmp is in RAM
```

```php
// wp-config.php (set with `wp config set WP_TEMP_DIR /var/lib/creel/tmp`)
define( 'WP_TEMP_DIR', '/var/lib/creel/tmp' );
```

```nginx
# in creel's server block
client_max_body_size 128m;   # at least post_max_size; the default 1m rejects even a chunk
```

- **Packages:** `apt install --no-install-recommends ffmpeg`. How much disk the dependencies take on a minimal LXC is Open question 10.
- **Already right in Debian's nginx:**
  - `sendfile on` ([Debian nginx.conf][debian-nginx-conf]);
  - `video/mp4` for `.mp4` ([Debian mime.types][debian-nginx-mime]);
  - byte ranges, which are unlimited by default ([nginx `max_ranges`][nginx-max-ranges]).

  No `mp4` streaming module is needed.
- **Background jobs:** the systemd timer that runs `wp cron event run --due-now` every minute (from the install-script research). Run ffmpeg with `nice` and a thread limit, so a transcode doesn't starve the site.
- **The folder `/var/lib/creel/tmp`** is created by the script, owned by the site user, mode 700. The path is an example. The install-script grilling picks the real layout.

## 5. Serving

### 5.1 Byte ranges and nginx

- Safari's media guide: "HTTP servers hosting media files for iOS must support byte-range requests, which iOS uses to perform random access in media playback" ([Apple Safari guide][apple-safari-byterange]).
- nginx serves files in `wp-content/uploads` directly, without PHP. Byte ranges are on by default: "By default, the number of ranges is not limited. The zero value disables the byte-range support completely" ([nginx][nginx-max-ranges]). Nothing to configure.
- With `faststart` (section 2.1), the browser reads the index at the start of the file and then asks only for the ranges it plays.

### 5.2 Poster frames

- **On the server, with ffmpeg:** `ffmpeg -nostdin -ss 1 -f mov -i INPUT -frames:v 1 POSTER.jpg`. As an input option, `-ss` seeks "to the closest seek point before position" ([ffmpeg: Main options][ffmpeg-main]). Store the frame as an image attachment, and set it as the video attachment's featured image. Core does exactly this for cover art embedded in audio and video files, when `attachment:video` supports `thumbnail` ([image.php][src-gen-meta-video], [cover image][src-gen-meta-cover]). creel turns that support on with `add_post_type_support( 'attachment:video', 'thumbnail' )`.
- **In the browser, at upload:** load the chosen file into a hidden `<video>`, seek to about 1 s, and draw it onto a `<canvas>`. For a video, "the frame at the current playback position… must be used as the source image" ([HTML spec][html-drawimage]). Then save it as JPEG with `toBlob()`. The file holds only "the bitmap's pixel data" ([HTML spec][html-serialise]), so it carries no GPS. This only works when the owner's browser can decode the clip. Upload clips from an iPhone or Android phone decode fine there, since the phone recorded them.
- **Prior art:** Videopack makes thumbnails "if your video can be played natively in your browser, or if you have FFMPEG installed on your server" ([Videopack][videopack]). WordPress 7.1 sideloads a first-frame poster for GIF-to-video conversions ([7.1 dev note][wp-71-csmp]).
- **If a video is first in a catch's media list** (the catch's cover), its poster is what themes and link previews can use. That's for grilling [#25](https://github.com/bennyp3333/creel/issues/25).

### 5.3 What a home upload speed means for visitors

- A viewer needs about the clip's bitrate while watching, and every simultaneous viewer shares the home connection's **upload** speed. For reference, the FCC's fixed-broadband benchmark is 100 Mbit/s down and **20 Mbit/s up** ([FCC 24-27][fcc-706]). Fibre is often symmetrical.
- The table below assumes 80% of the upload speed is usable. That's reasoning, not measurement.

| Home upload speed | Phone H.264 original (~16 Mbit/s) | HEVC original (~8 Mbit/s) | Web 1080p (≤6 Mbit/s) | Web 720p (≤3 Mbit/s) |
|---|---|---|---|---|
| 10 Mbit/s | 0 (stutters) | 1 | 1 | 2 |
| 20 Mbit/s | 1, no headroom | 2 | 2 | 5 |
| 50 Mbit/s | 2 | 5 | 6 | 13 |
| 100 Mbit/s | 5 | 10 | 13 | 26 |

- **So cap the bitrate** where ffmpeg allows it. Apple's streaming guidelines use 6,000 and 7,800 kbit/s for H.264 at 1920×1080, and 3,000 and 4,500 kbit/s at 1280×720 ([Apple HLS authoring spec][apple-hls]). A web version at "1080p, about 6 Mbit/s" (setting: "720p, about 3 Mbit/s" for slow uplinks) looks good and stays a quarter to a third of the original's size.
- **Starting command** for the background job, to tune on real clips:

  ```sh
  nice -n 10 ffmpeg -nostdin -hide_banner -f mov -i INPUT \
    -map 0:v:0 -map 0:a:0? \
    -vf "scale='min(1920,iw)':'min(1920,ih)':force_original_aspect_ratio=decrease:force_divisible_by=2,format=yuv420p" \
    -c:v libx264 -preset veryfast -crf 23 -maxrate 6M -bufsize 12M \
    -c:a aac -b:a 128k \
    -map_metadata -1 -map_chapters -1 -fflags +bitexact -movflags +faststart \
    -threads 2 OUTPUT.mp4
  ```

  - The `scale` expression fits the clip inside 1920×1920 without enlarging it, so portrait clips stay portrait ([ffmpeg scale][ffmpeg-scale]).
  - `-crf` sets "the quality for constant quality mode". `-preset` trades speed for compression ([ffmpeg libx264][ffmpeg-libx264]).
  - HDR sources also need the tone-mapping chain from section 3.3.
- **Markup:** the core Video block writes `<video controls>` with `preload="metadata"` by default, and supports `poster` and `playsinline` ([block.json][src-video-block]). On creel's pages, use `preload="none"` plus the poster. With `none`, "the video should not be preloaded" ([MDN][mdn-video]), so a session page with six clips sends six small JPEGs, not six video headers.
- **Mobile visitors** pay for data. A 2-minute web version is 45–90 MB, against 240 MB or more for the original.

## 6. Prior art

- **WordPress core:**
  - **Media Library:** `wp_read_video_metadata()` reads facts through getID3. Core doesn't strip anything, transcode or make a poster, except from embedded cover art ([media.php][src-read-video-meta], [image.php][src-gen-meta-video]).
  - **Video block:** a plain `<video>` with optional `poster` ([block.json][src-video-block]).
  - **`[video]` shortcode:** uses MediaElement.js and an extension allow-list without `.mov` ([source][src-video-ext]).
  - **Client-side media processing:** 7.1 and 7.2 moved image processing into Chromium browsers, and 7.1 converts animated GIFs to MP4 with WebCodecs. Uploaded videos are untouched ([7.1][wp-71-csmp], [7.2][wp-72-media]).
- **Videopack** (formerly Video Embed & Thumbnail Generator, 10,000+ installs, 4.10.7 updated 2026-10-12):
  - **What it does:** FFMPEG is optional. "If FFMPEG is installed on your server, Videopack can encode the videos automatically" into H.264, using a queue kept in a WordPress option. It offers an opt-in `faststart` setting, and falls back to browser thumbnails without ffmpeg ([plugin page][videopack], [source][videopack-src]).
  - **The lesson:** its ffmpeg code has no `-map_metadata` option ([source][videopack-src]), so ffmpeg's default applies: input metadata is copied, and a `©xyz` position becomes a `loci` box in the MP4 (section 2.1). A plugin that transcodes doesn't strip location unless it asks for it.
- **Big File Uploads:** chunking inside the core uploader, to get past host and Cloudflare limits ([plugin page][bfu]).
- **Android's MediaProvider:** the platform's own answer to "hide the position in a video". It zeroes the `©xyz`, `loci`, `gps `, `gps0` and XMP boxes in place, without rewriting the file ([RedactionUtils.java][aosp-redact]). It's the model for creel's PHP path, which extends it to Apple's `meta` keys. Android's list leaves those out, because they live in `ilst` items that are labelled by index.

## Open questions

These are for the grilling ([#25](https://github.com/bennyp3333/creel/issues/25)), the install-script grilling ([#21](https://github.com/bennyp3333/creel/issues/21)), or a quick test on the owner's own clips. Test clips stay on the owner's machine, never in the repo.

1. **What do the owner's uploads actually contain?** Upload one iPhone clip through Safari and one Android clip through Chrome to the local dev site, then inspect them with `ffprobe` or getID3. Check whether they're H.264 or HEVC, whether they're HDR, and whether a position or time survives. If browsers already remove the position, GPS auto-fill from videos is moot, and stripping is only a safety net.
2. **Timed metadata tracks.** Does an ordinary iPhone or Android clip carry a metadata track (`mebx`, `camm`) with a position? ExifTool's `-ee` option shows them. If yes, the PHP path's "refuse files with extra tracks" rule will refuse many clips, and zeroing their samples moves into release 1.
3. **Rotation.** Does a portrait clip stay upright after `-c copy -map_metadata -1` with Debian's ffmpeg 7.1, in Safari, Chrome and Firefox?
4. **`.mov` without ffmpeg.** Does Firefox (and Chrome) play an iPhone H.264 `.mov` renamed to `.mp4`? If not, shared-hosting sites serve iPhone clips that Firefox can't play, unless the PHP path learns to rewrite the `ftyp` brand.
5. **Measure:** clip sizes and bitrates from the owner's phones, and transcode time on the real server (the LXC's vCPUs, or a Pi) for a 2-minute 1080p clip with and without HDR. Use `ffmpeg -benchmark`.
6. **Keep the stripped original** next to the web version? This doubles storage. The phone's camera roll is the real archive. The photo decision kept full-size originals, stripped ([#12](https://github.com/bennyp3333/creel/issues/12) point 8).
7. **Default web quality:** 1080p at about 6 Mbit/s, or 720p at about 3 Mbit/s, given the owner's actual upload speed? Should 60 fps clips be halved to 30 fps?
8. **HEVC without ffmpeg:** accept with a warning (recommended), or refuse with "set your phone to Most Compatible"?
9. **Limits shown to the owner:** a maximum clip size or length (for example 1 GB or 5 minutes), and the wording when a clip is too big.
10. **ffmpeg's footprint** on a minimal Debian 13 LXC with `--no-install-recommends`, and whether Raspberry Pi OS's own ffmpeg build adds hardware HEVC decoding worth using.
11. **Time from Android clips:** only a UTC time, probably when recording stopped. Convert it with the position's time zone (which needs a time-zone lookup), or with the site's time zone?
12. **Videos uploaded before creel was installed** aren't touched, the same as photos (#12 point 8)? And should creel strip videos uploaded through WordPress's own screens into ordinary posts (the `wp_handle_upload_prefilter` hook, section 2.3)? The ticket says every upload.
13. **Browser-side conversion** (WebCodecs, as WordPress 7.1 does for GIFs): leave it out of release 1, as recommended, or plan it for hosts without ffmpeg?
14. **Clean-up:** how long abandoned partial uploads stay in the temp folder before a daily job deletes them.

---

## Sources

WordPress core source (wordpress-develop, tag 7.2.0)

- `src-read-video-meta`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/media.php#L3675-L3777>
- `src-creation-ts`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/media.php#L3876-L3908>
- `src-media-sideload`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/media.php#L465>
- `src-gen-meta-video`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/image.php#L589-L591>
- `src-gen-meta-cover`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/image.php#L606-L665>
- `src-prefilter`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/file.php#L815-L837>
- `src-move-upload`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/file.php#L1014-L1018>
- `src-upload-errors`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/file.php#L888-L910>
- `src-max-upload`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/media.php#L4331-L4345>
- `src-plupload`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/media.php#L4505-L4531>
- `src-video-ext`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/media.php#L3719-L3729>
- `src-video-sc-mov`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/media.php#L3832-L3837>
- `src-mime-leeway`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/functions.php#L3308-L3313>
- `src-temp-dir`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/functions.php#L2284-L2312>
- `src-rest-raw-body`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-attachments-controller.php#L840-L843>
- `src-video-block`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/blocks/video/block.json#L46-L58>
- `src-site-health-uploads`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-site-health.php#L2302-L2375>
- `src-site-health-filter`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-site-health.php#L3045>
- `src-getid3-iso6709`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/ID3/module.audio-video.quicktime.php#L151-L197>
- `src-getid3-xyz`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/ID3/module.audio-video.quicktime.php#L1699-L1711>
- `src-getid3-data`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/ID3/module.audio-video.quicktime.php#L1764-L1812>
- `src-getid3-keys`: <https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/ID3/module.audio-video.quicktime.php#L1814-L1838>

WordPress handbooks and project posts

- `wpcli-cron-run`: <https://developer.wordpress.org/cli/commands/cron/event/run/>
- `wp-cron-system`: <https://developer.wordpress.org/plugins/cron/hooking-wp-cron-into-the-system-task-scheduler/>
- `wp-71-csmp`: <https://make.wordpress.org/core/2026/07/22/client-side-media-processing-in-wordpress-7-1/>
- `wp-72-media`: <https://make.wordpress.org/core/2026/11/17/media-changes-in-wordpress-7-2/>
- `videopack`: <https://wordpress.org/plugins/video-embed-thumbnail-generator/>
- `videopack-src`: <https://plugins.svn.wordpress.org/video-embed-thumbnail-generator/tags/4.10.7/src/admin/videopack-ffmpeg.php>
- `bfu`: <https://wordpress.org/plugins/tuxedo-big-file-uploads/>
- `plupload-options`: <https://github.com/moxiecode/plupload/wiki/Options>

Apple

- `apple-qt-meta`: <https://developer.apple.com/documentation/quicktime-file-format/metadata_atoms_and_types>
- `apple-qt-item`: <https://developer.apple.com/documentation/quicktime-file-format/metadata_item_atom>
- `apple-qt-keys`: <https://developer.apple.com/documentation/quicktime-file-format/quicktime_metadata_keys>
- `apple-qt-mvhd`: <https://developer.apple.com/documentation/quicktime-file-format/movie_header_atom>
- `apple-qt-udta`: <https://developer.apple.com/documentation/quicktime-file-format/user_data_atoms>
- `apple-qt-free`: <https://developer.apple.com/documentation/quicktime-file-format/free_space_atom>
- `apple-qt-movie-files`: <https://developer.apple.com/documentation/quicktime-file-format/quicktime_movie_files>
- `apple-heif-hevc`: <https://support.apple.com/en-us/116944>
- `apple-hdr-edit`: <https://support.apple.com/en-us/102241>
- `apple-iphone-video`: <https://support.apple.com/guide/iphone/change-video-recording-settings-iphc1827d32f/ios>
- `apple-phpicker-compatible`: <https://developer.apple.com/documentation/photosui/phpickerconfigurationassetrepresentationmode/compatible>
- `apple-export-highest`: <https://developer.apple.com/documentation/avfoundation/avassetexportpresethighestquality>
- `apple-safari-byterange`: <https://developer.apple.com/library/archive/documentation/AppleApplications/Reference/SafariWebContent/CreatingVideoforSafarioniPhone/CreatingVideoforSafarioniPhone.html>
- `apple-hls`: <https://developer.apple.com/documentation/http-live-streaming/hls-authoring-specification-for-apple-devices>

Android (developer docs; AOSP source pinned to the commits current on 2026-12-11)

- `android-mediarecorder`: <https://developer.android.com/reference/android/media/MediaRecorder#setLocation(float,%20float)>
- `android-mediamuxer`: <https://developer.android.com/reference/android/media/MediaMuxer#setLocation(float,%20float)>
- `android-photopicker`: <https://developer.android.com/training/data-storage/shared/photopicker>
- `android-cdd`: <https://source.android.com/docs/compatibility/16/android-16-cdd>
- `aosp-mp4w-keys`: <https://android.googlesource.com/platform/frameworks/av/+/e2f098935447ca4945946de5cb69db843fe3f003/media/libstagefright/MPEG4Writer.cpp#85>
- `aosp-mp4w-mvhd`: <https://android.googlesource.com/platform/frameworks/av/+/e2f098935447ca4945946de5cb69db843fe3f003/media/libstagefright/MPEG4Writer.cpp#1505>
- `aosp-mp4w-moov`: <https://android.googlesource.com/platform/frameworks/av/+/e2f098935447ca4945946de5cb69db843fe3f003/media/libstagefright/MPEG4Writer.cpp#1543>
- `aosp-mp4w-geo`: <https://android.googlesource.com/platform/frameworks/av/+/e2f098935447ca4945946de5cb69db843fe3f003/media/libstagefright/MPEG4Writer.cpp#2009>
- `aosp-mp4w-xyz`: <https://android.googlesource.com/platform/frameworks/av/+/e2f098935447ca4945946de5cb69db843fe3f003/media/libstagefright/MPEG4Writer.cpp#6031>
- `aosp-redact`: <https://android.googlesource.com/platform/packages/providers/MediaProvider/+/a183e2b92c71d86ec7b104c116ef3f4dbcbb523f/src/com/android/providers/media/util/RedactionUtils.java#68>
- `aosp-iso`: <https://android.googlesource.com/platform/packages/providers/MediaProvider/+/a183e2b92c71d86ec7b104c116ef3f4dbcbb523f/src/com/android/providers/media/util/IsoInterface.java#54>
- `aosp-iso-meta`: <https://android.googlesource.com/platform/packages/providers/MediaProvider/+/a183e2b92c71d86ec7b104c116ef3f4dbcbb523f/src/com/android/providers/media/util/IsoInterface.java#203>

WebKit (pinned to commit 47fa6bef)

- `webkit-mode`: <https://github.com/WebKit/WebKit/blob/47fa6befc981d6dca6fa376366824ddea2bff6a8/Source/WebKit/UIProcess/ios/forms/WKFileUploadPanel.mm#L690-L705>
- `webkit-export`: <https://github.com/WebKit/WebKit/blob/47fa6befc981d6dca6fa376366824ddea2bff6a8/Source/WebKit/UIProcess/ios/forms/WKFileUploadPanel.mm#L302-L304>

ffmpeg (docs at ffmpeg.org; source pinned to `release/7.1` at 3ceaa28d)

- `ffmpeg-streamcopy`: <https://ffmpeg.org/ffmpeg.html#Streamcopy>
- `ffmpeg-autoselect`: <https://ffmpeg.org/ffmpeg.html#Automatic-stream-selection>
- `ffmpeg-main`: <https://ffmpeg.org/ffmpeg.html#Main-options>
- `ffmpeg-advanced`: <https://ffmpeg.org/ffmpeg.html#Advanced-options>
- `ffmpeg-mov-muxer`: <https://ffmpeg.org/ffmpeg-formats.html#mov_002fmp4_002f3gp>
- `ffmpeg-format-opts`: <https://ffmpeg.org/ffmpeg-formats.html#Format-Options>
- `ffmpeg-tonemap`: <https://ffmpeg.org/ffmpeg-filters.html#tonemap-1>
- `ffmpeg-scale`: <https://ffmpeg.org/ffmpeg-filters.html#scale-1>
- `ffmpeg-libx264`: <https://ffmpeg.org/ffmpeg-codecs.html#libx264_002c-libx264rgb>
- `ffmpeg-src-mapmeta`: <https://github.com/FFmpeg/FFmpeg/blob/3ceaa28d062bc62f3100bd85a44f2cfdb7effea2/fftools/ffmpeg_mux_init.c#L2826-L2851>
- `ffmpeg-src-movxyz`: <https://github.com/FFmpeg/FFmpeg/blob/3ceaa28d062bc62f3100bd85a44f2cfdb7effea2/libavformat/mov.c#L453>
- `ffmpeg-src-loci`: <https://github.com/FFmpeg/FFmpeg/blob/3ceaa28d062bc62f3100bd85a44f2cfdb7effea2/libavformat/movenc.c#L4822-L4843>
- `ffmpeg-src-movmatrix`: <https://github.com/FFmpeg/FFmpeg/blob/3ceaa28d062bc62f3100bd85a44f2cfdb7effea2/libavformat/mov.c#L10570-L10577>
- `ffmpeg-src-sidedata`: <https://github.com/FFmpeg/FFmpeg/blob/3ceaa28d062bc62f3100bd85a44f2cfdb7effea2/fftools/ffmpeg_mux_init.c#L1096-L1101>
- `ffmpeg-src-tkhd`: <https://github.com/FFmpeg/FFmpeg/blob/3ceaa28d062bc62f3100bd85a44f2cfdb7effea2/libavformat/movenc.c#L3799-L3803>

Browsers (MDN, caniuse, HTML spec)

- `caniuse-hevc`: <https://caniuse.com/hevc>
- `caniuse-hevc-data`: <https://github.com/Fyrd/caniuse/blob/91eb185f1a9fe661f65b4ee20b482b1b2c5f1440/features-json/hevc.json>
- `caniuse-mpeg4`: <https://caniuse.com/mpeg4>
- `caniuse-webcodecs`: <https://caniuse.com/webcodecs>
- `mdn-codecs-hevc`: <https://developer.mozilla.org/en-US/docs/Web/Media/Guides/Formats/Video_codecs#hevc_h.265>
- `mdn-codecs-avc`: <https://developer.mozilla.org/en-US/docs/Web/Media/Guides/Formats/Video_codecs#avc_h.264>
- `mdn-codecs-web`: <https://developer.mozilla.org/en-US/docs/Web/Media/Guides/Formats/Video_codecs#recommendations_for_the_web>
- `mdn-containers-qt`: <https://developer.mozilla.org/en-US/docs/Web/Media/Guides/Formats/Containers#quicktime>
- `mdn-video`: <https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Elements/video>
- `mdn-blob-slice`: <https://developer.mozilla.org/en-US/docs/Web/API/Blob/slice>
- `html-drawimage`: <https://html.spec.whatwg.org/multipage/canvas.html#drawing-images>
- `html-serialise`: <https://html.spec.whatwg.org/multipage/canvas.html#serialising-bitmaps-to-a-file>

Servers, hosting and hardware

- `nginx-cmbs`: <https://nginx.org/en/docs/http/ngx_http_core_module.html#client_max_body_size>
- `nginx-cbt`: <https://nginx.org/en/docs/http/ngx_http_core_module.html#client_body_timeout>
- `nginx-max-ranges`: <https://nginx.org/en/docs/http/ngx_http_core_module.html#max_ranges>
- `nginx-fastcgi-buffering`: <https://nginx.org/en/docs/http/ngx_http_fastcgi_module.html#fastcgi_request_buffering>
- `nginx-fastcgi-read`: <https://nginx.org/en/docs/http/ngx_http_fastcgi_module.html#fastcgi_read_timeout>
- `php-post-max`: <https://www.php.net/manual/en/ini.core.php#ini.post-max-size>
- `php-upload-tmp`: <https://www.php.net/manual/en/ini.core.php#ini.upload-tmp-dir>
- `php-disable-functions`: <https://www.php.net/manual/en/ini.core.php#ini.disable-functions>
- `php-max-exec`: <https://www.php.net/manual/en/info.configuration.php#ini.max-execution-time>
- `php-max-input`: <https://www.php.net/manual/en/info.configuration.php#ini.max-input-time>
- `php-proc-open`: <https://www.php.net/manual/en/function.proc-open.php>
- `php-ini-prod-exec`: <https://github.com/php/php-src/blob/PHP-8.4/php.ini-production#L409>
- `php-ini-prod-input`: <https://github.com/php/php-src/blob/PHP-8.4/php.ini-production#L419>
- `php-ini-prod-post`: <https://github.com/php/php-src/blob/PHP-8.4/php.ini-production#L699>
- `php-ini-prod-upload`: <https://github.com/php/php-src/blob/PHP-8.4/php.ini-production#L851>
- `debian-php-rules`: <https://sources.debian.org/src/php8.4/8.4.28-1~deb13u1/debian/rules/#L514-L519>
- `debian-tmpfs`: <https://www.debian.org/releases/trixie/release-notes/issues.en.html>
- `debian-ffmpeg-versions`: <https://sources.debian.org/src/ffmpeg/>
- `debian-ffmpeg-rules`: <https://sources.debian.org/src/ffmpeg/7:7.1.5-0+deb13u1/debian/rules/>
- `debian-nginx-conf`: <https://sources.debian.org/src/nginx/1.26.3-3+deb13u10/debian/conf/nginx.conf/#L19>
- `debian-nginx-mime`: <https://sources.debian.org/src/nginx/1.26.3-3+deb13u10/debian/conf/mime.types/#L89-L93>
- `debian-nginx-rules`: <https://sources.debian.org/src/nginx/1.26.3-3+deb13u10/debian/rules/#L32>
- `rpi-archive`: <https://archive.raspberrypi.com/debian/dists/trixie/main/binary-arm64/Packages.gz>
- `rpi-processors`: <https://www.raspberrypi.com/documentation/computers/processors.html>
- `rpi-camera`: <https://www.raspberrypi.com/documentation/computers/camera_software.html>
- `rpi5`: <https://www.raspberrypi.com/products/raspberry-pi-5/>
- `cloudflare-413`: <https://developers.cloudflare.com/support/troubleshooting/http-status-codes/4xx-client-error/error-413/>
- `fcc-706`: <https://docs.fcc.gov/public/attachments/FCC-24-27A1.pdf>
- `mp4ra-boxes`: <https://mp4ra.org/registered-types/boxes>
- `exiftool-qt`: <https://exiftool.org/TagNames/QuickTime.html>

[src-read-video-meta]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/media.php#L3675-L3777
[src-creation-ts]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/media.php#L3876-L3908
[src-media-sideload]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/media.php#L465
[src-gen-meta-video]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/image.php#L589-L591
[src-gen-meta-cover]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/image.php#L606-L665
[src-prefilter]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/file.php#L815-L837
[src-move-upload]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/file.php#L1014-L1018
[src-upload-errors]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/file.php#L888-L910
[src-max-upload]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/media.php#L4331-L4345
[src-plupload]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/media.php#L4505-L4531
[src-video-ext]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/media.php#L3719-L3729
[src-video-sc-mov]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/media.php#L3832-L3837
[src-mime-leeway]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/functions.php#L3308-L3313
[src-temp-dir]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/functions.php#L2284-L2312
[src-rest-raw-body]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/rest-api/endpoints/class-wp-rest-attachments-controller.php#L840-L843
[src-video-block]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/blocks/video/block.json#L46-L58
[src-site-health-uploads]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-site-health.php#L2302-L2375
[src-site-health-filter]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-admin/includes/class-wp-site-health.php#L3045
[src-getid3-iso6709]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/ID3/module.audio-video.quicktime.php#L151-L197
[src-getid3-xyz]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/ID3/module.audio-video.quicktime.php#L1699-L1711
[src-getid3-data]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/ID3/module.audio-video.quicktime.php#L1764-L1812
[src-getid3-keys]: https://github.com/WordPress/wordpress-develop/blob/7.2.0/src/wp-includes/ID3/module.audio-video.quicktime.php#L1814-L1838
[wpcli-cron-run]: https://developer.wordpress.org/cli/commands/cron/event/run/
[wp-cron-system]: https://developer.wordpress.org/plugins/cron/hooking-wp-cron-into-the-system-task-scheduler/
[wp-71-csmp]: https://make.wordpress.org/core/2026/07/22/client-side-media-processing-in-wordpress-7-1/
[wp-72-media]: https://make.wordpress.org/core/2026/11/17/media-changes-in-wordpress-7-2/
[videopack]: https://wordpress.org/plugins/video-embed-thumbnail-generator/
[videopack-src]: https://plugins.svn.wordpress.org/video-embed-thumbnail-generator/tags/4.10.7/src/admin/videopack-ffmpeg.php
[bfu]: https://wordpress.org/plugins/tuxedo-big-file-uploads/
[plupload-options]: https://github.com/moxiecode/plupload/wiki/Options
[apple-qt-meta]: https://developer.apple.com/documentation/quicktime-file-format/metadata_atoms_and_types
[apple-qt-item]: https://developer.apple.com/documentation/quicktime-file-format/metadata_item_atom
[apple-qt-keys]: https://developer.apple.com/documentation/quicktime-file-format/quicktime_metadata_keys
[apple-qt-mvhd]: https://developer.apple.com/documentation/quicktime-file-format/movie_header_atom
[apple-qt-udta]: https://developer.apple.com/documentation/quicktime-file-format/user_data_atoms
[apple-qt-free]: https://developer.apple.com/documentation/quicktime-file-format/free_space_atom
[apple-qt-movie-files]: https://developer.apple.com/documentation/quicktime-file-format/quicktime_movie_files
[apple-heif-hevc]: https://support.apple.com/en-us/116944
[apple-hdr-edit]: https://support.apple.com/en-us/102241
[apple-iphone-video]: https://support.apple.com/guide/iphone/change-video-recording-settings-iphc1827d32f/ios
[apple-phpicker-compatible]: https://developer.apple.com/documentation/photosui/phpickerconfigurationassetrepresentationmode/compatible
[apple-export-highest]: https://developer.apple.com/documentation/avfoundation/avassetexportpresethighestquality
[apple-safari-byterange]: https://developer.apple.com/library/archive/documentation/AppleApplications/Reference/SafariWebContent/CreatingVideoforSafarioniPhone/CreatingVideoforSafarioniPhone.html
[apple-hls]: https://developer.apple.com/documentation/http-live-streaming/hls-authoring-specification-for-apple-devices
[android-mediarecorder]: https://developer.android.com/reference/android/media/MediaRecorder#setLocation(float,%20float)
[android-mediamuxer]: https://developer.android.com/reference/android/media/MediaMuxer#setLocation(float,%20float)
[android-photopicker]: https://developer.android.com/training/data-storage/shared/photopicker
[android-cdd]: https://source.android.com/docs/compatibility/16/android-16-cdd
[aosp-mp4w-keys]: https://android.googlesource.com/platform/frameworks/av/+/e2f098935447ca4945946de5cb69db843fe3f003/media/libstagefright/MPEG4Writer.cpp#85
[aosp-mp4w-mvhd]: https://android.googlesource.com/platform/frameworks/av/+/e2f098935447ca4945946de5cb69db843fe3f003/media/libstagefright/MPEG4Writer.cpp#1505
[aosp-mp4w-moov]: https://android.googlesource.com/platform/frameworks/av/+/e2f098935447ca4945946de5cb69db843fe3f003/media/libstagefright/MPEG4Writer.cpp#1543
[aosp-mp4w-geo]: https://android.googlesource.com/platform/frameworks/av/+/e2f098935447ca4945946de5cb69db843fe3f003/media/libstagefright/MPEG4Writer.cpp#2009
[aosp-mp4w-xyz]: https://android.googlesource.com/platform/frameworks/av/+/e2f098935447ca4945946de5cb69db843fe3f003/media/libstagefright/MPEG4Writer.cpp#6031
[aosp-redact]: https://android.googlesource.com/platform/packages/providers/MediaProvider/+/a183e2b92c71d86ec7b104c116ef3f4dbcbb523f/src/com/android/providers/media/util/RedactionUtils.java#68
[aosp-iso]: https://android.googlesource.com/platform/packages/providers/MediaProvider/+/a183e2b92c71d86ec7b104c116ef3f4dbcbb523f/src/com/android/providers/media/util/IsoInterface.java#54
[aosp-iso-meta]: https://android.googlesource.com/platform/packages/providers/MediaProvider/+/a183e2b92c71d86ec7b104c116ef3f4dbcbb523f/src/com/android/providers/media/util/IsoInterface.java#203
[webkit-mode]: https://github.com/WebKit/WebKit/blob/47fa6befc981d6dca6fa376366824ddea2bff6a8/Source/WebKit/UIProcess/ios/forms/WKFileUploadPanel.mm#L690-L705
[webkit-export]: https://github.com/WebKit/WebKit/blob/47fa6befc981d6dca6fa376366824ddea2bff6a8/Source/WebKit/UIProcess/ios/forms/WKFileUploadPanel.mm#L302-L304
[ffmpeg-streamcopy]: https://ffmpeg.org/ffmpeg.html#Streamcopy
[ffmpeg-autoselect]: https://ffmpeg.org/ffmpeg.html#Automatic-stream-selection
[ffmpeg-main]: https://ffmpeg.org/ffmpeg.html#Main-options
[ffmpeg-advanced]: https://ffmpeg.org/ffmpeg.html#Advanced-options
[ffmpeg-mov-muxer]: https://ffmpeg.org/ffmpeg-formats.html#mov_002fmp4_002f3gp
[ffmpeg-format-opts]: https://ffmpeg.org/ffmpeg-formats.html#Format-Options
[ffmpeg-tonemap]: https://ffmpeg.org/ffmpeg-filters.html#tonemap-1
[ffmpeg-scale]: https://ffmpeg.org/ffmpeg-filters.html#scale-1
[ffmpeg-libx264]: https://ffmpeg.org/ffmpeg-codecs.html#libx264_002c-libx264rgb
[ffmpeg-src-mapmeta]: https://github.com/FFmpeg/FFmpeg/blob/3ceaa28d062bc62f3100bd85a44f2cfdb7effea2/fftools/ffmpeg_mux_init.c#L2826-L2851
[ffmpeg-src-movxyz]: https://github.com/FFmpeg/FFmpeg/blob/3ceaa28d062bc62f3100bd85a44f2cfdb7effea2/libavformat/mov.c#L453
[ffmpeg-src-loci]: https://github.com/FFmpeg/FFmpeg/blob/3ceaa28d062bc62f3100bd85a44f2cfdb7effea2/libavformat/movenc.c#L4822-L4843
[ffmpeg-src-movmatrix]: https://github.com/FFmpeg/FFmpeg/blob/3ceaa28d062bc62f3100bd85a44f2cfdb7effea2/libavformat/mov.c#L10570-L10577
[ffmpeg-src-sidedata]: https://github.com/FFmpeg/FFmpeg/blob/3ceaa28d062bc62f3100bd85a44f2cfdb7effea2/fftools/ffmpeg_mux_init.c#L1096-L1101
[ffmpeg-src-tkhd]: https://github.com/FFmpeg/FFmpeg/blob/3ceaa28d062bc62f3100bd85a44f2cfdb7effea2/libavformat/movenc.c#L3799-L3803
[caniuse-hevc]: https://caniuse.com/hevc
[caniuse-hevc-data]: https://github.com/Fyrd/caniuse/blob/91eb185f1a9fe661f65b4ee20b482b1b2c5f1440/features-json/hevc.json
[caniuse-mpeg4]: https://caniuse.com/mpeg4
[caniuse-webcodecs]: https://caniuse.com/webcodecs
[mdn-codecs-hevc]: https://developer.mozilla.org/en-US/docs/Web/Media/Guides/Formats/Video_codecs#hevc_h.265
[mdn-codecs-avc]: https://developer.mozilla.org/en-US/docs/Web/Media/Guides/Formats/Video_codecs#avc_h.264
[mdn-codecs-web]: https://developer.mozilla.org/en-US/docs/Web/Media/Guides/Formats/Video_codecs#recommendations_for_the_web
[mdn-containers-qt]: https://developer.mozilla.org/en-US/docs/Web/Media/Guides/Formats/Containers#quicktime
[mdn-video]: https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Elements/video
[mdn-blob-slice]: https://developer.mozilla.org/en-US/docs/Web/API/Blob/slice
[html-drawimage]: https://html.spec.whatwg.org/multipage/canvas.html#drawing-images
[html-serialise]: https://html.spec.whatwg.org/multipage/canvas.html#serialising-bitmaps-to-a-file
[nginx-cmbs]: https://nginx.org/en/docs/http/ngx_http_core_module.html#client_max_body_size
[nginx-cbt]: https://nginx.org/en/docs/http/ngx_http_core_module.html#client_body_timeout
[nginx-max-ranges]: https://nginx.org/en/docs/http/ngx_http_core_module.html#max_ranges
[nginx-fastcgi-buffering]: https://nginx.org/en/docs/http/ngx_http_fastcgi_module.html#fastcgi_request_buffering
[nginx-fastcgi-read]: https://nginx.org/en/docs/http/ngx_http_fastcgi_module.html#fastcgi_read_timeout
[php-post-max]: https://www.php.net/manual/en/ini.core.php#ini.post-max-size
[php-upload-tmp]: https://www.php.net/manual/en/ini.core.php#ini.upload-tmp-dir
[php-disable-functions]: https://www.php.net/manual/en/ini.core.php#ini.disable-functions
[php-max-exec]: https://www.php.net/manual/en/info.configuration.php#ini.max-execution-time
[php-max-input]: https://www.php.net/manual/en/info.configuration.php#ini.max-input-time
[php-proc-open]: https://www.php.net/manual/en/function.proc-open.php
[php-ini-prod-exec]: https://github.com/php/php-src/blob/PHP-8.4/php.ini-production#L409
[php-ini-prod-input]: https://github.com/php/php-src/blob/PHP-8.4/php.ini-production#L419
[php-ini-prod-post]: https://github.com/php/php-src/blob/PHP-8.4/php.ini-production#L699
[php-ini-prod-upload]: https://github.com/php/php-src/blob/PHP-8.4/php.ini-production#L851
[debian-php-rules]: https://sources.debian.org/src/php8.4/8.4.28-1~deb13u1/debian/rules/#L514-L519
[debian-tmpfs]: https://www.debian.org/releases/trixie/release-notes/issues.en.html
[debian-ffmpeg-versions]: https://sources.debian.org/src/ffmpeg/
[debian-ffmpeg-rules]: https://sources.debian.org/src/ffmpeg/7:7.1.5-0+deb13u1/debian/rules/
[debian-nginx-conf]: https://sources.debian.org/src/nginx/1.26.3-3+deb13u10/debian/conf/nginx.conf/#L19
[debian-nginx-mime]: https://sources.debian.org/src/nginx/1.26.3-3+deb13u10/debian/conf/mime.types/#L89-L93
[debian-nginx-rules]: https://sources.debian.org/src/nginx/1.26.3-3+deb13u10/debian/rules/#L32
[rpi-archive]: https://archive.raspberrypi.com/debian/dists/trixie/main/binary-arm64/Packages.gz
[rpi-processors]: https://www.raspberrypi.com/documentation/computers/processors.html
[rpi-camera]: https://www.raspberrypi.com/documentation/computers/camera_software.html
[rpi5]: https://www.raspberrypi.com/products/raspberry-pi-5/
[cloudflare-413]: https://developers.cloudflare.com/support/troubleshooting/http-status-codes/4xx-client-error/error-413/
[fcc-706]: https://docs.fcc.gov/public/attachments/FCC-24-27A1.pdf
[mp4ra-boxes]: https://mp4ra.org/registered-types/boxes
[exiftool-qt]: https://exiftool.org/TagNames/QuickTime.html
