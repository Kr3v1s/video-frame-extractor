const state = {
  configured: false,
  selectedFile: null,
  currentJobId: null,
  previewUrl: '',
  videoDuration: 0,
  serverMetadata: {},
  detectedFps: null,
  frameStep: 1 / 30,
};

const form = document.querySelector('#extractForm');
const configForm = document.querySelector('#configForm');
const configCard = document.querySelector('#configCard');
const ffmpegPath = document.querySelector('#ffmpegPath');
const dropZone = document.querySelector('#dropZone');
const videoInput = document.querySelector('#videoInput');
const fileLabel = document.querySelector('#fileLabel');
const mode = document.querySelector('#mode');
const singleFields = document.querySelector('#singleFields');
const rangeFields = document.querySelector('#rangeFields');
const statusTitle = document.querySelector('#statusTitle');
const statusBadge = document.querySelector('#statusBadge');
const errorBox = document.querySelector('#errorBox');
const commandOutput = document.querySelector('#commandOutput');
const copyCommand = document.querySelector('#copyCommand');
const gallery = document.querySelector('#gallery');
const downloadAll = document.querySelector('#downloadAll');
const extractButton = document.querySelector('#extractButton');
const previewPanel = document.querySelector('#previewPanel');
const videoPreview = document.querySelector('#videoPreview');
const durationLabel = document.querySelector('#durationLabel');
const currentTimeLabel = document.querySelector('#currentTimeLabel');
const selectedRangeLabel = document.querySelector('#selectedRangeLabel');
const previewResolution = document.querySelector('#previewResolution');
const previewFps = document.querySelector('#previewFps');
const previewCodec = document.querySelector('#previewCodec');
const rangeStart = document.querySelector('#rangeStart');
const rangeEnd = document.querySelector('#rangeEnd');
const rangeFill = document.querySelector('#rangeFill');
const previousFrame = document.querySelector('#previousFrame');
const nextFrame = document.querySelector('#nextFrame');
const markStart = document.querySelector('#markStart');
const markEnd = document.querySelector('#markEnd');
const useTimestamp = document.querySelector('#useTimestamp');

init();

async function init() {
  mode.addEventListener('change', updateModeFields);
  videoInput.addEventListener('change', () => updateSelectedFile());
  form.addEventListener('submit', handleExtraction);
  configForm.addEventListener('submit', handleConfigSave);
  copyCommand.addEventListener('click', copyGeneratedCommand);
  videoPreview.addEventListener('loadedmetadata', handleVideoMetadata);
  videoPreview.addEventListener('timeupdate', updateCurrentTimeLabel);
  videoPreview.addEventListener('seeked', updateCurrentTimeLabel);
  rangeStart.addEventListener('input', () => handleRangeInput('start'));
  rangeEnd.addEventListener('input', () => handleRangeInput('end'));
  previousFrame.addEventListener('click', () => seekByFrame(-1));
  nextFrame.addEventListener('click', () => seekByFrame(1));
  markStart.addEventListener('click', () => setRangePoint('start', videoPreview.currentTime));
  markEnd.addEventListener('click', () => setRangePoint('end', videoPreview.currentTime));
  useTimestamp.addEventListener('click', useCurrentFrameTimestamp);
  window.addEventListener('beforeunload', () => {
    if (state.previewUrl) {
      URL.revokeObjectURL(state.previewUrl);
    }
  });

  ['dragenter', 'dragover'].forEach((eventName) => {
    dropZone.addEventListener(eventName, (event) => {
      event.preventDefault();
      dropZone.classList.add('is-dragging');
    });
  });

  ['dragleave', 'drop'].forEach((eventName) => {
    dropZone.addEventListener(eventName, (event) => {
      event.preventDefault();
      dropZone.classList.remove('is-dragging');
    });
  });

  dropZone.addEventListener('drop', (event) => {
    if (event.dataTransfer.files.length > 0) {
      try {
        videoInput.files = event.dataTransfer.files;
      } catch (error) {
        videoInput.value = '';
      }
      updateSelectedFile(event.dataTransfer.files[0]);
    }
  });

  updateModeFields();
  await loadConfig();
}

async function loadConfig() {
  try {
    const data = await request('/api/config');
    state.configured = data.configured;
    configCard.classList.toggle('hidden', data.configured);
    if (data.ffmpeg_path) {
      ffmpegPath.value = data.ffmpeg_path;
    }
  } catch (error) {
    showError(error.message);
  }
}

async function handleConfigSave(event) {
  event.preventDefault();
  clearError();

  try {
    const body = new FormData(configForm);
    const data = await request('/api/config', { method: 'POST', body });
    state.configured = data.configured;
    configCard.classList.add('hidden');
    setStatus('Ready', 'idle');
  } catch (error) {
    showError(error.message);
  }
}

