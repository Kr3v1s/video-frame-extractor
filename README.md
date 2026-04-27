# Video Frame Extractor

Video Frame Extractor is a PHP and vanilla JavaScript web app for extracting precise PNG frames from video files with FFmpeg. It is intentionally small, readable, and structured like a real product instead of a one-file FFmpeg wrapper.

## Why I Built It

While doing personal video products, I often feel the need to extract video frames in their original quality and resolution. I constantly made use of the widely known FFmpeg tool for extracting video frames, but I noticed I was wasting too much time writing different commands for each use case, and often missing my desired frame by a couple of miliseconds or so. Therefore, I have created this tool with the intent of using FFmpeg in a much quicker way, allowing myself to quickly extract the first or last frame of a video, a section in frames and to quickly navigate through each individual frame with just a few clicks.

## Features

- First-run FFmpeg setup. The app remembers the local FFmpeg path in `storage/config/ffmpeg.json`.
- Drag-and-drop video upload for `mp4`, `mov`, `webm`, and `mkv` files.
- Native video preview before extracting anything.
- Range selector with start/end handles, plus buttons for setting the range from the current preview frame.
- Previous/next frame buttons for finding the right moment more comfortably than typing timestamps by hand.
- Extraction modes for one timestamp, first frame, last frame, or every frame in a selected range.
- Job records stored as JSON so each extraction has a clear status: `pending`, `processing`, `completed`, or `failed`.
- Generated FFmpeg command shown in the UI, with a copy button.
- Gallery preview for extracted PNGs.
- Download a single frame or download the whole result as a ZIP.
- Basic validation around upload type, timestamp format, and range order.

## Screenshots

Screenshots still need to be added. I want to capture these after the UI is stable:

```text
docs/screenshots/home.png
docs/screenshots/gallery.png
docs/screenshots/command-output.png
```

## Requirements

- PHP 8.1 or newer
- FFmpeg and FFprobe
- PHP `fileinfo` extension
- PHP `zip` extension for downloading all frames as a ZIP
- A browser with modern JavaScript support

## Setup

Start the app from the project root. The upload limits matter here because regular PHP defaults are usually too small for video files.

On Windows, I normally use:

```bat
start-server.bat
```

If you prefer PowerShell:

```powershell
powershell -ExecutionPolicy Bypass -File .\start-server.ps1
```

Both scripts run PHP's built-in server with larger upload limits:

```bash
php -d upload_max_filesize=4096M -d post_max_size=4096M -d max_execution_time=300 -d max_input_time=300 -S localhost:8080 -t public
```

Open [http://localhost:8080](http://localhost:8080).

If uploads are acting strangely, [http://localhost:8080/api/health](http://localhost:8080/api/health) shows the active PHP upload settings.

On first run, enter either:

- The full FFmpeg executable path, such as `C:\ffmpeg\bin\ffmpeg.exe`
- The folder that contains FFmpeg, such as `C:\ffmpeg\bin`
- `ffmpeg`, if FFmpeg is already available on your system `PATH`

## Installing FFmpeg

### Windows

Download a Windows build from [https://ffmpeg.org/download.html](https://ffmpeg.org/download.html), extract it somewhere stable, and point the app at the executable:

```text
C:\ffmpeg\bin\ffmpeg.exe
```

You can also add `C:\ffmpeg\bin` to your system `PATH` and enter `ffmpeg` in the setup form.

### macOS

```bash
brew install ffmpeg
```

Then use `ffmpeg` in the setup form.

### Linux

```bash
sudo apt install ffmpeg
```

Then use `ffmpeg` in the setup form.

## Example FFmpeg Commands

These are the kinds of commands the app generates behind the scenes.

One frame by timestamp:

```bash
ffmpeg -hide_banner -y -ss 00:01:24.500 -i input.mp4 -frames:v 1 -update 1 frame_0001.png
```

First frame:

```bash
ffmpeg -hide_banner -y -i input.mp4 -frames:v 1 -update 1 frame_0001.png
```

Last frame:

```bash
ffmpeg -hide_banner -y -sseof -10 -i input.mp4 -vf reverse -frames:v 1 -update 1 frame_0001.png
```

Every frame in a selected range:

```bash
ffmpeg -hide_banner -y -ss 00:00:10 -to 00:00:30 -i input.mp4 -vsync 0 frame_%04d.png
```

## Architecture Overview

```text
public/
  index.php              Front controller and API router
  views/app.php          Main HTML view
  assets/                Vanilla JS and CSS
src/
  Controllers/           Upload and extraction request handlers
  Services/              FFmpeg, metadata, ZIP, and storage services
  Jobs/                  JSON-backed extraction job model
  Utils/                 Response and validation helpers
storage/
  uploads/               Uploaded source videos
  frames/                Generated PNG frames
  zips/                  Generated ZIP downloads
  jobs/                  JSON job records
  config/                Local FFmpeg configuration
```

The app uses a synchronous processing path for version one, but still creates a job ID and writes status updates to JSON. That keeps the code understandable now and leaves a clear path to a queue worker later.

I kept the structure deliberately small: a front controller, a couple of controllers, a few services, and plain JavaScript on the frontend. The job files are not meant to be a perfect queue system. They are there because even in a small app, it is easier to reason about an extraction when it has an ID, a status, the command that ran, and the frames it produced.

## Security Notes

- Uploads are limited by extension and MIME type.
- Filenames and folder names are sanitized.
- FFmpeg and FFprobe are run with `proc_open()` and argument arrays instead of building one big shell string. This matters on Windows because shell escaping can mangle output patterns like `frame_%04d.png`.
- Generated and uploaded files stay inside the controlled `storage` directory.
- Timestamp and range inputs are validated before FFmpeg runs.
- The browser cannot silently write to an arbitrary local folder, so the app stores extracted frames in a named server-side folder under `storage/frames` and provides ZIP download for local saving.

This is still a local portfolio app, not a hardened multi-user service. If I were deploying it publicly, I would add authentication, cleanup rules, stricter file size controls, background processing and also a more polished UI.

## A Few Implementation Notes

- The FFmpeg config file is ignored by Git because it contains a machine-specific path.
- Storage folders keep only `.gitkeep` files in the repository. Uploaded videos, generated frames, ZIPs, jobs, and local config stay out of version control.
- Last-frame extraction uses `-sseof -10` with `reverse` instead of seeking to the final tenth of a second. That has been more reliable across different videos.
- Range extraction intentionally creates every source frame in the selected span. There is no interval setting right now because I wanted the first version to be about exact frame recovery.
- Browser video previews do not consistently expose exact FPS before upload, so the UI starts with a 30fps estimate and improves stepping once FFprobe metadata is available.

## Future Roadmap

- Move long extractions into a real background worker.
- Parse FFmpeg stderr for progress instead of only showing job status.
- Add a contact sheet view for scanning many frames quickly.
- Add JPEG and WebP output options.
- Add a cleanup command for old uploads, frames, jobs, and ZIP files.
- Add Docker setup for a repeatable demo environment.

## WordPress-Adjacent Integration

I work around WordPress often, so I left the project in a shape that could eventually sit next to a WordPress install without depending on WordPress in this first version. A future version could include:

- Selecting videos from the WordPress Media Library
- Extracting frames from uploaded WordPress media
- Saving extracted frames back into the Media Library
- Providing a small WordPress plugin client that talks to this extraction backend

That split would keep FFmpeg processing in a small PHP backend while WordPress handles the editorial side.
