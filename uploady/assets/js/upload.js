const uploader = document.querySelector("[data-uploader]");
const { url, partUrl, partSize, deleteUrl, extensions, request: requestCode } = uploader.dataset;
const maxSize = Number(uploader.dataset.maxSize);
const allowed = extensions.split(",");
const fileInput = uploader.querySelector("input[type=file]");
const list = uploader.querySelector("[data-list]");
const template = uploader.querySelector("template");
const copyAll = uploader.querySelector("[data-copy-all]");

// More uploads at once would only make every one of them slower
const PARALLEL_UPLOADS = 3;
const waiting = [];
let running = 0;

// The free storage, or null if there is no limit
let free = uploader.dataset.free === "" ? null : Number(uploader.dataset.free);

function formatSize(bytes) {
  const units = ["B", "KB", "MB", "GB"];
  const unit = Math.min(units.length - 1, Math.floor(Math.log2(bytes || 1) / 10));

  return `${(bytes / 1024 ** unit).toFixed(unit ? 1 : 0)} ${units[unit]}`;
}

function setState(row, state, text) {
  row.dataset.state = state;
  row.querySelector("[data-status]").textContent = text;
}

// The server sends the used storage after every change
function updateStorage(storage) {
  const meter = uploader.querySelector("[data-storage]");

  free = storage?.free ?? null;

  if (meter && storage) {
    meter.querySelector("[data-storage-text]").textContent = storage.text;
    meter.querySelector("progress").value = storage.percent;
    meter.dataset.full = storage.percent >= 90 ? "1" : "";
  }
}

function updateCopyAll() {
  const links = [...list.querySelectorAll('[data-state="done"] [data-copy]')].map((button) => button.dataset.copy);

  // People who send files with a link do not get links
  if (copyAll) {
    copyAll.hidden = links.length < 2;
    copyAll.dataset.copy = links.join("\n");
  }
}

function add(file) {
  const row = template.content.cloneNode(true).firstElementChild;
  const extension = file.name.split(".").pop().toLowerCase();

  row.querySelector("[data-name]").textContent = file.name;
  row.querySelector("progress").setAttribute("aria-label", file.name);
  list.prepend(row);
  uploader.classList.add("has-files");

  if (/^image\/(png|jpeg|gif|webp|avif|bmp)$/.test(file.type)) {
    const image = document.createElement("img");
    image.alt = "";
    image.src = URL.createObjectURL(file);
    image.addEventListener("load", () => URL.revokeObjectURL(image.src));
    row.querySelector("[data-icon]").replaceChildren(image);
  }

  row.querySelector("[data-close]").addEventListener("click", () => {
    row.remove();
    updateCopyAll();
  });

  // The server checks this too, but only after the whole file is uploaded
  if (!allowed.includes(extension)) {
    setState(row, "rejected", uploadTexts.file_type_is_not_allowed);
  } else if (file.size > maxSize) {
    setState(row, "rejected", `${uploadTexts.file_is_too_large} (${formatSize(file.size)} / ${formatSize(maxSize)})`);
  } else {
    const start = () => {
      setState(row, "waiting", uploadTexts.upload_waiting);
      waiting.push({ file, row });
      next();
    };

    // This always asks the server, because files can be deleted in another tab
    row.querySelector("[data-retry]").addEventListener("click", start);

    if (free !== null && file.size > free) {
      setState(row, "failed", uploadTexts.storage_full.replace("{free}", formatSize(free)));
    } else {
      start();
    }
  }
}

function next() {
  while (running < PARALLEL_UPLOADS && waiting.length) {
    const item = waiting.shift();

    // It can be removed while it waits
    if (item.row.isConnected) {
      void upload(item);
    }
  }
}

// Unfinished uploads, so they can go on after the page was closed
const saved = {
  key: "uploady-uploads",
  read() {
    try {
      const uploads = Object.entries(JSON.parse(localStorage.getItem(this.key)) ?? {});

      // The server deletes them after a day
      return Object.fromEntries(uploads.filter(([, { time }]) => time > Date.now() - 24 * 3600 * 1000));
    } catch {
      return {};
    }
  },
  name: (file) => `${file.name}|${file.size}|${file.lastModified}`,
  get(file) {
    return this.read()[this.name(file)]?.id ?? "";
  },
  set(file, id) {
    const uploads = this.read();

    delete uploads[this.name(file)];

    if (id) {
      uploads[this.name(file)] = { id, time: Date.now() };
    }

    try {
      localStorage.setItem(this.key, JSON.stringify(uploads));
    } catch {
      // The upload also works without it
    }
  },
};

