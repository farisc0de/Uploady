// Filters are applied as soon as they are changed
document.querySelectorAll("[data-auto-submit]").forEach((field) => {
  field.addEventListener("change", () => field.form.requestSubmit());
});

// Select rows and show what can be done with them
document.querySelectorAll("[data-table]").forEach((table) => {
  const all = table.querySelector(".check-all");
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
