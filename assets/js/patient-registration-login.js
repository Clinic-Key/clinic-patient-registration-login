jQuery(document).ready(function () {
  // Loop through each input field within elements with class .col-3
  jQuery(".col-3 input").each(function () {
    // Check if the value of the current input field is not empty
    if (jQuery(this).val() != "") {
      // Add class 'has-content' to the current input field
      jQuery(this).addClass("has-content");
    }
  });

  // Add/remove 'has-content' class based on input value
  jQuery(".input-effect input").focusout(function () {
    if (jQuery(this).val() != "") {
      jQuery(this).addClass("has-content");
    } else {
      jQuery(this).removeClass("has-content");
    }
  });

  var forgotForm = document.getElementById("ck-forgot-form");
  var verifyForm = document.getElementById("ck-verify-otp-form");
  var errorBox =
    document.getElementById("signin-error-message") ||
    (function () {
      var d = document.createElement("div");
      d.id = "signin-error-message";
      document.body.appendChild(d);
      return d;
    })();

  var loader = document.getElementById("loader");

  function flash(msg) {
    if (!errorBox) return;
    errorBox.innerHTML = "";
    var p = document.createElement("p");
    p.className = "signin-error-message";
    p.textContent = msg || "";
    errorBox.appendChild(p);
  }

  (function () {
    let _loaderEl = null;

    function getLoader() {
      if (_loaderEl && document.body.contains(_loaderEl)) return _loaderEl;

      // Try to find existing
      _loaderEl = document.getElementById("loader");
      if (_loaderEl) return _loaderEl;

      // Create one if missing
      _loaderEl = document.createElement("div");
      _loaderEl.id = "loader";
      _loaderEl.style.display = "none";
      _loaderEl.innerHTML = '<div class="spinner"></div>';
      document.body.appendChild(_loaderEl);
      return _loaderEl;
    }

    window.showLoader = function (show) {
      const el = getLoader();
      el.style.display = show ? "block" : "none";
    };
  })();

  // Helper to switch UI to OTP form with prefilled email
  window.CK_ShowOTPForEmail = function (email) {
    if (forgotForm) forgotForm.style.display = "none";
    if (verifyForm) {
      var hiddenEmail = document.getElementById("ck_verify_email");
      if (hiddenEmail) hiddenEmail.value = email || "";
      verifyForm.style.display = "block";
    }
    // Hide login email/password row if present
    var lf = document.getElementById("user-login-form");
    if (lf) {
      var actions = lf.querySelector(".ck-login-actions");
      var emailRow = lf
        .querySelector('input[name="login_email"]')
        ?.closest("p");
      var passRow = lf
        .querySelector('input[name="login_password"]')
        ?.closest("p");
      if (emailRow) emailRow.style.display = "none";
      if (passRow) passRow.style.display = "none";
      if (actions) actions.style.display = "none";
    }
  };

  // Intercept "Send verification code"
  if (forgotForm) {
    console.log("Forgot form found and listener attached");
    forgotForm.addEventListener("submit", function (e) {
      e.preventDefault();
      console.log("Forgot form submit intercepted");

      var emailInput = forgotForm.querySelector(
        'input[name="ck_forgot_email"]'
      );
      var email = emailInput ? emailInput.value.trim() : "";
      if (!email) {
        flash(CK_AJAX.msg_invalid_email);
        return;
      }

      console.log("loader", loader);

      showLoader(true);

      var fd = new FormData();
      fd.append("action", "ck_send_email_otp");
      fd.append("security", CK_AJAX.nonce_send);
      fd.append("email", email);

      fetch(CK_AJAX.ajaxurl, {
        method: "POST",
        body: fd,
        credentials: "same-origin",
      })
        .then((r) => r.json())
        .then((data) => {
          showLoader(false);
          if (data.success) {
            flash(data.data.message || CK_AJAX.msg_generic_ok);
            window.CK_ShowOTPForEmail(data.data.email || email);
          } else {
            flash(
              data.data && data.data.message
                ? data.data.message
                : CK_AJAX.msg_invalid_email
            );
          }
        })
        .catch(() => flash(CK_AJAX.msg_invalid_email));
    });
  }

  // Intercept "Verify & continue"
  if (verifyForm) {
    verifyForm.addEventListener("submit", function (e) {
      e.preventDefault();

      var email = document.getElementById("ck_verify_email")?.value || "";
      var codeInput = verifyForm.querySelector('input[name="ck_email_otp"]');
      var code = codeInput ? (codeInput.value || "").replace(/\D/g, "") : "";
      if (!email || code.length !== 6) {
        flash(CK_AJAX.msg_invalid_code);
        return;
      }
      showLoader(true);
      var fd = new FormData();
      fd.append("action", "ck_verify_email_otp");
      fd.append("security", CK_AJAX.nonce_verify);
      fd.append("email", email);
      fd.append("code", code);

      fetch(CK_AJAX.ajaxurl, {
        method: "POST",
        body: fd,
        credentials: "same-origin",
      })
        .then((r) => r.json())
        .then((data) => {
          if (data.success && data.data && data.data.redirect) {
            showLoader(false);
            flash(data.data.message || "");
            window.location.href = data.data.redirect; // go to WP default reset page
          } else {
            flash(
              data.data && data.data.message
                ? data.data.message
                : CK_AJAX.msg_invalid_code
            );
          }
        })
        .catch(() => {
          showLoader(false);
          flash(CK_AJAX.msg_invalid_code);
        });
    });
  }

  // Optional: handle "Resend code" button (still inside #ck-verify-otp-form)
  var resendBtn = document.querySelector(
    '#ck-verify-otp-form button[name="ck_resend_email_otp"]'
  );
  if (resendBtn) {
    resendBtn.addEventListener("click", function (e) {
      e.preventDefault();
      var email = document.getElementById("ck_verify_email")?.value || "";
      if (!email) {
        showLoader(false);
        flash(CK_AJAX.msg_invalid_email);
        return;
      }

      var fd = new FormData();
      fd.append("action", "ck_send_email_otp"); // reuse sender
      fd.append("security", CK_AJAX.nonce_send);
      fd.append("email", email);

      fetch(CK_AJAX.ajaxurl, {
        method: "POST",
        body: fd,
        credentials: "same-origin",
      })
        .then((r) => r.json())
        .then((data) => {
          if (data.success) flash(data.data.message || CK_AJAX.msg_generic_ok);
          else
            flash(
              data.data && data.data.message
                ? data.data.message
                : CK_AJAX.msg_invalid_email
            );
        })
        .catch(() => flash(CK_AJAX.msg_invalid_email));
    });
  }
});
