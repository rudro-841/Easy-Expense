function showError(fieldId, message) {
  document.getElementById(`${fieldId}Error`).textContent = message;
  const input = document.getElementById(fieldId);
  input.classList.add("error");
  input.classList.remove("success");
}

function clearError(fieldId) {
  const error = document.getElementById(`${fieldId}Error`);
  if (error) error.textContent = "";
  const input = document.getElementById(fieldId);
  if (input) input.classList.remove("error");
}

function markValid(fieldId) {
  const input = document.getElementById(fieldId);
  if (!input) return;
  input.classList.remove("error");
  input.classList.add("success");
}

function validateName(value) {
  const name = value.trim();
  if (!name) return "Name is required";
  if (name.length < 3) return "Name must be at least 3 characters";
  if (name.length > 100) return "Name must not exceed 100 characters";
  if (!/^[a-zA-Z\s]+$/.test(name)) {
    return "Name can only contain letters and spaces";
  }
  return "";
}

function validateEmail(value) {
  const email = value.trim();
  if (!email) return "Email is required";
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
    return "Please enter a valid email address";
  }
  if (email.length > 255) return "Email must not exceed 255 characters";
  return "";
}

function validatePassword(value) {
  if (!value) return "Password is required";
  if (value.length < 8) return "Password must be at least 8 characters";
  if (!/[a-zA-Z]/.test(value)) {
    return "Password must contain at least one letter";
  }
  if (!/[0-9]/.test(value)) {
    return "Password must contain at least one number";
  }
  return "";
}

function updatePasswordStrength(password) {
  const bar = document.querySelector(".strength-bar");
  if (!bar) return;

  let strength = 0;
  if (password.length >= 8) strength++;
  if (password.length >= 12) strength++;
  if (/[a-z]/.test(password)) strength++;
  if (/[A-Z]/.test(password)) strength++;
  if (/[0-9]/.test(password)) strength++;
  if (/[^a-zA-Z0-9]/.test(password)) strength++;

  bar.className = "strength-bar";
  if (strength <= 2) bar.classList.add("weak");
  else if (strength <= 4) bar.classList.add("medium");
  else bar.classList.add("strong");
}

function initPasswordToggle() {
  document.querySelectorAll(".toggle-password").forEach((button) => {
    button.addEventListener("click", () => {
      const input =
        button.previousElementSibling ||
        button.parentElement.querySelector("input");
      if (!input) return;
      input.type = input.type === "password" ? "text" : "password";
      const isVisible = input.type === "text";
      button.setAttribute("aria-pressed", String(isVisible));
      button.setAttribute(
        "aria-label",
        isVisible ? "Hide password" : "Show password"
      );
      button.style.color =
        isVisible ? "var(--auth-primary)" : "";
    });
  });
}

function initSignupForm() {
  const form = document.getElementById("signupForm");
  if (!form) return;

  const nameInput = document.getElementById("name");
  const emailInput = document.getElementById("email");
  const passwordInput = document.getElementById("password");
  const confirmInput = document.getElementById("confirmPassword");

  nameInput.addEventListener("input", () => clearError("name"));
  emailInput.addEventListener("input", () => clearError("email"));
  confirmInput.addEventListener("input", () => clearError("confirmPassword"));

  nameInput.addEventListener("blur", () => {
    const message = validateName(nameInput.value);
    if (message) showError("name", message);
    else {
      clearError("name");
      markValid("name");
    }
  });

  emailInput.addEventListener("blur", () => {
    const message = validateEmail(emailInput.value);
    if (message) showError("email", message);
    else {
      clearError("email");
      markValid("email");
    }
  });

  passwordInput.addEventListener("input", () => {
    updatePasswordStrength(passwordInput.value);
    clearError("password");
  });

  passwordInput.addEventListener("blur", () => {
    const message = validatePassword(passwordInput.value);
    if (message) showError("password", message);
    else {
      clearError("password");
      markValid("password");
    }
  });

  confirmInput.addEventListener("blur", () => {
    if (!confirmInput.value) {
      showError("confirmPassword", "Please confirm your password");
    } else if (confirmInput.value !== passwordInput.value) {
      showError("confirmPassword", "Passwords do not match");
    } else {
      clearError("confirmPassword");
      markValid("confirmPassword");
    }
  });

  form.addEventListener("submit", (event) => {
    let valid = true;

    const nameMessage = validateName(nameInput.value);
    if (nameMessage) {
      showError("name", nameMessage);
      valid = false;
    }

    const emailMessage = validateEmail(emailInput.value);
    if (emailMessage) {
      showError("email", emailMessage);
      valid = false;
    }

    const passwordMessage = validatePassword(passwordInput.value);
    if (passwordMessage) {
      showError("password", passwordMessage);
      valid = false;
    }

    if (!confirmInput.value) {
      showError("confirmPassword", "Please confirm your password");
      valid = false;
    } else if (confirmInput.value !== passwordInput.value) {
      showError("confirmPassword", "Passwords do not match");
      valid = false;
    }

    if (!valid) event.preventDefault();
  });

  initPasswordToggle();
}

function initSigninForm() {
  const form = document.getElementById("signinForm");
  if (!form) return;

  const emailInput = document.getElementById("email");
  const passwordInput = document.getElementById("password");

  emailInput.addEventListener("blur", () => {
    const message = validateEmail(emailInput.value);
    if (message) showError("email", message);
    else {
      clearError("email");
      markValid("email");
    }
  });

  passwordInput.addEventListener("blur", () => {
    if (!passwordInput.value) showError("password", "Password is required");
    else {
      clearError("password");
      markValid("password");
    }
  });

  form.addEventListener("submit", (event) => {
    let valid = true;
    const emailMessage = validateEmail(emailInput.value);
    if (emailMessage) {
      showError("email", emailMessage);
      valid = false;
    }
    if (!passwordInput.value) {
      showError("password", "Password is required");
      valid = false;
    }
    if (!valid) event.preventDefault();
  });

  initPasswordToggle();
}