// The status is 0 if there is no answer
function send(address, fields, signal, onProgress = () => {}) {
  return new Promise((resolve, reject) => {
    const request = new XMLHttpRequest();
    const data = new FormData();
    const stop = () => request.abort();

    data.append("csrf", document.getElementById("csrf").value);

    if (requestCode) {
      data.append("request", requestCode);
      data.append("sender", uploader.querySelector("[data-sender]").value);
    }

    Object.entries(fields).forEach(([name, value]) => data.append(name, value));

    request.upload.addEventListener("progress", ({ loaded, total }) => onProgress(loaded / total));
    request.addEventListener("abort", () => reject(new DOMException("", "AbortError")));
    request.addEventListener("load", () => {
      let answer = {};

      try {
        answer = JSON.parse(request.responseText) ?? {};
      } catch {
        // For example the login page, if the session has expired
      }

      resolve({ ...answer, status: request.status });
    });
    request.addEventListener("error", () => resolve({ status: 0 }));
    request.addEventListener("loadend", () => signal.removeEventListener("abort", stop));

    if (signal.aborted) {
      reject(new DOMException("", "AbortError"));
      return;
    }

    signal.addEventListener("abort", stop);
    request.open("POST", address);
    request.send(data);
  });
}

function pause(seconds, signal) {
  return new Promise((resolve, reject) => {
    const end = () => {
      clearTimeout(timer);
      window.removeEventListener("online", end);
      signal.removeEventListener("abort", end);
      signal.aborted ? reject(new DOMException("", "AbortError")) : resolve();
    };
    const timer = setTimeout(end, seconds * 1000);

    window.addEventListener("online", end);
    signal.addEventListener("abort", end);
  });
}

// Try again if the connection or the server fails for a moment
async function sendUntilAnswered(row, signal, action) {
  for (let i = 0; ; i++) {
    const answer = await action();
    const isAnswered = answer.status > 0 && answer.status < 500 && answer.status !== 429;

    if (isAnswered || i >= (answer.status ? 5 : 20)) {
      return answer;
    }

    setState(row, "uploading", uploadTexts.upload_reconnecting);
    await pause(Math.min(30, 2 ** i), signal);
  }
}

async function uploadInParts(file, row, signal, showProgress) {
  const post = (fields, onProgress) => send(partUrl, fields, signal, onProgress);
  const start = () =>
    sendUntilAnswered(row, signal, () => post({ step: "start", name: file.name, size: file.size, resume: saved.get(file) }));
  let largest = Number(partSize);
  let size = largest;
  let arrived = 0;
  let problems = 0;
  let upload = await start();

  if (!upload.id) {
    return upload;
  }

  const { id } = upload;
  saved.set(file, id);
  let { offset } = upload;

  for (;;) {
    while (offset < file.size) {
      showProgress(offset);

      const answer = await sendUntilAnswered(row, signal, async () => {
        const part = file.slice(offset, offset + size);
        const result = await post({ step: "send", id, offset, part }, (done) => showProgress(offset + done * part.size));

        // Some servers close the connection if a part is too large for them, and slow
        // connections lose less with smaller ones
        if (result.status === 0) {
          size = Math.min(size, Math.max(256 * 1024, Math.floor(size / 2)));
          arrived = 0;
        }

        return result;
      });

      if (answer.status === 413 && size > 64 * 1024) {
        largest = size = Math.floor(size / 2);
      } else if (answer.offset === undefined || (answer.offset === offset && ++problems > 5)) {
        // The next attempt starts from the beginning if the server does not know the upload
        return answer.offset === undefined ? answer : {};
      } else {
        offset = answer.offset;

        // The connection is good again
        if (++arrived % 5 === 0) {
          size = Math.min(largest, size * 2);
        }
      }
    }

    setState(row, "uploading", uploadTexts.upload_checking);

    const answer = await sendUntilAnswered(row, signal, () => post({ step: "finish", id }));

    if (answer.status === 202) {
      await pause(3, signal);
    } else if (answer.status === 409 && ++problems <= 5) {
      offset = answer.offset;
    } else {
      return answer;
    }
  }
}

