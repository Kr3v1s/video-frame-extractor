<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Video Frame Extractor</title>
    <link rel="stylesheet" href="/assets/styles.css">
</head>
<body>
    <main class="app-shell">
        <section class="workspace">
            <aside class="control-panel">
                <div class="brand">
                    <span class="brand-mark">VF</span>
                    <div>
                        <h1>Video Frame Extractor</h1>
                        <p>Pull PNG frames from a local video without rewriting FFmpeg commands.</p>
                    </div>
                </div>

                <div id="configCard" class="notice hidden">
                    <strong>FFmpeg setup required</strong>
                    <p>Enter the path to your FFmpeg executable or a folder that contains it.</p>
                    <form id="configForm" class="stack">
                        <input id="ffmpegPath" name="ffmpeg_path" type="text" placeholder="C:\ffmpeg\bin\ffmpeg.exe or /usr/local/bin/ffmpeg">
                        <button type="submit">Save FFmpeg Path</button>
                    </form>
                </div>

                <form id="extractForm" class="stack" enctype="multipart/form-data">
                    <label class="drop-zone" id="dropZone">
                        <input id="videoInput" name="video" type="file" accept=".mp4,.mov,.webm,.mkv,video/mp4,video/quicktime,video/webm,video/x-matroska">
                        <span class="drop-title">Drop a video here</span>
                        <span id="fileLabel">or choose an MP4, MOV, WEBM, or MKV file</span>
                    </label>

                    <label>
                        Extraction mode
                        <select id="mode" name="mode">
                            <option value="single">One frame by timestamp</option>
                            <option value="first">First frame</option>
                            <option value="last">Last frame</option>
                            <option value="range">Frames from a time range</option>
                        </select>
                    </label>

                    <div id="singleFields">
                        <label>
                            Timestamp
                            <input name="timestamp" type="text" placeholder="00:01:24.500">
                        </label>
                    </div>

                    <div id="rangeFields" class="grid-two hidden">
                        <label>
                            Start time
                            <input name="start_time" type="text" placeholder="00:00:10">
                        </label>
                        <label>
                            End time
                            <input name="end_time" type="text" placeholder="00:00:25">
                        </label>
                    </div>

                    <label>
                        Output folder name
                        <input name="output_folder" type="text" placeholder="my-product-demo-frames">
                    </label>

                    <button id="extractButton" type="submit">Extract Frames</button>
                </form>
            </aside>

            <section class="results-panel">
                <div class="status-card">
                    <div>
                        <span class="eyebrow">Job status</span>
                        <h2 id="statusTitle">Ready</h2>
                    </div>
                    <span id="statusBadge" class="badge">idle</span>
                </div>

                <div id="errorBox" class="error-box hidden"></div>

                <section id="previewPanel" class="preview-panel hidden">
                    <div class="section-header">
                        <h2>Video Preview</h2>
                        <span id="selectedRangeLabel" class="range-readout">00:00:00 - 00:00:00</span>
                    </div>
                    <video id="videoPreview" controls preload="metadata"></video>
                    <div class="preview-metadata" aria-label="Video metadata">
                        <span id="previewResolution">Resolution pending</span>
                        <span id="previewFps">30 fps estimate</span>
                        <span id="previewCodec">Codec pending</span>
                    </div>
                    <div class="frame-step-actions">
                        <button id="previousFrame" type="button">Previous Frame</button>
                        <button id="nextFrame" type="button">Next Frame</button>
                    </div>
                    <div class="timeline-meta">
                        <span id="currentTimeLabel">00:00:00</span>
                        <span id="durationLabel">00:00:00</span>
                    </div>
                    <div class="range-control" id="rangeControl">
                        <div class="range-track">
                            <span id="rangeFill"></span>
                        </div>
                        <input id="rangeStart" type="range" min="0" max="0" step="0.1" value="0" aria-label="Range start">
                        <input id="rangeEnd" type="range" min="0" max="0" step="0.1" value="0" aria-label="Range end">
                    </div>
                    <div class="preview-actions">
                        <button id="markStart" type="button">Set Start</button>
                        <button id="markEnd" type="button">Set End</button>
                        <button id="useTimestamp" type="button">Use Current Frame</button>
                    </div>
                </section>

                <section class="command-card">
                    <div class="section-header">
                        <h2>FFmpeg Command</h2>
                        <button id="copyCommand" type="button" disabled>Copy Command</button>
                    </div>
                    <pre id="commandOutput">No command run yet.</pre>
                </section>

                <section class="gallery-section">
                    <div class="section-header">
                        <h2>Extracted Frames</h2>
                        <a id="downloadAll" class="button-link disabled" href="#" aria-disabled="true">Download ZIP</a>
                    </div>
                    <div id="gallery" class="gallery empty">No frames extracted yet.</div>
                </section>
            </section>
        </section>
    </main>

    <script src="/assets/app.js?v=20260427-4"></script>
</body>
</html>
