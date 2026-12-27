// Filters are applied as soon as they are changed
document.querySelectorAll("[data-auto-submit]").forEach((field) => {
  field.addEventListener("change", () => field.form.requestSubmit());
});

// Select rows and show what can be done with them
document.querySelectorAll("[data-table]").forEach((table) => {
  const all = table.querySelector(".check-all");

  // There are no rows if nothing was found
  if (!all) {
    return;
  }

  const rows = [...table.querySelectorAll(".row-check:not(:disabled)")];
  const bar = table.querySelector("[data-selection]");

  const update = () => {
    const count = rows.filter((row) => row.checked).length;

    all.checked = count > 0 && count === rows.length;
    all.indeterminate = count > 0 && count < rows.length;
    bar.hidden = count === 0;
    bar.querySelector("[data-count]").textContent = count;
  };

  all.addEventListener("change", () => {
    rows.forEach((row) => (row.checked = all.checked));
    update();
  });
  rows.forEach((row) => row.addEventListener("change", update));

  // Enter would press the first button of the form, which can delete the rows without a
  // question
  [all, ...rows].forEach((box) =>
    box.addEventListener("keydown", (event) => {
      if (event.key === "Enter") {
        event.preventDefault();
      }
    })
  );

  // The browser can restore the selection after going back
  window.addEventListener("pageshow", update);

  // Delete a single row from its menu
  table.querySelectorAll("[data-only]").forEach((button) => {
    button.addEventListener("click", () => {
      rows.forEach((row) => (row.checked = row.value === button.dataset.only));
      update();
    });
  });
});

// Browsers only allow the clipboard on HTTPS websites, so there is a second way
async function copyText(text) {
  try {
    await navigator.clipboard.writeText(text);
  } catch {
    const field = document.createElement("textarea");
    field.value = text;
    field.style.position = "fixed";
    field.style.opacity = "0";
    document.body.append(field);
    field.select();
    document.execCommand("copy");
    field.remove();
  }
}

// Buttons with data-copy copy this text, or the value of the field with this id.
// Uploads are added later, so the event is on the document
document.addEventListener("click", async (event) => {
  const button = event.target.closest("[data-copy], [data-copy-from]");

  if (!button || button.dataset.busy) {
    return;
  }

  const { copy, copyFrom, copied } = button.dataset;
  const label = button.querySelector("[data-label]");
  const icon = button.querySelector(".bi");
  const text = label.textContent;

  await copyText(copy ?? document.getElementById(copyFrom).value);

  button.dataset.busy = "1";
  label.textContent = copied;
  icon.classList.replace("bi-link-45deg", "bi-check-lg");
  icon.classList.replace("bi-copy", "bi-check-lg");

  setTimeout(() => {
    delete button.dataset.busy;
    label.textContent = text;
    icon.classList.replace("bi-check-lg", copyFrom ? "bi-copy" : "bi-link-45deg");
  }, 2000);
});

// Share buttons open the menu of the device, or a dialog if the browser has none
document.addEventListener("click", async (event) => {
  const button = event.target.closest("[data-share]");

  if (!button) {
    return;
  }

  const { share: link, shareTitle: name } = button.dataset;

  if (navigator.share) {
    try {
      await navigator.share({ url: link, ...(name && { title: name }) });
      return;
    } catch (error) {
      // The visitor closed the menu
      if (error.name === "AbortError") {
        return;
      }
    }
  }

  const dialog = document.getElementById("share-dialog");
  const text = name || dialog.dataset.defaultText;
  const values = { "{link}": link, "{text}": text };

  dialog.querySelector("[data-share-name]").textContent = name;
  dialog.querySelector("#share-link").value = link;
  dialog.querySelectorAll("[data-share-url]").forEach((target) => {
    const url = target.dataset.shareUrl.replace(/\{\w+\}/g, (key) => encodeURIComponent(values[key]));

    // The address is not in the link, because Google Analytics records clicks on links to
    // other websites
    target.onclick = (event) => {
      event.preventDefault();

      if (url.startsWith("mailto:")) {
        location.href = url;
      } else {
        window.open(url, "_blank", "noopener,noreferrer");
      }
    };
  });

  bootstrap.Modal.getOrCreateInstance(dialog).show();
});

