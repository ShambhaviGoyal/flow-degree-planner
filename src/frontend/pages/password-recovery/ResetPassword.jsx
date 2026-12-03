import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React, { useState } from "react";
import logo from "../../../assets/images/flow-logo.png";
import { requestApi } from "../../lib/api.js";
export default function ResetPassword() {
  const [otp, setOtp] = useState("");
  const [password, setPassword] = useState("");
  const [confirm, setConfirm] = useState("");
  const [feedback, setFeedback] = useState(null);
  const [pending, setPending] = useState(false);
  async function submit(event) {
    event.preventDefault();
    if (pending) return;
    setFeedback(null);
    if (password !== confirm) {
      setFeedback({ success: false, message: "Passwords must match." });
      return;
    }
    setPending(true);
    try {
      const result = await requestApi(
        "controllers/password-recovery/stu-reset-password.php",
        {
          method: "POST",
          fields: { otp, new_password: password, confirm_password: confirm },
        },
      );
      setFeedback({ success: true, message: result.message });
      setOtp("");
      setPassword("");
      setConfirm("");
    } catch (error) {
      setFeedback({ success: false, message: error.message });
    } finally {
      setPending(false);
    }
  }
  return (
    <div className="reset-page">
      <a className="reset-brand" href="#/home" aria-label="Flow homepage">
        <img src={logo} alt="Flow" />
      </a>
      <main className="page-container">
        <section
          className="reset-password-card"
          aria-labelledby="reset-heading"
        >
          <h1 id="reset-heading">Reset Password</h1>
          <p className="instructions">
            Enter the 6-digit code sent to your email and create a new password.
          </p>
          <form onSubmit={submit}>
            <div className="form-group">
              <label htmlFor="otp">
                Verification Code{" "}
                <span className="required-marker" aria-hidden="true">
                  *
                </span>
              </label>
              <ValidatedInput
                id="otp"
                name="otp"
                inputMode="numeric"
                autoComplete="one-time-code"
                pattern="[0-9]{6}"
                maxLength={6}
                required
                value={otp}
                onChange={(event) => {
                  setOtp(event.target.value);
                  setFeedback(null);
                }}
              />
              <p className="field-help">
                Enter the 6-digit code from your recovery email.
              </p>
            </div>
            <div className="form-group">
              <label htmlFor="new-password">
                New Password{" "}
                <span className="required-marker" aria-hidden="true">
                  *
                </span>
              </label>
              <ValidatedInput
                id="new-password"
                name="new_password"
                type="password"
                autoComplete="new-password"
                minLength={8}
                maxLength={72}
                required
                value={password}
                onChange={(event) => {
                  setPassword(event.target.value);
                  setFeedback(null);
                }}
              />
              <p className="field-help">Use at least 8 characters.</p>
            </div>
            <div className="form-group">
              <label htmlFor="confirm-password">
                Confirm New Password{" "}
                <span className="required-marker" aria-hidden="true">
                  *
                </span>
              </label>
              <ValidatedInput
                id="confirm-password"
                name="confirm_password"
                type="password"
                autoComplete="new-password"
                minLength={8}
                maxLength={72}
                required
                value={confirm}
                onChange={(event) => {
                  setConfirm(event.target.value);
                  setFeedback(null);
                }}
              />
            </div>
            {feedback && (
              <p
                className={
                  "form-message form-message--" +
                  (feedback.success ? "success" : "error")
                }
                role={feedback.success ? "status" : "alert"}
              >
                {feedback.message}
              </p>
            )}
            <button
              className="submit-button"
              disabled={pending || feedback?.success}
            >
              {pending ? "Resetting…" : "Reset Password"}
            </button>
          </form>
          <p className="login-prompt">
            Remember your password? <a href="#/login">Log in</a>
          </p>
        </section>
      </main>
    </div>
  );
}
