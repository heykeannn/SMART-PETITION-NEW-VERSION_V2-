/** Real XHR byte progress and server-processing feedback for evidence uploads. */
(() => {
    "use strict";

    if (typeof window.FormData !== "function" || typeof window.XMLHttpRequest !== "function") return;

    const MAX_FILE_SIZE = 5 * 1024 * 1024;
    const ALLOWED_MIME = new Set(["application/pdf", "image/jpeg", "image/png"]);
    const ALLOWED_EXTENSION = /\.(pdf|jpe?g|png)$/i;
    const SPEED_WINDOW_MS = 6000;
    const SPEED_SMOOTHING = 0.35;
    const MIN_SPEED_SAMPLE_MS = 400;
    const PAINT_INTERVAL_MS = 90;

    function formatBytes(bytes) {
        const value = Number(bytes);
        if (!Number.isFinite(value) || value < 0) return "0 B";
        if (value < 1024) return `${Math.round(value)} B`;
        if (value < 1024 * 1024) return `${(value / 1024).toFixed(value < 10 * 1024 ? 1 : 0)} KB`;
        return `${(value / (1024 * 1024)).toFixed(1)} MB`;
    }

    function formatDuration(seconds) {
        if (!Number.isFinite(seconds) || seconds <= 0) return "Finishing...";
        if (seconds < 1) return "less than a second";
        const rounded = Math.max(1, Math.ceil(seconds));
        if (rounded < 60) return `~${rounded} second${rounded === 1 ? "" : "s"}`;
        const minutes = Math.floor(rounded / 60);
        const remainder = rounded % 60;
        return `~${minutes} min${minutes === 1 ? "" : "s"}${remainder ? ` ${remainder} sec` : ""}`;
    }

    function safeRedirect(value) {
        if (typeof value !== "string" || value === "") return null;
        try {
            const target = new URL(value, window.location.origin);
            if (target.origin !== window.location.origin) return null;
            return target.pathname + target.search + target.hash;
        } catch (_) {
            return null;
        }
    }

    function validateFile(file) {
        if (!file) return "Choose a PDF, JPG, or PNG evidence file up to 5 MB.";
        if (file.size <= 0) return "The selected file is empty. Choose another file.";
        if (file.size > MAX_FILE_SIZE) return "The selected file is larger than 5 MB. Choose a smaller PDF, JPG, or PNG file.";
        const typeAllowed = file.type ? ALLOWED_MIME.has(file.type) : true;
        if (!typeAllowed) return "Only PDF, JPG, or PNG evidence files are allowed.";
        if (!ALLOWED_EXTENSION.test(file.name || "")) return "Only PDF, JPG, or PNG evidence files are allowed.";
        return "";
    }

    class UploadProgress {
        constructor(host, config) {
            this.host = host;
            this.config = config;
            this.busy = false;
            this.finished = false;
            this.xhr = null;
            this.samples = [];
            this.smoothedSpeed = 0;
            this.lastLoaded = 0;
            this.lastPaintAt = 0;
            this.total = 0;
            this.redirectTimer = null;
            this.build();
        }

        build() {
            this.panel = document.createElement("div");
            this.panel.className = "upload_progress";
            this.panel.hidden = true;
            this.panel.dataset.state = "ready";
            this.panel.setAttribute("role", "group");
            this.panel.setAttribute("aria-label", this.config.label || "Upload progress");
            this.panel.innerHTML = `
                <div class="upload_progress_header">
                    <div class="upload_file_meta">
                        <strong class="upload_file_name">Selected file</strong>
                        <span class="upload_file_size"></span>
                    </div>
                    <span class="upload_percent" aria-hidden="true">0%</span>
                </div>
                <div class="upload_progress_track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                    <span class="upload_progress_fill"></span>
                </div>
                <div class="upload_progress_stats">
                    <span class="upload_bytes">0 B / 0 B</span>
                    <span class="upload_eta">Estimated time left: Calculating...</span>
                </div>
                <div class="upload_progress_status">
                    <span class="upload_state" role="status" aria-live="polite">Ready to upload</span>
                    <span class="upload_actions">
                        <button type="button" class="upload_cancel" hidden>Cancel upload</button>
                        <button type="button" class="upload_retry" hidden>Retry upload</button>
                    </span>
                </div>
                <p class="upload_error" role="alert" hidden></p>`;
            this.host.append(this.panel);

            this.refs = {
                fileName: this.panel.querySelector(".upload_file_name"),
                fileSize: this.panel.querySelector(".upload_file_size"),
                percent: this.panel.querySelector(".upload_percent"),
                track: this.panel.querySelector(".upload_progress_track"),
                fill: this.panel.querySelector(".upload_progress_fill"),
                bytes: this.panel.querySelector(".upload_bytes"),
                eta: this.panel.querySelector(".upload_eta"),
                state: this.panel.querySelector(".upload_state"),
                cancel: this.panel.querySelector(".upload_cancel"),
                retry: this.panel.querySelector(".upload_retry"),
                error: this.panel.querySelector(".upload_error"),
            };

            this.refs.cancel.addEventListener("click", () => this.cancel());
            this.refs.retry.addEventListener("click", () => {
                if (!this.busy) this.config.onRetry?.();
            });
        }

        reset(file) {
            if (this.busy) return;
            this.finished = false;
            this.samples = [];
            this.smoothedSpeed = 0;
            this.lastLoaded = 0;
            this.total = file ? file.size : 0;
            this.requestTotal = 0;
            this.lastPaintAt = 0;
            clearTimeout(this.redirectTimer);
            this.panel.hidden = !file;
            this.panel.dataset.state = "ready";
            this.panel.classList.remove("upload_indeterminate");
            this.refs.error.hidden = true;
            this.refs.error.textContent = "";
            this.refs.retry.hidden = true;
            this.refs.cancel.hidden = true;
            this.refs.state.textContent = "Ready to upload";
            this.refs.percent.textContent = "0%";
            this.refs.fill.style.width = "0%";
            this.refs.track.setAttribute("aria-valuenow", "0");
            this.refs.track.removeAttribute("aria-valuetext");
            this.refs.bytes.textContent = "Request: ready to upload";
            this.refs.eta.textContent = "Estimated time left: Calculating...";
            if (!file) return;
            this.refs.fileName.textContent = file.name || "Selected file";
            this.refs.fileName.title = file.name || "";
            this.refs.fileSize.textContent = formatBytes(file.size);
        }

        setState(state, message) {
            this.panel.dataset.state = state;
            const labels = {
                ready: "Ready to upload",
                uploading: "Uploading proof...",
                processing: "Upload complete. Reading screenshot and extracting academic information...",
                success: "Upload successful.",
                extraction_completed: "Extraction completed — pending academic review.",
                failed: "Upload failed.",
                cancelled: "Upload cancelled.",
            };
            this.refs.state.textContent = message || labels[state] || state;
            this.refs.cancel.hidden = !(state === "uploading" || state === "processing");
            this.refs.retry.hidden = !this.config.onRetry || (state !== "failed" && state !== "cancelled");
        }

        setBusy(busy) {
            if (this.busy === busy) return;
            this.busy = busy;
            this.config.onBusy?.(busy);
        }

        recordSample(loaded, now) {
            if (loaded < this.lastLoaded) {
                this.samples = [];
                this.smoothedSpeed = 0;
            }
            if (!this.samples.length || loaded > this.samples[this.samples.length - 1].loaded) {
                this.samples.push({ at: now, loaded });
                const cutoff = now - SPEED_WINDOW_MS;
                while (this.samples.length > 2 && this.samples[0].at < cutoff) this.samples.shift();
            }
            this.lastLoaded = loaded;
            const first = this.samples[0];
            const last = this.samples[this.samples.length - 1];
            const elapsedMs = last.at - first.at;
            const movedBytes = last.loaded - first.loaded;
            if (this.samples.length < 2 || elapsedMs < MIN_SPEED_SAMPLE_MS || movedBytes <= 0) return;
            const instantSpeed = movedBytes / (elapsedMs / 1000);
            this.smoothedSpeed = Number.isFinite(instantSpeed) && instantSpeed > 0
                ? SPEED_SMOOTHING * instantSpeed + (1 - SPEED_SMOOTHING) * this.smoothedSpeed
                : this.smoothedSpeed;
        }

        estimatedRemaining(total, loaded) {
            if (!(total > 0) || loaded >= total) return "Finishing...";
            if (!(this.smoothedSpeed > 0) || !Number.isFinite(this.smoothedSpeed)) return "Calculating...";
            const remainingBytes = total - loaded;
            const seconds = remainingBytes / this.smoothedSpeed;
            if (!Number.isFinite(seconds) || seconds < 0) return "Calculating...";
            return formatDuration(seconds);
        }

        paint(loaded, total) {
            const now = performance.now();
            if (now - this.lastPaintAt < PAINT_INTERVAL_MS && loaded < total) return;
            this.lastPaintAt = now;

            const knownTotal = Number.isFinite(total) && total > 0;
            this.total = knownTotal ? total : this.total;
            if (knownTotal) this.requestTotal = total;

            if (!knownTotal) {
                this.panel.classList.add("upload_indeterminate");
                this.refs.percent.textContent = "—";
                this.refs.track.removeAttribute("aria-valuenow");
                this.refs.bytes.textContent = `Request: ${formatBytes(loaded)} uploaded`;
                this.refs.eta.textContent = "Estimated time left: Calculating...";
                this.refs.state.textContent = "Uploading proof...";
                return;
            }

            this.panel.classList.remove("upload_indeterminate");
            const percent = loaded >= total ? 100 : Math.min(99, Math.floor((loaded / total) * 100));
            this.refs.percent.textContent = `${percent}%`;
            this.refs.fill.style.width = `${percent}%`;
            this.refs.track.setAttribute("aria-valuenow", String(percent));
            this.refs.track.setAttribute("aria-valuetext", `${percent}% — ${formatBytes(loaded)} of ${formatBytes(total)}`);
            this.refs.bytes.textContent = `Request: ${formatBytes(loaded)} / ${formatBytes(total)}`;
            if (percent >= 100) {
                this.refs.eta.textContent = "Estimated time left: Finishing upload...";
            } else {
                this.refs.eta.textContent = `Estimated time left: ${this.estimatedRemaining(total, loaded)}`;
            }
        }

        showProcessing() {
            this.refs.percent.textContent = "100%";
            this.refs.fill.style.width = "100%";
            this.refs.track.setAttribute("aria-valuenow", "100");
            this.refs.track.removeAttribute("aria-valuetext");
            this.panel.classList.remove("upload_indeterminate");
            this.refs.bytes.textContent = this.requestTotal > 0 ? `Request: ${formatBytes(this.requestTotal)} / ${formatBytes(this.requestTotal)}` : "Request uploaded";
            this.refs.eta.textContent = "Estimated time left: Processing on server...";
            this.setState("processing", this.config.processingMessage || "Upload complete. Processing your file...");
        }

        fail(message, payload = null, status = 0) {
            this.finished = true;
            this.setBusy(false);
            this.refs.error.textContent = message || "The upload could not be completed. Please try again.";
            this.refs.error.hidden = false;
            this.refs.eta.textContent = "Estimated time left: Not available";
            this.setState("failed");
            this.config.onFailure?.(message, payload, status);
        }

        succeed(payload) {
            this.finished = true;
            this.refs.percent.textContent = "100%";
            this.refs.fill.style.width = "100%";
            this.refs.track.setAttribute("aria-valuenow", "100");
            this.refs.track.removeAttribute("aria-valuetext");
            this.panel.classList.remove("upload_indeterminate");
            this.refs.bytes.textContent = this.requestTotal > 0 ? `Request: ${formatBytes(this.requestTotal)} / ${formatBytes(this.requestTotal)}` : "Request uploaded";
            this.refs.eta.textContent = "Estimated time left: Complete";
            this.setState(this.config.successState || "success", this.config.successMessage || payload.message);
            const redirect = this.config.allowRedirect ? safeRedirect(payload.redirect) : null;
            if (redirect) {
                this.redirectTimer = setTimeout(() => window.location.assign(redirect), 900);
            } else {
                this.setBusy(false);
                this.config.onSuccess?.(payload);
            }
        }

        cancel() {
            if (!this.busy || !this.xhr) return;
            this.xhr.abort();
        }

        start(file, data) {
            if (this.busy) return;
            this.reset(file);
            this.panel.hidden = false;
            const problem = validateFile(file);
            if (problem) {
                this.fail(problem);
                this.refs.retry.hidden = true;
                return;
            }

            this.setState("uploading");
            this.setBusy(true);

            const xhr = new XMLHttpRequest();
            this.xhr = xhr;
            let sawProcessing = false;
            const markProcessing = () => {
                if (sawProcessing || this.finished) return;
                sawProcessing = true;
                this.showProcessing();
            };

            xhr.open("POST", this.config.url, true);
            xhr.setRequestHeader("X-Requested-With", "XMLHttpRequest");
            xhr.setRequestHeader("Accept", "application/json");
            xhr.responseType = "text";
            xhr.timeout = 300000;

            xhr.upload.addEventListener("progress", (event) => {
                if (this.xhr !== xhr) return;
                if (event.lengthComputable && event.total > 0) {
                    this.recordSample(event.loaded, performance.now());
                    this.paint(event.loaded, event.total);
                } else {
                    this.paint(event.loaded, 0);
                }
            });

            xhr.upload.addEventListener("load", markProcessing);

            xhr.addEventListener("load", () => {
                if (this.xhr !== xhr) return;
                markProcessing();
                let payload = null;
                try { payload = JSON.parse(xhr.responseText || "null"); } catch (_) { payload = null; }
                if (xhr.status === 419) {
                    this.fail("Your form expired. Reload the page and sign in again, then retry the upload.");
                    return;
                }
                if (xhr.status === 0) {
                    this.fail("The server did not respond. Check your connection and try again.");
                    return;
                }
                if (xhr.status >= 200 && xhr.status < 300 && payload?.ok === true) {
                    this.succeed(payload);
                    return;
                }
                if (payload && typeof payload.message === "string" && payload.message.trim() !== "") {
                    this.fail(payload.message, payload, xhr.status);
                    return;
                }
                if (xhr.status === 401 || xhr.status === 403) {
                    this.fail("Your session is no longer authorized. Sign in again and retry the upload.");
                    return;
                }
                if (xhr.status === 503) {
                    this.fail("The service is temporarily unavailable. Please try again shortly.");
                    return;
                }
                if (xhr.status >= 200 && xhr.status < 300) {
                    this.fail("The server returned an unexpected response. Your session may have expired; sign in again before retrying.");
                    return;
                }
                this.fail(`The upload was rejected by the server (HTTP ${xhr.status}). Please check the file and try again.`);
            });

            xhr.addEventListener("error", () => {
                if (this.xhr !== xhr) return;
                this.fail("The connection was interrupted before the upload finished. Check your network and try again.");
            });

            xhr.addEventListener("timeout", () => {
                if (this.xhr !== xhr) return;
                this.fail("The upload timed out. Check your connection and try again.");
            });

            xhr.addEventListener("abort", () => {
                if (this.xhr !== xhr) return;
                this.finished = true;
                this.setBusy(false);
                this.refs.eta.textContent = "Estimated time left: Cancelled";
                this.refs.error.textContent = this.config.cancelMessage || "Upload cancelled. If the file was already received, the server may still finish processing it.";
                this.refs.error.hidden = false;
                this.setState("cancelled");
                this.config.onCancel?.();
            });

            xhr.send(data);
        }
    }

    window.UploadProgress = UploadProgress;
})();
