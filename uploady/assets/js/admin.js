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

// Show only the fields that contain the text
document.querySelectorAll("[data-filter]").forEach((filter) => {
  const fields = [...document.querySelectorAll(`${filter.dataset.filter} .field`)];

  filter.addEventListener("input", () => {
    const text = filter.value.trim().toLowerCase();

    fields.forEach((field) => {
      const input = field.querySelector("input, textarea");
      const content = `${field.textContent} ${input.name} ${input.value}`;

      field.hidden = !content.toLowerCase().includes(text);
    });
  });

  // Enter would save the form
  filter.addEventListener("keydown", (event) => {
    if (event.key === "Enter") {
      event.preventDefault();
    }
  });
});

document.querySelectorAll("[data-test-email]").forEach((button) => {
  const result = document.querySelector("[data-test-email-result]");

  const show = (isSent, message) => {
    result.hidden = false;
    result.textContent = message;
    result.classList.toggle("alert-success", isSent);
    result.classList.toggle("alert-danger", !isSent);
  };

  button.addEventListener("click", async () => {
    button.disabled = true;

    try {
      const response = await fetch(button.dataset.testEmail, {
        method: "POST",
        body: new URLSearchParams({ csrf: document.getElementById("csrf").value }),
      });
      const { sent, message } = await response.json();

      show(sent, message);
    } catch {
      show(false, button.dataset.error);
    } finally {
      button.disabled = false;
    }
  });
});