async function upload({ file, row }) {
  const progress = row.querySelector("progress");
  const cancel = row.querySelector("[data-cancel]");
  const controller = new AbortController();
  const { signal } = controller;
  const stop = () => controller.abort();
  const showProgress = (bytes) => {
    const percent = Math.min(100, Math.floor((bytes / file.size) * 100));

    progress.value = percent;
    setState(row, "uploading", percent < 100 ? `${percent}% · ${formatSize(file.size)}` : uploadTexts.upload_checking);
  };

  cancel.addEventListener("click", stop);
  running++;
  showProgress(0);

  try {
    // One request is faster for small files
    const isSmall = url && (!partUrl || file.size <= 1024 * 1024);
    let answer = isSmall ? await send(url, { file }, signal, (done) => showProgress(done * file.size)) : null;

    if (!answer || (answer.status === 413 && partUrl)) {
      answer = await uploadInParts(file, row, signal, showProgress);
    }

    if (answer.status === 200 && answer.filename) {
      saved.set(file, null);
      updateStorage(answer.storage);
      finish(row, answer);
    } else {
      setState(row, "failed", answer.error || uploadTexts.upload_failed);
    }
  } catch (error) {
    if (error.name !== "AbortError") {
      // For example if the file was changed or deleted during the upload
      setState(row, "failed", uploadTexts.upload_failed);
    } else {
      const id = saved.get(file);

      row.remove();
      saved.set(file, null);

      if (id) {
        // The server also deletes it after a day
        void send(partUrl, { step: "cancel", id }, new AbortController().signal);
      }
    }
  } finally {
    cancel.removeEventListener("click", stop);
    running--;
    updateCopyAll();
    next();
  }
}

function finish(row, response) {
  if (requestCode) {
    setState(row, "done", `${uploadTexts.request_sent} · ${response.filesize}`);
    return;
  }

  const link = row.querySelector("[data-link]");

  link.href = link.textContent = response.shortlink;
  row.querySelector("[data-copy]").dataset.copy = response.shortlink;
  row.querySelector("[data-settings]").href = response.editlink;

  // It is missing if sharing is turned off
  const share = row.querySelector("[data-share]");

  if (share) {
    share.dataset.share = response.shortlink;
    share.dataset.shareTitle = response.filename;
  }

  setState(row, "done", response.filesize);

  row.querySelector("[data-delete]").addEventListener("click", async ({ currentTarget }) => {
    currentTarget.disabled = true;

    try {
      const result = await fetch(deleteUrl, {
        method: "POST",
        body: new URLSearchParams({
          file_id: response.file_id,
          csrf: document.getElementById("csrf").value,
        }),
      });

      if (!result.ok) {
        throw new Error();
      }

      updateStorage((await result.json()).storage);

      row.remove();
      updateCopyAll();
    } catch {
      currentTarget.disabled = false;
      row.querySelector("[data-status]").textContent = uploadTexts.file_deleted_failed;
    }
  });
}

fileInput.addEventListener("change", () => {
  [...fileInput.files].forEach(add);
  // The same file can be selected again
  fileInput.value = "";
});

// Files can be dropped anywhere on the page
let depth = 0;
const hasFiles = (event) => event.dataTransfer?.types.includes("Files");

document.addEventListener("dragenter", (event) => {
  if (hasFiles(event)) {
    depth++;
    uploader.classList.add("is-dragging");
  }
});
document.addEventListener("dragleave", (event) => {
  if (hasFiles(event) && --depth <= 0) {
    depth = 0;
    uploader.classList.remove("is-dragging");
  }
});
document.addEventListener("dragover", (event) => hasFiles(event) && event.preventDefault());
document.addEventListener("drop", (event) => {
  if (hasFiles(event)) {
    event.preventDefault();
    depth = 0;
    uploader.classList.remove("is-dragging");
    [...event.dataTransfer.files].forEach(add);
  }
});

document.addEventListener("paste", (event) => {
  [...event.clipboardData.files].forEach(add);
});

window.addEventListener("beforeunload", (event) => {
  if (running) {
    event.preventDefault();
  }
});
