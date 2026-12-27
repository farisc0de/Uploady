// The links of the charts also work without this file. It adds the details of a bar, the
// size of the uploads, and other periods without loading the whole page
let metric = "files";
let touched = null;
let isTouch = false;

const bars = () => [...document.querySelectorAll(".chart-bar")];

function hideTip() {
  document.querySelector("[data-tip]")?.setAttribute("hidden", "");
  document.querySelector(".chart-bar.is-active")?.classList.remove("is-active");
}

function showTip(bar) {
  const tip = document.querySelector("[data-tip]");
  const area = tip.parentElement.getBoundingClientRect();
  const value = bar.querySelector(".chart-value").getBoundingClientRect();

  hideTip();
  bar.classList.add("is-active");
  tip.hidden = false;
  const [dates, files, size] = tip.children;
  dates.textContent = bar.dataset.dates;
  files.textContent = bar.dataset.files;
  size.firstElementChild.textContent = bar.dataset.size;

  // Stay inside of the chart
  const left = value.left + value.width / 2 - area.left - tip.offsetWidth / 2;
  tip.style.left = `${Math.max(0, Math.min(left, area.width - tip.offsetWidth))}px`;
  tip.style.top = `${Math.max(0, value.top - area.top - tip.offsetHeight - 8)}px`;
}

function showMetric(name) {
  metric = name;
  hideTip();
  document.querySelector("[data-chart]")?.setAttribute("data-chart", name);
  document.querySelectorAll("[data-metric]").forEach((button) => {
    button.setAttribute("aria-pressed", button.dataset.metric === name);
  });
}

function prepare() {
  touched = null;
  document.querySelector("[data-metrics]").hidden = !document.querySelector("[data-chart]");
  // The arrow keys select a bar, so nobody has to press Tab 30 times
  bars().forEach((bar, i, all) => {
    bar.tabIndex = i === all.length - 1 ? 0 : -1;
  });
  showMetric(metric);
}

async function showPeriod(url) {
  const charts = document.querySelector("[data-charts]");
  charts.setAttribute("aria-busy", "true");

  try {
    const response = await fetch(url);
    const page = new DOMParser().parseFromString(await response.text(), "text/html");
    const next = page.querySelector("[data-charts]");

    // For example the login page
    if (!response.ok || !next) {
      throw new Error("The page has no charts");
    }

    charts.replaceWith(next);
    history.replaceState(null, "", url);
    prepare();
    document.querySelector("[data-period][aria-current]").focus({ preventScroll: true });
  } catch {
    location.href = url;
  }
}

document.addEventListener("pointerdown", (event) => {
  isTouch = event.pointerType === "touch";

  if (!event.target.closest(".chart-bar")) {
    touched = null;
    hideTip();
  }
});

document.addEventListener("click", (event) => {
  const bar = event.target.closest(".chart-bar");
  const period = event.target.closest("[data-period]");
  const button = event.target.closest("[data-metric]");

  if (bar && isTouch && touched !== bar) {
    // Phones can't hover, so the first tap shows the details and the second one the files
    event.preventDefault();
    touched = bar;
    showTip(bar);
  } else if (period && !event.ctrlKey && !event.metaKey && !event.shiftKey) {
    event.preventDefault();
    void showPeriod(period.href);
  } else if (button) {
    showMetric(button.dataset.metric);
  }
});

document.addEventListener("pointerover", (event) => {
  if (event.pointerType === "touch") {
    return;
  }

  const bar = event.target.closest(".chart-bar");

  if (bar) {
    showTip(bar);
  } else {
    hideTip();
  }
});

document.addEventListener("focusin", (event) => {
  if (event.target.matches(".chart-bar:focus-visible")) {
    showTip(event.target);
  }
});

document.addEventListener("focusout", (event) => {
  if (event.target.matches(".chart-bar") && !isTouch) {
    hideTip();
  }
});

document.addEventListener("keydown", (event) => {
  isTouch = false;

  if (event.key === "Escape") {
    hideTip();
    return;
  }

  const all = bars();
  const current = all.indexOf(document.activeElement);
  const forward = document.documentElement.dir === "rtl" ? -1 : 1;
  const next = {
    ArrowRight: current + forward,
    ArrowLeft: current - forward,
    Home: 0,
    End: all.length - 1,
  }[event.key];

  if (current < 0 || next === undefined) {
    return;
  }

  event.preventDefault();

  if (all[next]) {
    all[current].tabIndex = -1;
    all[next].tabIndex = 0;
    all[next].focus();
  }
});

window.addEventListener("resize", hideTip);
prepare();
