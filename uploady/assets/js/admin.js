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

// Suggest the address of a new page, until it is changed by hand
document.querySelectorAll("[data-slug-for]").forEach((title) => {
  const slug = document.getElementById(title.dataset.slugFor);
  let isChanged = slug.value !== "";

  slug.addEventListener("input", () => (isChanged = slug.value !== ""));
  title.addEventListener("input", () => {
    if (!isChanged) {
      slug.value = title.value
        .normalize("NFD")
        .replace(/[\u0300-\u036f]/g, "")
        .toLowerCase()
        .replace(/[^\p{L}\p{N}]+/gu, "-")
        .replace(/^-|-$/g, "");
    }
  });
});

// Tell a dialog which item it is for
document.querySelectorAll("[data-set]").forEach((button) => {
  button.addEventListener("click", () => {
    document.querySelector(button.dataset.set).value = button.dataset.value;
  });
});

// Only show the fields of the option that is selected
document.querySelectorAll("[data-shown-for]").forEach((part) => {
  const select = document.getElementById(part.dataset.shownFor);
  const update = () => {
    part.hidden = select.value !== part.dataset.option;
  };

  select.addEventListener("change", update);
  update();
});
