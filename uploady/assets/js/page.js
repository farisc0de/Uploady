// A list of the headings, so long pages are easy to use
const contents = document.querySelector("[data-contents]");
const headings = [...document.querySelectorAll("[data-content] :is(h1, h2)")].filter((heading) => heading.textContent.trim());

if (headings.length > 1) {
  const links = new Map();
  let selected = null;

  headings.forEach((heading, index) => {
    heading.id ||= `section-${index + 1}`;

    const link = document.createElement("a");
    link.href = `#${encodeURIComponent(heading.id)}`;
    link.textContent = heading.textContent;
    link.addEventListener("click", () => (selected = heading));
    contents.append(link);
    links.set(heading, link);
  });

  contents.hidden = false;

  // The current section is the selected one, or the last one that starts above this line
  const update = () => {
    const current = selected ?? headings.findLast((heading) => heading.getBoundingClientRect().top < 160) ?? headings[0];

    links.forEach((link, heading) => link.classList.toggle("is-current", heading === current));
  };

  window.addEventListener("scroll", update, { passive: true });
  ["wheel", "touchmove", "keydown"].forEach((type) =>
    window.addEventListener(type, () => (selected = null), { passive: true })
  );
  update();
}
