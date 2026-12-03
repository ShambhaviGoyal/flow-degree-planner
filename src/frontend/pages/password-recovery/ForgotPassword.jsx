import { ValidatedInput } from "../../components/ValidatedField.jsx";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import SchoolRecovery from "../partner-login/SchoolRecovery.jsx";
import React, { useState } from "react";
import logo from "../../../assets/images/flow-logo.png";
import { requestApi } from "../../lib/api.js";
export default function ForgotPassword() {
  if (schoolRuntime) return <SchoolRecovery />;
  return <UbForgotPassword />;
}
function UbForgotPassword() {
  const [email, setEmail] = useState("");
  const [feedback, setFeedback] = useState(null);
  const [pending, setPending] = useState(false);
  async function submit(event) {
    event.preventDefault();
    if (pending) return;
    setFeedback(null);
    if (!/^[^\s@]+@buffalo\.edu$/i.test(email.trim())) {
      setFeedback({
        success: false,
        message: "Enter a valid @buffalo.edu email address.",
      });
      return;
    }
    setPending(true);
    try {
      await requestApi(
        "controllers/password-recovery/stu-forgot-password.php",
        { method: "POST", fields: { email } },
      );
      // The same message is shown whether or not the account exists, so this
      // page never reveals which emails are registered.
      setFeedback({ success: true, email: email.trim() });
    } catch (error) {
      setFeedback({ success: false, message: error.message });
    } finally {
      setPending(false);
    }
  }
  return (
    <div className="forgot-page">
      <a className="forgot-brand" href="#/home" aria-label="Flow homepage">
        <img src={logo} alt="Flow" />
      </a>
      <main className="page-container">
        <section
          className="forgot-password-card"
          aria-labelledby="forgot-heading"
        >
          <h1 id="forgot-heading">Forgot Password</h1>
          <p className="instructions">
            Enter your @buffalo.edu email to request password recovery.
          </p>
          <form onSubmit={submit}>
            <div className="form-group">
              <label htmlFor="email">
                Email <span className="required-marker">*</span>
              </label>
              <ValidatedInput
                id="email"
                name="email"
                type="email"
                placeholder="you@buffalo.edu"
                autoComplete="email"
                required
                value={email}
                onChange={(event) => {
                  setEmail(event.target.value);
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
                {feedback.success ? (
                  <>
                    <strong>Check your inbox.</strong> If an account exists for{" "}
                    <strong>{feedback.email}</strong>, we've sent it a 6-digit
                    reset code.
                    <span className="form-message-hint">
                      Didn't get it within a few minutes? Check your spam
                      folder, or <a href="#/register">sign up</a> if you don't
                      have an account yet.
                    </span>
                  </>
                ) : (
                  feedback.message
                )}
              </p>
            )}
            <button className="submit-button" disabled={pending}>
              {pending ? "Sending…" : "Send Recovery Link"}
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
