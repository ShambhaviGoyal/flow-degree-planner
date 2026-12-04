import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import React, { useState } from "react";
import "./AdvisorRegister.css";
import flowLogo from "../../../assets/images/flow-logo.png";

import { partnerLoginError, partnerSchools } from "../partner-login/schools.js";
import { partnerRegistrationRequest } from "../partner-login/registrationApi.js";

// Sibling backend path, like lib/api.js, so the page works wherever the app is hosted.
const API_BASE = new URL(
  "../backend/controllers/advisor-registration",
  window.location.href,
).href;

export default function AdvisorRegister({ partner = Boolean(schoolRuntime) }) {
  const [partnerVerified, setPartnerVerified] = useState(false);
  const [formData, setFormData] = useState({
    school: schoolRuntime?.key || "",
    backupEmail: "",
    firstName: "",
    lastName: "",
    email: "",
    password: "",
    confirmPassword: "",
    department: "",
    officeNumber: "",
    availability: "",
  });

  const [verificationCode, setVerificationCode] = useState("");

  const [verificationStep, setVerificationStep] = useState(false);

  const [showPassword, setShowPassword] = useState(false);

  const [showConfirmPassword, setShowConfirmPassword] = useState(false);

  const [error, setError] = useState("");

  const [message, setMessage] = useState("");

  const [loading, setLoading] = useState(false);

  /* =========================
     INPUT CHANGE
     ========================= */

  function handleChange(event) {
    const { name, value } = event.target;

    setFormData((previous) => ({
      ...previous,
      [name]: value,
    }));
  }

  /* =========================
     STEP 1
     ADVISOR REGISTRATION
     ========================= */

  async function handleRegister(event) {
    event.preventDefault();

    setError("");
    setMessage("");

    /*
     * Required fields
     */
    if (
      !formData.firstName.trim() ||
      !formData.lastName.trim() ||
      !formData.email.trim() ||
      !formData.password ||
      !formData.confirmPassword
    ) {
      setError("Please complete all required fields.");

      return;
    }

    /*
     * Email validation
     */
    const email = formData.email.trim().toLowerCase();

    if (
      partner
        ? partnerLoginError(formData.school, email)
        : !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)
    ) {
      setError(
        partner
          ? partnerLoginError(formData.school, email)
          : "Please enter a valid email address.",
      );

      return;
    }

    /*
     * Password length
     */
    if (formData.password.length < 8) {
      setError("Password must contain at least 8 characters.");

      return;
    }

    /*
     * Password match
     */
    if (formData.password !== formData.confirmPassword) {
      setError("Passwords do not match.");

      return;
    }

    setLoading(true);

    try {
      if (partner) {
        const result = await partnerRegistrationRequest({
          action: "start",
          school: formData.school,
          role: "advisor",
          email,
          backupEmail: formData.backupEmail,
          password: formData.password,
          firstName: formData.firstName,
          lastName: formData.lastName,
          department: formData.department,
          officeNumber: formData.officeNumber,
          availability: formData.availability,
        });
        setFormData((current) => ({
          ...current,
          password: "",
          confirmPassword: "",
        }));
        setVerificationStep(true);
        setMessage(result.message);
        return;
      }
      const response = await fetch(`${API_BASE}/register-advisor.php`, {
        method: "POST",

        headers: {
          "Content-Type": "application/json",
        },

        body: JSON.stringify({
          firstName: formData.firstName.trim(),

          lastName: formData.lastName.trim(),

          email: email,

          password: formData.password,

          department: formData.department.trim(),

          officeNumber: formData.officeNumber.trim(),

          availability: formData.availability.trim(),
        }),
      });

      const responseText = await response.text();

      let result;

      try {
        result = JSON.parse(responseText);
      } catch {
        console.error("Non-JSON server response:", responseText);

        setError("The registration server returned an invalid response.");

        return;
      }

      if (!response.ok || !result.success) {
        setError(result.message || "Registration failed.");

        return;
      }

      /*
       * Approved advisor.
       * Move to email verification.
       */
      setVerificationStep(true);

      setMessage(
        result.message || "A verification code has been sent to your email.",
      );
    } catch (error) {
      console.error("Advisor registration error:", error);

      setError("Unable to connect to the registration server.");
    } finally {
      setLoading(false);
    }
  }

  /* =========================
     STEP 2
     EMAIL VERIFICATION
     ========================= */

  async function handleVerification(event) {
    event.preventDefault();
    if (partnerVerified) return;
    setError("");
    setMessage("");
    if (verificationCode.length !== 6) {
      setError("Please enter the 6-digit verification code.");

      return;
    }

    setLoading(true);

    try {
      if (partner) {
        const result = await partnerRegistrationRequest({
          action: "verify",
          code: verificationCode,
        });
        setMessage(result.message);
        setPartnerVerified(true);
        return;
      }
      const response = await fetch(`${API_BASE}/verify-advisor.php`, {
        method: "POST",

        headers: {
          "Content-Type": "application/json",
        },

        body: JSON.stringify({
          email: formData.email.trim().toLowerCase(),

          code: verificationCode,
        }),
      });

      const responseText = await response.text();

      let result;

      try {
        result = JSON.parse(responseText);
      } catch {
        console.error("Non-JSON server response:", responseText);

        setError("The verification server returned an invalid response.");

        return;
      }

      if (!response.ok || !result.success) {
        setError(result.message || "Verification failed.");

        return;
      }

      setMessage("Advisor account created successfully.");

      /*
       * Return to login after success
       */
      setTimeout(() => {
        window.location.href = "#/login";
      }, 1500);
    } catch (error) {
      console.error("Advisor verification error:", error);

      setError("Unable to verify the Advisor account.");
    } finally {
      setLoading(false);
    }
  }

  async function resendBackupCode() {
    if (loading || partnerVerified) return;
    setLoading(true);
    setError("");
    try {
      const result = await partnerRegistrationRequest({ action: "resend" });
      setMessage(result.message);
      setVerificationCode("");
    } catch (error) {
      setError(error.message);
    } finally {
      setLoading(false);
    }
  }

  return (
    <div className="advisor-page">
      {/* =========================
          HEADER
          ========================= */}

      <header className="advisor-header">
        <a
          className="advisor-logo-link"
          href={partner ? "#/school-login" : "#/login"}
          aria-label="Flow login"
        >
          <img className="advisor-flow-logo" src={flowLogo} alt="Flow Logo" />
        </a>

        <nav className="advisor-nav">
          <a href={partner ? "#/school-login" : "#/login"}>Login</a>

          <a href={partner ? "#/school-register" : "#/register"}>
            Student Register
          </a>

          <span className="advisor-nav-active">Advisor Register</span>
        </nav>
      </header>

      {/* =========================
          MAIN
          ========================= */}

      <main className="advisor-register-page">
        <section className="advisor-register-card">
          <h1>Create Advisor Account</h1>

          <p className="advisor-register-subtitle">
            {partner
              ? "Register with your school email and verify your backup email."
              : "Register using your approved university advisor email."}
          </p>

          {/* =========================
              STEP INDICATOR
              ========================= */}

          <div className="step-container">
            <div className="step-item">
              <div
                className={
                  verificationStep
                    ? "step-circle completed"
                    : "step-circle active"
                }
              >
                1
              </div>

              <span>Registration Info</span>
            </div>

            <div className="step-line"></div>

            <div className="step-item">
              <div
                className={
                  verificationStep ? "step-circle active" : "step-circle"
                }
              >
                2
              </div>

              <span>Verify Email</span>
            </div>
          </div>

          {!verificationStep ? (
            /* =========================
               REGISTRATION FORM
               ========================= */

            <form onSubmit={handleRegister}>
              {/* First / Last Name */}

              <div className="form-row">
                <div className="form-group">
                  <label htmlFor="firstName">First Name *</label>

                  <ValidatedInput
                    id="firstName"
                    name="firstName"
                    type="text"
                    placeholder="Enter your first name"
                    value={formData.firstName}
                    onChange={handleChange}
                  />
                </div>

                <div className="form-group">
                  <label htmlFor="lastName">Last Name *</label>

                  <ValidatedInput
                    id="lastName"
                    name="lastName"
                    type="text"
                    placeholder="Enter your last name"
                    value={formData.lastName}
                    onChange={handleChange}
                  />
                </div>
              </div>

              {partner && (
                <div className="form-group">
                  <label htmlFor="partner-advisor-school">School *</label>
                  <select
                    id="partner-advisor-school"
                    name="school"
                    value={formData.school}
                    onChange={handleChange}
                    required
                  >
                    <option value="">Choose your school</option>
                    {Object.entries(partnerSchools).map(([key, school]) => (
                      <option key={key} value={key}>
                        {school.name}
                      </option>
                    ))}
                  </select>
                </div>
              )}

              <div className="form-group">
                <label htmlFor="email">University Email *</label>

                <ValidatedInput
                  id="email"
                  name="email"
                  type="email"
                  placeholder={
                    partner ? "Your school email" : "advisor@example.com"
                  }
                  value={formData.email}
                  onChange={handleChange}
                />

                <p className="field-help">
                  {partner
                    ? "Flow must approve your school affiliation after email verification."
                    : "Your email must be pre-approved for Advisor registration."}
                </p>
              </div>

              {/* Passwords */}

              {partner && (
                <div className="form-group">
                  <label htmlFor="backupEmail">Backup email *</label>
                  <ValidatedInput
                    id="backupEmail"
                    name="backupEmail"
                    type="email"
                    value={formData.backupEmail}
                    onChange={handleChange}
                    required
                  />
                  <p className="field-help">
                    The verification code will go to this address.
                  </p>
                </div>
              )}
              <div className="form-row">
                <div className="form-group">
                  <label htmlFor="password">Password *</label>

                  <div className="password-container">
                    <ValidatedInput
                      limit={72}
                      id="password"
                      name="password"
                      type={showPassword ? "text" : "password"}
                      placeholder="Create a password"
                      value={formData.password}
                      onChange={handleChange}
                    />

                    <button
                      type="button"
                      className="eye-button"
                      onClick={() => setShowPassword((current) => !current)}
                      aria-label={
                        showPassword ? "Hide password" : "Show password"
                      }
                    >
                      {showPassword ? (
                        <svg
                          viewBox="0 0 24 24"
                          width="21"
                          height="21"
                          fill="none"
                          stroke="currentColor"
                          strokeWidth="2"
                        >
                          <path d="M3 3l18 18" />

                          <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8" />

                          <path d="M9.9 4.2A10.8 10.8 0 0 1 12 4c6.5 0 10 8 10 8a17.4 17.4 0 0 1-2.1 3.2" />

                          <path d="M6.6 6.6C3.8 8.4 2 12 2 12s3.5 8 10 8c1.5 0 2.8-.4 4-.9" />
                        </svg>
                      ) : (
                        <svg
                          viewBox="0 0 24 24"
                          width="21"
                          height="21"
                          fill="none"
                          stroke="currentColor"
                          strokeWidth="2"
                        >
                          <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12z" />

                          <circle cx="12" cy="12" r="3" />
                        </svg>
                      )}
                    </button>
                  </div>
                </div>

                <div className="form-group">
                  <label htmlFor="confirmPassword">Confirm Password *</label>

                  <div className="password-container">
                    <ValidatedInput
                      limit={72}
                      id="confirmPassword"
                      name="confirmPassword"
                      type={showConfirmPassword ? "text" : "password"}
                      placeholder="Confirm your password"
                      value={formData.confirmPassword}
                      onChange={handleChange}
                    />

                    <button
                      type="button"
                      className="eye-button"
                      onClick={() =>
                        setShowConfirmPassword((current) => !current)
                      }
                      aria-label={
                        showConfirmPassword ? "Hide password" : "Show password"
                      }
                    >
                      {showConfirmPassword ? (
                        <svg
                          viewBox="0 0 24 24"
                          width="21"
                          height="21"
                          fill="none"
                          stroke="currentColor"
                          strokeWidth="2"
                        >
                          <path d="M3 3l18 18" />

                          <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8" />

                          <path d="M9.9 4.2A10.8 10.8 0 0 1 12 4c6.5 0 10 8 10 8a17.4 17.4 0 0 1-2.1 3.2" />

                          <path d="M6.6 6.6C3.8 8.4 2 12 2 12s3.5 8 10 8c1.5 0 2.8-.4 4-.9" />
                        </svg>
                      ) : (
                        <svg
                          viewBox="0 0 24 24"
                          width="21"
                          height="21"
                          fill="none"
                          stroke="currentColor"
                          strokeWidth="2"
                        >
                          <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12z" />

                          <circle cx="12" cy="12" r="3" />
                        </svg>
                      )}
                    </button>
                  </div>
                </div>
              </div>

              {/* Department / Office */}

              <div className="form-row">
                <div className="form-group">
                  <label htmlFor="department">Department</label>

                  <ValidatedInput
                    id="department"
                    name="department"
                    type="text"
                    placeholder="School of Management"
                    value={formData.department}
                    onChange={handleChange}
                  />
                </div>

                <div className="form-group">
                  <label htmlFor="officeNumber">Office Number</label>

                  <ValidatedInput
                    id="officeNumber"
                    name="officeNumber"
                    type="text"
                    placeholder="Jacobs 210"
                    value={formData.officeNumber}
                    onChange={handleChange}
                  />
                </div>
              </div>

              {/* Availability */}

              <div className="form-group">
                <label htmlFor="availability">Availability</label>

                <ValidatedTextarea
                  id="availability"
                  name="availability"
                  placeholder="Example: Monday and Wednesday, 1 PM - 4 PM"
                  value={formData.availability}
                  onChange={handleChange}
                />
              </div>

              {/* Error / Success */}

              {error && <p className="error-message">{error}</p>}

              {message && <p className="success-message">{message}</p>}

              {/* Submit */}

              <button
                type="submit"
                className="advisor-register-button"
                disabled={loading}
              >
                {loading ? "Checking..." : "Verify Advisor Email"}
              </button>

              <p className="login-link">
                Already have an account?{" "}
                <a href={partner ? "#/school-login" : "#/login"}>Log in</a>
              </p>
            </form>
          ) : (
            /* =========================
               VERIFICATION FORM
               ========================= */

            <form className="verification-form" onSubmit={handleVerification}>
              <h2>Verify Your Email</h2>

              <p>Enter the 6-digit verification code sent to:</p>

              <strong>{partner ? formData.backupEmail : formData.email}</strong>
              {partnerVerified && (
                <p>
                  <a href="#/school-login">Back to school login</a>
                </p>
              )}
              {partner && !partnerVerified && (
                <button
                  type="button"
                  disabled={loading || partnerVerified}
                  onClick={resendBackupCode}
                >
                  Resend code
                </button>
              )}

              <ValidatedInput
                className="verification-input"
                disabled={partnerVerified}
                type="text"
                inputMode="numeric"
                maxLength={6}
                placeholder="6-digit code"
                value={verificationCode}
                onChange={(event) => {
                  const numbersOnly = event.target.value.replace(/\D/g, "");

                  setVerificationCode(numbersOnly);
                }}
              />

              {error && <p className="error-message">{error}</p>}

              {message && <p className="success-message">{message}</p>}

              <button
                type="submit"
                className="advisor-register-button"
                disabled={loading || partnerVerified}
              >
                {partnerVerified
                  ? "Email verified"
                  : loading
                    ? "Verifying..."
                    : "Verify and Create Account"}
              </button>

              <button
                type="button"
                className="back-button"
                disabled={partnerVerified}
                onClick={() => {
                  setVerificationStep(false);

                  setError("");
                  setMessage("");
                }}
              >
                Back
              </button>
            </form>
          )}
        </section>
      </main>
    </div>
  );
}
