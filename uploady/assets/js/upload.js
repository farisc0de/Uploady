const uploader = document.querySelector("[data-uploader]");
const { url, deleteUrl, extensions } = uploader.dataset;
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

  copyAll.hidden = links.length < 2;
  copyAll.dataset.copy = links.join("\n");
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
      upload(item);
    }
  }
}

function upload({ file, row }) {
  const request = new XMLHttpRequest();
  const progress = row.querySelector("progress");
  const cancel = row.querySelector("[data-cancel]");
  const data = new FormData();
  data.append("csrf", document.getElementById("csrf").value);
  data.append("file", file);

  const stop = () => request.abort();
  cancel.addEventListener("click", stop);
  running++;
  progress.value = 0;
  setState(row, "uploading", `0% · ${formatSize(file.size)}`);

  request.upload.addEventListener("progress", ({ loaded, total }) => {
    const percent = Math.floor((loaded / total) * 100);

    progress.value = percent;
    setState(row, "uploading", percent < 100 ? `${percent}% · ${formatSize(file.size)}` : uploadTexts.upload_checking);
  });

  request.addEventListener("load", () => {
    let response = {};

    try {
      response = JSON.parse(request.responseText);
    } catch {
      // For example the login page, if the session has expired
    }

    if (request.status === 200 && response.downloadlink) {
      updateStorage(response.storage);
      finish(row, response);
    } else {
      setState(row, "failed", response.error || uploadTexts.upload_failed);
    }
  });
  request.addEventListener("error", () => setState(row, "failed", uploadTexts.upload_failed));
  request.addEventListener("abort", () => row.remove());
  request.addEventListener("loadend", () => {
    cancel.removeEventListener("click", stop);
    running--;
    updateCopyAll();
    next();
  });

  request.open("POST", url);
  request.send(data);
}

function finish(row, response) {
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