async function handleExtraction(event) {
  event.preventDefault();
  clearError();
  resetResults();

  if (!state.configured) {
    showError('Save your FFmpeg path before extracting frames.');
    configCard.classList.remove('hidden');
    return;
  }

  const file = state.selectedFile || videoInput.files[0];
  if (!file) {
    showError('Choose a video file first.');
    return;
  }

  if (!(file instanceof File)) {
    showError('The selected item is not a valid browser file. Choose the video again.');
    updateSelectedFile();
    return;
  }

  const validationError = validateForm();
  if (validationError) {
    showError(validationError);
    return;
  }

  setBusy(true);
  setStatus('Uploading video', 'pending');

  try {
    const uploadBody = new FormData();
    uploadBody.append('video', file);
    const uploadData = await request('/api/upload', { method: 'POST', body: uploadBody });
    const upload = uploadData.upload;
    applyServerMetadata(upload.metadata || {});

    setStatus(`Processing ${upload.name}`, 'processing');

    const extractionBody = extractionFormData(upload);
    const extractionData = await request('/api/extractions', { method: 'POST', body: extractionBody });
    state.currentJobId = extractionData.job.id;
    renderJob(extractionData.job);
    await pollJob(extractionData.job.id);
  } catch (error) {
    setStatus('Failed', 'failed');
    showError(error.message);
  } finally {
    setBusy(false);
  }
}

async function pollJob(jobId) {
  let attempts = 0;

  while (attempts < 20) {
    attempts += 1;
    const data = await request(`/api/jobs/${jobId}`);
    renderJob(data.job);

    if (['completed', 'failed'].includes(data.job.status)) {
      return;
    }

    await new Promise((resolve) => setTimeout(resolve, 1200));
  }
}

function renderJob(job) {
  setStatus(statusText(job.status), job.status);

  if (job.command) {
    commandOutput.textContent = job.command;
    copyCommand.disabled = false;
  }

  if (job.error) {
    showError(job.error);
  }

  if (job.status === 'completed') {
    downloadAll.href = `/api/jobs/${job.id}/zip`;
    downloadAll.classList.remove('disabled');
    downloadAll.removeAttribute('aria-disabled');
    renderGallery(job.frames || []);
  }
}

function renderGallery(frames) {
  gallery.classList.remove('empty');
  gallery.innerHTML = '';

  frames.forEach((frame) => {
    const card = document.createElement('article');
    card.className = 'frame-card';

    const image = document.createElement('img');
    image.src = frame.url;
    image.alt = frame.filename;
    image.loading = 'lazy';

    const footer = document.createElement('div');
    footer.className = 'frame-footer';

    const name = document.createElement('span');
    name.textContent = frame.filename;

    const link = document.createElement('a');
    link.href = withQueryParam(frame.url, 'download', '1');
    link.download = frame.filename;
    link.textContent = 'Download';

    footer.append(name, link);
    card.append(image, footer);
    gallery.append(card);
  });
}

function validateForm() {
  const selectedMode = mode.value;
  const timestamp = form.elements.timestamp.value.trim();
  const start = form.elements.start_time.value.trim();
  const end = form.elements.end_time.value.trim();
  const timePattern = /^(?:\d{1,2}:)?[0-5]?\d:[0-5]\d(?:\.\d{1,3})?$|^\d+(?:\.\d{1,3})?$/;

  if (selectedMode === 'single' && !timePattern.test(timestamp)) {
    return 'Enter a valid timestamp, such as 00:01:12.500 or 72.5.';
  }

  if (selectedMode === 'range') {
    if (!timePattern.test(start) || !timePattern.test(end)) {
      return 'Enter valid start and end times.';
    }
    if (toSeconds(end) <= toSeconds(start)) {
      return 'End time must be after start time.';
    }
  }

  return '';
}

function updateModeFields() {
  const selectedMode = mode.value;
  singleFields.classList.toggle('hidden', selectedMode !== 'single');
  rangeFields.classList.toggle('hidden', selectedMode !== 'range');
}

function updateSelectedFile(file = videoInput.files[0]) {
  state.selectedFile = file || null;
  state.currentJobId = null;
  clearError();
  resetResults();
  loadVideoPreview(file);
  setStatus(file ? 'Ready for extraction' : 'Ready', 'idle');
  fileLabel.textContent = file ? `${file.name} (${formatBytes(file.size)})` : 'or choose an MP4, MOV, WEBM, or MKV file';
}

