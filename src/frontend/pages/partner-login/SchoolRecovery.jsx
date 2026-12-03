import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React, { useState } from "react";
import logo from "../../../assets/images/flow-logo.png";
import { requestApi } from "../../lib/api.js";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import { partnerSchools, partnerLoginError } from "./schools.js";

export default function SchoolRecovery() {
  const [school, setSchool] = useState(schoolRuntime?.key || "");
  const [email, setEmail] = useState("");
  const [code, setCode] = useState("");
  const [password, setPassword] = useState("");
  const [confirm, setConfirm] = useState("");
  const [step, setStep] = useState("start");
  const [pending, setPending] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  async function submit(event) {
    event.preventDefault();
    if (pending) return;
    setError("");
    setNotice("");
    if (step === "start") {
      const issue = partnerLoginError(school, email);
      if (issue) {
        setError(issue);
        return;
      }
    }
    if (step === "reset" && password !== confirm) {
      setError("Passwords do not match.");
      return;
    }
    setPending(true);
    try {
      const path = "controllers/partner-auth/recovery.php";
      const { csrfToken } = await requestApi(path);
      const result = await requestApi(path, {
        method: "POST",
        headers: { "X-CSRF-Token": csrfToken },
        json:
          step === "start"
            ? { action: "start", school, email }
            : { action: "reset", code, password },
      });
      setNotice(result.message);
      setStep(step === "start" ? "reset" : "done");
    } catch (e) {
      setError(e.message);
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
          aria-labelledby="school-recovery-heading"
        >
          <h1 id="school-recovery-heading">Forgot Password</h1>
          <p className="instructions">
            Use your school email. Your reset code will be sent to your verified
            backup email.
          </p>
          {step !== "done" && (
            <form onSubmit={submit}>
              {step === "start" ? (
                <>
                  <div className="form-group">
                    <label htmlFor="recovery-school">School</label>
                    <select
                      id="recovery-school"
                      className="flow-select"
                      required
                      value={school}
                      onChange={(e) => setSchool(e.target.value)}
                    >
                      <option value="">Choose your school</option>
                      {Object.entries(partnerSchools).map(([key, s]) => (
                        <option key={key} value={key}>
                          {s.name}
                        </option>
                      ))}
                    </select>
                  </div>
                  <div className="form-group">
                    <label htmlFor="recovery-email">School email</label>
                    <ValidatedInput
                      id="recovery-email"
                      type="email"
                      autoComplete="email"
                      required
                      value={email}
                      onChange={(e) => setEmail(e.target.value)}
                    />
                  </div>
                </>
              ) : (
                <>
                  <div className="form-group">
                    <label htmlFor="recovery-code">Six-digit code</label>
                    <ValidatedInput
                      id="recovery-code"
                      inputMode="numeric"
                      autoComplete="one-time-code"
                      pattern="[0-9]{6}"
                      maxLength={6}
                      required
                      value={code}
                      onChange={(e) => setCode(e.target.value)}
                    />
                  </div>
                  <div className="form-group">
                    <label htmlFor="recovery-password">New password</label>
                    <ValidatedInput
                      id="recovery-password"
                      type="password"
                      limit={72}
                      autoComplete="new-password"
                      minLength={8}
                      required
                      value={password}
                      onChange={(e) => setPassword(e.target.value)}
                    />
                  </div>
                  <div className="form-group">
                    <label htmlFor="recovery-confirm">Confirm password</label>
                    <ValidatedInput
                      id="recovery-confirm"
                      type="password"
                      limit={72}
                      autoComplete="new-password"
                      minLength={8}
                      required
                      value={confirm}
                      onChange={(e) => setConfirm(e.target.value)}
                    />
                  </div>
                </>
              )}
              {error && (
                <p role="alert" className="form-message form-message--error">
                  {error}
                </p>
              )}
              <button className="submit-button" disabled={pending}>
                {pending
                  ? "Please wait…"
                  : step === "start"
                    ? "Send reset code"
                    : "Reset password"}
              </button>
            </form>
          )}
          {notice && (
            <p role="status" className="form-message form-message--success">
              {notice}
            </p>
          )}
          <a href="#/school-login">Back to school login</a>
        </section>
      </main>
    </div>
  );
}