document.querySelectorAll("[data-show-password]").forEach((button) => {
  const field = document.getElementById(button.getAttribute("aria-controls"));
  const { showPassword, hidePassword } = button.dataset;

  button.addEventListener("click", () => {
    const isHidden = field.type === "password";

    field.type = isHidden ? "text" : "password";
    button.querySelector(".bi").className = `bi bi-eye${isHidden ? "-slash" : ""}`;
    button.querySelector("span").textContent = isHidden ? hidePassword : showPassword;
  });
});

// Phones and some browsers can't show PDF files inside of a page. They keep the button
// that opens the file
document.querySelectorAll("[data-pdf]").forEach((view) => {
  if (navigator.pdfViewerEnabled === false || window.innerWidth < 768) {
    return;
  }

  const frame = document.createElement("iframe");
  frame.src = view.dataset.pdf;
  frame.title = view.dataset.title;
  view.replaceChildren(frame);
  view.classList.add("has-pdf");
});

// Show how strong a new password is
document.querySelectorAll("[data-strength]").forEach((meter) => {
  const field = document.getElementById(meter.dataset.strength);
  const texts = JSON.parse(meter.dataset.texts);

  field.addEventListener("input", () => {
    const { value } = field;
    const score = [value.length >= 8, /[a-z]/.test(value), /[A-Z]/.test(value), /[^a-zA-Z]/.test(value)]
      .filter(Boolean).length;

    meter.dataset.score = value ? score : 0;
    meter.querySelector("[data-text]").textContent = value ? texts[score - 1] : "";
  });
});

// Two fields that need the same value
document.querySelectorAll("[data-same-as]").forEach((field) => {
  const other = document.getElementById(field.dataset.sameAs);
  const check = () =>
    field.setCustomValidity(field.value === other.value ? "" : field.dataset.error);

  field.addEventListener("input", check);
  other.addEventListener("input", check);
});

// Ask before the form is sent. The question belongs to the form or to one of its buttons
document.addEventListener("submit", (event) => {
  const question = event.submitter?.dataset.confirm ?? event.target.dataset.confirm;

  if (question && !window.confirm(question)) {
    event.preventDefault();
  }
});

// Tags that were used before can be added and removed with one click
document.querySelectorAll("[data-tag-suggestions]").forEach((list) => {
  const field = document.getElementById(list.dataset.tagSuggestions);
  const buttons = [...list.querySelectorAll("button")];
  const read = () => field.value.split(/[,،]/).map((tag) => tag.trim()).filter(Boolean);
  const isSame = (a, b) => a.toLowerCase() === b.toLowerCase();

  const update = () => {
    const tags = read();

    buttons.forEach((button) =>
      button.setAttribute("aria-pressed", tags.some((tag) => isSame(tag, button.textContent)))
    );
  };

  buttons.forEach((button) => {
    button.addEventListener("click", () => {
      const tags = read();
      const others = tags.filter((tag) => !isSame(tag, button.textContent));

      field.value = (others.length < tags.length ? others : [...tags, button.textContent]).join(", ");
      update();
    });
  });

  field.addEventListener("input", update);
  list.hidden = false;
  update();
});

// Hide items that do not contain the text
document.querySelectorAll("[data-filter-items]").forEach((filter) => {
  const items = [...document.querySelectorAll(filter.dataset.filterItems)];

  filter.addEventListener("input", () => {
    const text = filter.value.trim().toLowerCase().replace(/^\./, "");

    items.forEach((item) => (item.hidden = !item.textContent.toLowerCase().includes(text)));
    document.querySelectorAll("[data-filter-group]").forEach((group) => {
      group.hidden = !group.querySelector(`${filter.dataset.filterItems}:not([hidden])`);
    });
  });
});
