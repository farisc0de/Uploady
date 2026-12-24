const recaptchaInput = document.getElementById("recaptchaResponse");

// The response is only valid for a minute, so request it when the form is sent
recaptchaInput.form.addEventListener("submit", (event) => {
  event.preventDefault();

  const { key, action } = recaptchaInput.dataset;
  const send = (response) => {
    recaptchaInput.value = response;
    recaptchaInput.form.submit();
  };

  // Without a response, the server shows the error
  if (typeof grecaptcha === "undefined") {
    send("");
    return;
  }

  grecaptcha.ready(() => {
    try {
      grecaptcha.execute(key, { action }).then(send, () => send(""));
    } catch {
      send("");
    }
  });
});
