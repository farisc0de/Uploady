const isDark = document.documentElement.dataset.bsTheme === "dark";

document.querySelectorAll("[data-code]").forEach((panel) => {
  const { code: type, url } = panel.dataset;
  const button = panel.querySelector("button");
  const result = panel.querySelector("[data-result]");
  const editor = ace.edit(panel.querySelector("[data-editor]"));

  editor.setTheme(`ace/theme/${isDark ? "github_dark" : "github_light_default"}`);
  editor.session.setUseWorker(false);
  editor.session.setMode(`ace/mode/${type === "js" ? "javascript" : "css"}`);
  editor.setOptions({ fontSize: 14, showPrintMargin: false });
  editor.textInput.getElement().setAttribute("aria-labelledby", `title-${type}`);

  const show = (isSaved) => {
    result.textContent = isSaved ? result.dataset.saved : result.dataset.error;
    result.className = `me-auto ${isSaved ? "text-success" : "text-danger"}`;
  };

  editor.on("change", () => (result.textContent = ""));

  button.addEventListener("click", async () => {
    button.disabled = true;

    try {
      const response = await fetch(url, {
        method: "POST",
        body: new URLSearchParams({
          csrf: document.getElementById("csrf").value,
          button: type,
          editor: editor.getValue(),
        }),
      });

      show(response.ok && (await response.text()) === "success");
    } catch {
      show(false);
    } finally {
      button.disabled = false;
    }
  });
});