function loadVideoPreview(file) {
  if (state.previewUrl) {
    // Each selected file gets its own browser object URL. Revoke the old one so
    // switching videos a few times does not leak memory.
    URL.revokeObjectURL(state.previewUrl);
    state.previewUrl = '';
  }

  state.videoDuration = 0;
  state.serverMetadata = {};
  state.detectedFps = null;
  resetRangeControls();
  updatePreviewMetadata();

  if (!file) {
    videoPreview.removeAttribute('src');
    videoPreview.load();
    previewPanel.classList.add('hidden');
    return;
  }

  state.previewUrl = URL.createObjectURL(file);
  videoPreview.src = state.previewUrl;
  previewPanel.classList.remove('hidden');
  videoPreview.load();
}

function handleVideoMetadata() {
  if (!Number.isFinite(videoPreview.duration) || videoPreview.duration <= 0) {
    return;
  }

  // The browser gives us duration before the server knows anything about the
  // upload. FPS may get corrected later after FFprobe runs.
  state.videoDuration = videoPreview.duration;
  state.frameStep = estimateFrameStep();
  [rangeStart, rangeEnd].forEach((input) => {
    input.max = String(state.videoDuration);
    input.step = String(state.frameStep);
  });

  rangeStart.value = '0';
  rangeEnd.value = String(state.videoDuration);
  form.elements.start_time.value = formatTimestamp(0);
  form.elements.end_time.value = formatTimestamp(state.videoDuration);
  durationLabel.textContent = formatTimestamp(state.videoDuration);
  updateCurrentTimeLabel();
  updateRangeDisplay();
  updatePreviewMetadata();
}

function seekByFrame(direction) {
  if (!state.videoDuration) {
    return;
  }

  // This is still seeking by time, but using the best frame length we know.
  videoPreview.pause();
  const nextTime = clamp(videoPreview.currentTime + direction * state.frameStep, 0, state.videoDuration);
  videoPreview.currentTime = nextTime;
  updateCurrentTimeLabel();

  if (mode.value === 'single') {
    form.elements.timestamp.value = formatTimestamp(nextTime);
  }
}

function estimateFrameStep() {
  return state.detectedFps ? 1 / state.detectedFps : 1 / 30;
}

function applyServerMetadata(metadata) {
  state.serverMetadata = metadata || {};
  state.detectedFps = Number(metadata.fps) > 0 ? Number(metadata.fps) : null;
  state.frameStep = estimateFrameStep();

  // After upload, FFprobe can give a better FPS than the browser exposes.
  [rangeStart, rangeEnd].forEach((input) => {
    input.step = String(state.frameStep);
  });
  updatePreviewMetadata();
}

function updatePreviewMetadata() {
  const metadata = state.serverMetadata || {};
  const width = Number(metadata.width) || 0;
  const height = Number(metadata.height) || 0;
  const fps = Number(metadata.fps) || 0;

  previewResolution.textContent = width && height ? `${width} x ${height}` : 'Resolution pending';
  previewFps.textContent = fps > 0 ? `${formatFps(fps)} fps` : '30 fps estimate';
  previewCodec.textContent = metadata.codec ? String(metadata.codec).toUpperCase() : 'Codec pending';
}

function handleRangeInput(changedHandle) {
  const minimumGap = Number(rangeStart.step) || 0.1;
  let start = Number(rangeStart.value);
  let end = Number(rangeEnd.value);

  // Keep the two handles from crossing over each other.
  if (changedHandle === 'start' && start >= end) {
    start = Math.max(0, end - minimumGap);
    rangeStart.value = String(start);
  }

  if (changedHandle === 'end' && end <= start) {
    end = Math.min(state.videoDuration, start + minimumGap);
    rangeEnd.value = String(end);
  }

  videoPreview.currentTime = changedHandle === 'start' ? start : end;
  mode.value = 'range';
  updateModeFields();
  updateRangeDisplay();
}

function setRangePoint(point, seconds) {
  if (!state.videoDuration) {
    return;
  }

  if (point === 'start') {
    rangeStart.value = String(Math.min(seconds, Number(rangeEnd.value) - 0.1));
    handleRangeInput('start');
    return;
  }

  rangeEnd.value = String(Math.max(seconds, Number(rangeStart.value) + 0.1));
  handleRangeInput('end');
}

function useCurrentFrameTimestamp() {
  form.elements.timestamp.value = formatTimestamp(videoPreview.currentTime || 0);
  mode.value = 'single';
  updateModeFields();
}

