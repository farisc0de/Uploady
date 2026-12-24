const field = document.getElementById("page_content");
const content = new DOMParser().parseFromString(field.value, "text/html").body;

// The editor moves images out of the text and resets their size, unless they are
// already in the element that it uses for them
content.querySelectorAll("img").forEach((image) => {
  if (image.closest(".se-component")) {
    return;
  }

  const size = ["width", "height"].map((name) => {
    const value = image.style[name] || image.getAttribute(name) || "auto";
    return /^\d+$/.test(value) ? `${value}px` : value;
  });

  [image.style.width, image.style.height] = size;
  image.dataset.seSize = size.join();

  const component = document.createElement("span");
  component.className = "se-component se-inline-component se-image-container";
  const target = image.parentElement.matches("a") ? image.parentElement : image;
  target.replaceWith(component);
  component.append(target);
});

// Pages can contain HTML that was written by hand or with another editor. Without
// these lists, the editor removes the tags, classes and ids that it does not use.
const editor = SUNEDITOR.create(field, {
  plugins: [
    "blockStyle",
    "fontSize",
    "fontColor",
    "backgroundColor",
    "align",
    "list_bulleted",
    "list_numbered",
    "blockquote",
    "hr",
    "link",
    "image",
    "video",
    "table",
  ].map((name) => SUNEDITOR.plugins[name]),
  buttonList: [
    ["undo", "redo"],
    ["blockStyle", "fontSize"],
    ["bold", "italic", "underline", "strike"],
    ["fontColor", "backgroundColor", "removeFormat"],
    ["align", "list_bulleted", "list_numbered", "outdent", "indent"],
    ["link", "image", "video", "table", "blockquote", "hr"],
    ["dir", "finder", "preview", "codeView", "fullScreen"],
  ],
  image: { createFileInput: false },
  elementWhitelist: "dl|dt|dd|mark|small|section|article|address|abbr|cite|q|kbd",
  attributeWhitelist: {
    "*": "id|dir|lang|title|role|aria-label",
    table: "border|cellpadding|cellspacing",
  },
  formatBlock: "DIV|SECTION|ARTICLE|DL",
  strictMode: { classFilter: false, styleFilter: false },
  height: "500px",
  editorStyle: "font-family: Helvetica, Arial, sans-serif; text-align: start",
  placeholder: field.placeholder,
  value: content.innerHTML,
  events: {
    // The image dialog adds a slash to every address without a protocol, so
    // /uploads/a.png becomes //uploads/a.png
    onImageUploadBefore: ({ info }) => ({
      ...info,
      url: info.url?.replace(/^\/(?=\/)/, ""),
    }),
  },
});

field.form.addEventListener("submit", () => {
  // The content of the code view is only applied when it is closed
  if (editor.$.frameContext.get("isCodeView")) {
    editor.$.viewer.codeView(false);
  }

  // A selected image or video has extra classes
  editor.$.component.deselect();
  field.value = editor.$.html.get();
});
