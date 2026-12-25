const panel = document.querySelector("[data-image-editor]");
const sliders = [...panel.querySelectorAll("[data-filter]")];
const effect = panel.querySelector("#effects");
const result = panel.querySelector("[data-result]");
const saveButton = panel.querySelector("[data-save]");

Caman.DEBUG = false;

let isRendering = false;
let isOutdated = false;
let afterRender = null;

const image = Caman("#canvas", () => render());

// Every change starts with the original image, so moving a slider back also
// removes its effect
function render() {
  if (isRendering) {
    isOutdated = true;
    return;
  }

  isRendering = true;
  image.revert(false);

  if (effect.value) {
    image[effect.value]();
  }

  sliders
    .filter((slider) => Number(slider.value) !== 0)
    .forEach((slider) => image[slider.dataset.filter](Number(slider.value)));

  image.render(() => {
    isRendering = false;

    if (isOutdated) {
      isOutdated = false;
      render();
    } else if (afterRender) {
      const callback = afterRender;
      afterRender = null;
      callback();
    }
  });
}

function show(isSaved, message) {
  result.textContent = message;
  result.className = `me-auto ${isSaved ? "text-success" : "text-danger"}`;
}

[...sliders, effect].forEach((field) => {
  field.addEventListener("change", () => {
    result.textContent = "";
    render();
  });
});

panel.querySelector("[data-reset]").addEventListener("click", () => {
  sliders.forEach((slider) => (slider.value = 0));
  effect.value = "";
  result.textContent = "";
  render();
});

function save() {
  // Browsers create a PNG image if they do not support the type
  document.getElementById("canvas").toBlob(async (blob) => {
    const data = new FormData();
    data.append("file", blob, panel.dataset.name);
    data.append("csrf", document.getElementById("csrf").value);

    try {
      const response = await fetch(panel.dataset.url, { method: "POST", body: data });
      const { success, error } = await response.json();

      show(response.ok, success ?? error);
    } catch {
      show(false, panel.dataset.error);
    } finally {
      saveButton.disabled = false;
    }
  }, panel.dataset.type);
}

saveButton.addEventListener("click", () => {
  saveButton.disabled = true;
  afterRender = save;
  render();
});
