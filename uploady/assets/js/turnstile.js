const turnstileBox = document.querySelector("[data-turnstile]");
const turnstileForm = turnstileBox.closest("form");
let hasFailed = false;
let isWaiting = false;

// The normal box is at least 300 pixels wide
if (turnstileBox.offsetWidth < 300) {
  turnstileBox.dataset.size = "compact";
}

function submitWaitingForm() {
  if (isWaiting) {
    isWaiting = false;
    turnstileForm.requestSubmit();
  }
}

// Cloudflare calls these functions
window.turnstileDone = () => {
  hasFailed = false;
  submitWaitingForm();
};

window.turnstileFailed = () => {
  hasFailed = true;
  submitWaitingForm();
};

// The check takes a moment, and a password manager can be faster. Without a response, the
// server shows the error
turnstileForm.addEventListener("submit", (event) => {
  const response = turnstileForm.elements["cf-turnstile-response"];

  if (window.turnstile && !hasFailed && !response?.value) {
    event.preventDefault();
    isWaiting = true;
  }
});
