const loginForm = document.querySelector("#login-form");
const loginMessage = document.querySelector("#login-message");
const loginButton = loginForm.querySelector('button[type="submit"]');
const correoInput = loginForm.querySelector("#correo");
const passwordInput = loginForm.querySelector("#password");
const rememberCheckbox = loginForm.querySelector("#remember-email");
const passwordToggle = loginForm.querySelector(".password-toggle");
const hiddenPasswordIcon = passwordToggle.querySelector(".password-icon-hidden");
const visiblePasswordIcon = passwordToggle.querySelector(".password-icon-visible");

const savedEmail = localStorage.getItem("gym_saved_email");
if (savedEmail && correoInput && rememberCheckbox) {
  correoInput.value = savedEmail;
  rememberCheckbox.checked = true;
}

passwordToggle.addEventListener("click", () => {
  const isPasswordVisible = passwordInput.type === "password";
  passwordInput.type = isPasswordVisible ? "text" : "password";
  passwordToggle.setAttribute("aria-label", isPasswordVisible ? "Ocultar contraseña" : "Mostrar contraseña");
  passwordToggle.setAttribute("aria-pressed", String(isPasswordVisible));
  hiddenPasswordIcon.hidden = isPasswordVisible;
  visiblePasswordIcon.hidden = !isPasswordVisible;
});

loginForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  loginButton.disabled = true;
  loginMessage.textContent = "Validando...";
  loginMessage.dataset.state = "";

  try {
    const response = await fetch(loginForm.action, {
      method: "POST",
      body: new FormData(loginForm),
      headers: { Accept: "application/json" },
    });
    const result = await response.json();

    if (!response.ok || !result.ok) {
      loginMessage.textContent = result.mensaje || "No se pudo iniciar sesión.";
      loginMessage.dataset.state = "error";
      return;
    }

    if (typeof result.redirect !== "string" || !/^pages\/(admin|usuario)\/index\.html$/.test(result.redirect)) {
      loginMessage.textContent = "El servidor devolvió una ruta de menú no válida.";
      loginMessage.dataset.state = "error";
      return;
    }

    if (rememberCheckbox?.checked && correoInput?.value.trim()) {
      localStorage.setItem("gym_saved_email", correoInput.value.trim());
    } else {
      localStorage.removeItem("gym_saved_email");
    }

    window.location.assign(result.redirect);
  } catch (error) {
    loginMessage.textContent = "No se pudo conectar con el servidor. Abre el proyecto desde http://localhost/gimnasio/ y confirma que Apache y MySQL estén iniciados en XAMPP.";
    loginMessage.dataset.state = "error";
  } finally {
    loginButton.disabled = false;
  }
});
