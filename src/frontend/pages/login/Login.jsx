import { ValidatedInput } from "../../components/ValidatedField.jsx";
import {
  schoolRuntime,
  enterSchoolRuntime,
  ubLoginUrl,
} from "../../lib/schoolRuntime.js";
import React, { useState } from "react";
import logo from "../../../assets/images/flow-logo.png";
import { logoutNoticeKey, requestApi, requestLogin } from "../../lib/api.js";
import {
  destinationAfterLogin,
  loginRoleForDestination,
} from "../../lib/featureDestinations.js";
import { partnerLoginError, partnerSchools } from "../partner-login/schools.js";

const partnerEnabled = import.meta.env.VITE_PARTNER_SCHOOLS !== "0";
// Public demo builds (VITE_DEMO=1) offer ready-made accounts with sample data.
const demoAccounts =
  import.meta.env.VITE_DEMO === "1"
    ? [
        {
          role: "student",
          email: "alex.morgan@flowdemo.app",
          name: "Alex Morgan",
          detail: "Junior, Accounting",
        },
        {
          role: "advisor",
          email: "taylor.brooks@flowdemo.app",
          name: "Taylor Brooks",
          detail: "Academic advisor",
        },
      ]
    : null;
const demoPassword = "FlowDemo2026!";

function takeLogoutNotice() {
  try {
    const notice = sessionStorage.getItem(logoutNoticeKey) || "";
    sessionStorage.removeItem(logoutNoticeKey);
    return notice;
  } catch {
    return "";
  }
}
export default function Login({ partner = Boolean(schoolRuntime) }) {
  const [school, setSchool] = useState(schoolRuntime?.key || "");
  const requestedDestination = new URLSearchParams(
    window.location.hash.split("?")[1] || "",
  ).get("next");
  const [role, setRole] = useState(() =>
    loginRoleForDestination(requestedDestination),
  );
  const [email, setEmail] = useState("");
  const [password, setPassword] = useState("");
  const [showPassword, setShowPassword] = useState(false);
  const [pending, setPending] = useState(false);
  const [demoRole, setDemoRole] = useState("");
  const showDemo = Boolean(demoAccounts) && !partner;
  const [error, setError] = useState("");
  const [notice, setNotice] = useState(takeLogoutNotice);
  async function submit(event) {
    event.preventDefault();
    if (pending) return;
    setError("");
    setNotice("");
    if (partner) {
      const error = partnerLoginError(school, email);
      if (error) {
        setError(error);
        return;
      }
      setPending(true);
      try {
        const path = "controllers/partner-auth/login.php";
        const { csrfToken } = await requestApi(path);
        const result = await requestApi(path, {
          headers: { "X-CSRF-Token": csrfToken },
          method: "POST",
          json: { school, role, email: email.trim().toLowerCase(), password },
        });
        if (!result.success) throw new Error("Unable to sign in.");
        if (result.runtimeReady || schoolRuntime) {
          const session = await requestApi(
            "controllers/partner-auth/session.php",
          );
          await enterSchoolRuntime(school, session.csrfToken);
        } else window.location.hash = "/school-workspace";
      } catch (error) {
        setError(error.message);
      } finally {
        setPending(false);
      }
      return;
    }
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.trim())) {
      setError("Please enter a valid email address.");
      return;
    }
    await signIn({ email: email.trim().toLowerCase(), password, role });
  }
  async function signIn(credentials) {
    setPending(true);
    try {
      const result = await requestLogin(credentials);
      const destination = destinationAfterLogin(
        result.role,
        requestedDestination,
      );
      if (destination) window.location.hash = "/" + destination;
      else
        setError(
          "You are signed in, but the " +
            result.role +
            " dashboard is not available yet.",
        );
    } catch (error) {
      setError(error.message);
    } finally {
      setPending(false);
    }
  }
  return (
    <div className="login-page">
      <a className="login-brand" href="#/home" aria-label="Flow homepage">
        <img src={logo} alt="Flow" />
      </a>

      <main
        className={
          "login-container" + (showDemo ? " login-container-demo" : "")
        }
      >
        <form className="login-card" onSubmit={submit}>
          <h1>{partner ? "School login" : "Welcome Back"}</h1>

          <p className="subtitle" id="loginSubtitle">
            {partner
              ? "Choose your school and sign in to Flow."
              : `Sign in to your ${role} Flow account`}
          </p>

          <div className="account-type-section">
            <label className="account-type-label"> Account Type </label>

            <div className="role-selector">
              <button
                type="button"
                className={
                  "role-button" + (role === "student" ? " active" : "")
                }
                aria-pressed={role === "student"}
                onClick={() => setRole("student")}
                data-role="student"
              >
                Student
              </button>

              <button
                type="button"
                className={
                  "role-button" + (role === "advisor" ? " active" : "")
                }
                aria-pressed={role === "advisor"}
                onClick={() => setRole("advisor")}
                data-role="advisor"
              >
                Advisor
              </button>
            </div>
          </div>
          {partner && (
            <>
              <label htmlFor="school">School</label>
              <select
                className="login-school-select"
                id="school"
                value={school}
                required
                onChange={(event) => {
                  setSchool(event.target.value);
                  setError("");
                }}
              >
                <option value="">Choose your school</option>
                {Object.entries(partnerSchools).map(([key, value]) => (
                  <option key={key} value={key}>
                    {value.name}
                  </option>
                ))}
              </select>
            </>
          )}
          <label htmlFor="email"> Email </label>

          <ValidatedInput
            type="email"
            id="email"
            required
            value={email}
            onChange={(event) => setEmail(event.target.value)}
            placeholder={
              partner
                ? partnerSchools[school]
                  ? "you@" + partnerSchools[school].domain
                  : "Your school email"
                : "you@example.com"
            }
            autoComplete="email"
          />

          <label htmlFor="password"> Password </label>

          <div className="password-container">
            <ValidatedInput
              type={showPassword ? "text" : "password"}
              limit={partner ? 72 : 4096}
              id="password"
              required
              value={password}
              onChange={(event) => setPassword(event.target.value)}
              placeholder="••••••••"
              autoComplete="current-password"
            />

            <button
              type="button"
              id="togglePassword"
              className="eye-button"
              aria-label={showPassword ? "Hide password" : "Show password"}
              aria-pressed={showPassword}
              onClick={() => setShowPassword(!showPassword)}
            >
              <svg
                id="eyeIcon"
                viewBox="0 0 24 24"
                width="21"
                height="21"
                fill="none"
                stroke="currentColor"
                strokeWidth="2"
              >
                <path d="M2 12s3.5-6 10-6 10 6 10 6-3.5 6-10 6S2 12 2 12z"></path>

                <circle cx="12" cy="12" r="3"></circle>
              </svg>
            </button>
          </div>

          <div className="login-options">
            <a href={partner ? "#/school-recovery" : "#/forgot-password"}>
              Forgot password?
            </a>
          </div>

          {notice && (
            <p className="logout-notice" role="status">
              {notice}
            </p>
          )}

          <p id="errorMessage" className="error-message" role="alert">
            {error}
          </p>

          <button
            type="submit"
            className="login-button"
            id="loginButton"
            disabled={pending}
          >
            {pending ? "Logging in…" : "Log in"}
          </button>

          <div className="divider"></div>

          {partner ? (
            <p className="signup-text">
              <a
                href={
                  role === "advisor"
                    ? "#/school-advisor-register"
                    : "#/school-register"
                }
              >
                {role === "advisor"
                  ? "Register as Advisor"
                  : "Sign Up as Student"}
              </a>
              {" · "}
              <a className="login-back-to-ub" href={ubLoginUrl}>
                Back to main login
              </a>
            </p>
          ) : (
            <p className="signup-text">
              Don't have an account?{" "}
              {role === "advisor" ? (
                <a href="#/advisor-register">Register as Advisor</a>
              ) : (
                <a href="#/register">Sign Up as Student</a>
              )}
            </p>
          )}
          {!partner && partnerEnabled && (
            <p className="signup-text">
              <a href="#/school-login">
                Signing in from a partner school? Click here
              </a>
            </p>
          )}
        </form>
        {showDemo && (
          <aside className="login-demo" aria-labelledby="login-demo-title">
            <div className="login-demo-header">
              <span className="login-demo-badge">Live demo</span>
              <h2 id="login-demo-title">Explore Flow in one click</h2>
              <p>No sign-up needed. Pick an account to look around.</p>
            </div>
            <div className="login-demo-accounts">
              {demoAccounts.map((account) => (
                <button
                  key={account.role}
                  type="button"
                  className={"login-demo-account is-" + account.role}
                  disabled={pending}
                  aria-label={`Sign in as demo ${account.role} ${account.name}`}
                  onClick={() => {
                    if (pending) return;
                    setError("");
                    setNotice("");
                    setRole(account.role);
                    setDemoRole(account.role);
                    signIn({
                      email: account.email,
                      password: demoPassword,
                      role: account.role,
                    });
                  }}
                >
                  <span className="login-demo-avatar" aria-hidden="true">
                    {account.name
                      .split(" ")
                      .map((part) => part[0])
                      .join("")}
                  </span>
                  <span className="login-demo-text">
                    <span className="login-demo-role">{account.role}</span>
                    <strong>{account.name}</strong>
                    <span className="login-demo-detail">
                      {pending && demoRole === account.role
                        ? "Signing in…"
                        : account.detail}
                    </span>
                  </span>
                  <span className="login-demo-arrow" aria-hidden="true">
                    →
                  </span>
                </button>
              ))}
            </div>
            <p className="login-demo-note">Sample data · resets regularly</p>
          </aside>
        )}
      </main>
    </div>
  );
}