function updateRangeDisplay() {
  const start = Number(rangeStart.value) || 0;
  const end = Number(rangeEnd.value) || 0;
  form.elements.start_time.value = formatTimestamp(start);
  form.elements.end_time.value = formatTimestamp(end);
  selectedRangeLabel.textContent = `${formatTimestamp(start)} - ${formatTimestamp(end)}`;

  const duration = state.videoDuration || 1;
  const left = Math.max(0, Math.min(100, (start / duration) * 100));
  const right = Math.max(0, Math.min(100, (end / duration) * 100));
  rangeFill.style.left = `${left}%`;
  rangeFill.style.width = `${Math.max(0, right - left)}%`;
}

function updateCurrentTimeLabel() {
  currentTimeLabel.textContent = formatTimestamp(videoPreview.currentTime || 0);
}

function resetRangeControls() {
  state.frameStep = 1 / 30;
  [rangeStart, rangeEnd].forEach((input) => {
    input.min = '0';
    input.max = '0';
    input.value = '0';
  });
  durationLabel.textContent = '00:00:00';
  currentTimeLabel.textContent = '00:00:00';
  selectedRangeLabel.textContent = '00:00:00 - 00:00:00';
  rangeFill.style.left = '0%';
  rangeFill.style.width = '0%';
}

function clamp(value, min, max) {
  return Math.min(max, Math.max(min, value));
}

function extractionFormData(upload) {
  const body = new FormData();
  body.append('upload_id', upload.id);
  body.append('extension', upload.extension);
  body.append('mode', mode.value);
  body.append('output_folder', form.elements.output_folder.value.trim());
  body.append('timestamp', form.elements.timestamp.value.trim());
  body.append('start_time', form.elements.start_time.value.trim());
  body.append('end_time', form.elements.end_time.value.trim());

  return body;
}

function resetResults() {
  gallery.className = 'gallery empty';
  gallery.textContent = 'No frames extracted yet.';
  commandOutput.textContent = 'No command run yet.';
  copyCommand.disabled = true;
  downloadAll.href = '#';
  downloadAll.classList.add('disabled');
  downloadAll.setAttribute('aria-disabled', 'true');
}

function setBusy(isBusy) {
  extractButton.disabled = isBusy;
  extractButton.textContent = isBusy ? 'Working...' : 'Extract Frames';
}

function setStatus(title, status) {
  statusTitle.textContent = title;
  statusBadge.textContent = status;
  statusBadge.className = `badge ${status}`;
}

function statusText(status) {
  return {
    pending: 'Queued',
    processing: 'Processing frames',
    completed: 'Frames ready',
    failed: 'Extraction failed',
  }[status] || 'Ready';
}

async function copyGeneratedCommand() {
  await navigator.clipboard.writeText(commandOutput.textContent);
  copyCommand.textContent = 'Copied';
  setTimeout(() => {
    copyCommand.textContent = 'Copy Command';
  }, 1200);
}

async function request(url, options = {}) {
  const response = await fetch(url, options);
  const data = await response.json().catch(() => ({}));

  if (!response.ok) {
    throw new Error(data.error || 'Request failed. Try again.');
  }

  return data;
}

function withQueryParam(url, key, value) {
  const separator = url.includes('?') ? '&' : '?';
  return `${url}${separator}${encodeURIComponent(key)}=${encodeURIComponent(value)}`;
}

function showError(message) {
  errorBox.textContent = message;
  errorBox.classList.remove('hidden');
}

function clearError() {
  errorBox.textContent = '';
  errorBox.classList.add('hidden');
}

function toSeconds(value) {
  if (!value.includes(':')) {
    return Number(value);
  }

  return value
    .split(':')
    .reverse()
    .reduce((total, part, index) => total + Number(part) * 60 ** index, 0);
}

function formatTimestamp(seconds) {
  const safeSeconds = Math.max(0, Number(seconds) || 0);
  const totalMilliseconds = Math.round(safeSeconds * 1000);
  const hours = Math.floor(totalMilliseconds / 3600000);
  const minutes = Math.floor((totalMilliseconds % 3600000) / 60000);
  const wholeSeconds = Math.floor((totalMilliseconds % 60000) / 1000);
  const milliseconds = totalMilliseconds % 1000;
  const base = [hours, minutes, wholeSeconds].map((part) => String(part).padStart(2, '0')).join(':');

  return milliseconds > 0 ? `${base}.${String(milliseconds).padStart(3, '0')}` : base;
}

function formatBytes(bytes) {
  if (bytes < 1024) {
    return `${bytes} B`;
  }

  const units = ['KB', 'MB', 'GB'];
  let value = bytes / 1024;
  let unit = units.shift();
  while (value >= 1024 && units.length > 0) {
    value /= 1024;
    unit = units.shift();
  }

  return `${value.toFixed(1)} ${unit}`;
}

function formatFps(fps) {
  return Number.isInteger(fps) ? String(fps) : fps.toFixed(3).replace(/0+$/, '').replace(/\.$/, '');
}
