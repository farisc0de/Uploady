const isDark = document.documentElement.dataset.bsTheme === "dark";
const form = document.querySelector("[data-code-form]");
const modes = { css: "css", js: "javascript", head: "html" };
const panels = [...form.querySelectorAll("[data-code]")];
const editors = new Map();
const changed = new Set();

panels.forEach((panel) => {
  const type = panel.dataset.code;
  const result = panel.querySelector("[data-result]");
  const publish = panel.querySelector("[data-publish]");
  const editor = ace.edit(panel.querySelector("[data-editor]"));

  editors.set(panel, editor);
  editor.setTheme(`ace/theme/${isDark ? "github_dark" : "github_light_default"}`);
  editor.session.setUseWorker(false);
  editor.session.setMode(`ace/mode/${modes[type]}`);
  editor.setOptions({ fontSize: 14, showPrintMargin: false });
  editor.textInput.getElement().setAttribute("aria-labelledby", `title-${type}`);

  const show = (text, isError = false) => {
    result.textContent = text;
    result.className = `me-auto ${isError ? "text-danger" : "text-success"}`;
  };

  editor.on("change", () => {
    changed.add(panel);
    result.textContent = "";
  });

  publish.addEventListener("click", async () => {
    publish.disabled = true;

    try {
      const response = await fetch(form.dataset.publishUrl, {
        method: "POST",
        body: new URLSearchParams({
          csrf: document.getElementById("csrf").value,
          button: type,
          editor: editor.getValue(),
        }),
      });

      if (!response.ok || (await response.text()) !== "success") {
        throw new Error("The code was not published");
      }

      changed.delete(panel);
      show(form.dataset.published);

      // Show the new version in the list
      const page = new DOMParser().parseFromString(await (await fetch(location.href)).text(), "text/html");
      panel.querySelector("[data-history]").replaceWith(page.querySelector(`[data-code="${type}"] [data-history]`));
      panel.querySelector("[data-draft]")?.remove();
    } catch {
      show(form.dataset.error, true);
    } finally {
      publish.disabled = false;
    }
  });

  // The list is replaced after publishing
  panel.addEventListener("click", async (event) => {
    const button = event.target.closest("[data-version-url]");

    if (!button) {
      return;
    }

    try {
      const response = await fetch(button.dataset.versionUrl);

      if (!response.ok) {
        throw new Error("The version was not loaded");
      }

      editor.setValue(await response.text(), -1);
      editor.focus();
      show(form.dataset.loaded);
    } catch {
      show(form.dataset.error, true);
    }
  });
});

form.addEventListener("submit", ({ submitter }) => {
  // The other buttons restore a version or delete a draft
  if (submitter?.dataset.preview === undefined) {
    changed.clear();
    return;
  }

  // The preview shows the changes of all editors
  panels.forEach((panel) => {
    panel.querySelector("textarea[hidden]").value = editors.get(panel).getValue();
  });
  changed.clear();
});

window.addEventListener("beforeunload", (event) => {
  if (changed.size) {
    event.preventDefault();
  }
});
