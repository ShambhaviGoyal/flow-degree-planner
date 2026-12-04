import CalendarEstimateNotice from "../../components/CalendarEstimateNotice.jsx";
import { termError } from "../../lib/validation.js";
import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import React, { useEffect, useRef, useState } from "react";
import logo from "../../../assets/images/flow-logo.png";
import { requestApi } from "../../lib/api.js";
import Field from "../../components/Field.jsx";
import InterestTags from "../../components/InterestTags.jsx";
import ReviewSection from "../../components/ReviewSection.jsx";
import { steps, initialProfile } from "./profile.js";

import { partnerLoginError, partnerSchools } from "../partner-login/schools.js";
import { partnerRegistrationRequest } from "../partner-login/registrationApi.js";

export default function StudentRegistration({
  partner = Boolean(schoolRuntime),
}) {
  const [profile, setProfile] = useState(() =>
    partner
      ? {
          ...initialProfile,
          school: schoolRuntime?.key || "",
          backupEmail: "",
          programs: [
            {
              id: 1,
              type: "Major",
              name: schoolRuntime?.program || "",
              department: "",
              catalogYear: "2026",
            },
          ],
        }
      : initialProfile,
  );
  const [verifyBackup, setVerifyBackup] = useState(false);
  const [code, setCode] = useState("");
  const [step, setStep] = useState(0);
  const [errors, setErrors] = useState({});
  const [saveMessage, setSaveMessage] = useState("");
  const [saving, setSaving] = useState(false);
  const [saved, setSaved] = useState(false);
  const endpoint =
    "controllers/student-registration/student-create-account.php";
  useEffect(() => {
    if (partner) return;
    const controller = new AbortController();
    requestApi(endpoint, { signal: controller.signal })
      .then(() => {
        setSaveMessage("");
      })
      .catch((error) => {
        if (error.name !== "AbortError") setSaveMessage(error.message);
      });
    return () => controller.abort();
  }, [partner]);
  async function saveProfile() {
    if (saving || saved) return;
    setSaving(true);
    setSaveMessage("");
    try {
      if (partner) {
        const result = await partnerRegistrationRequest(
          verifyBackup
            ? { action: "verify", code }
            : {
                action: "start",
                school: profile.school,
                role: "student",
                email: profile.email,
                backupEmail: profile.backupEmail,
                password: profile.password,
                firstName: profile.firstName,
                lastName: profile.lastName,
                preferredName: profile.preferredName,
                universityId: profile.universityId,
                classYear: profile.classYear,
                graduationSeason: profile.graduationSeason,
                graduationYear: profile.graduationYear,
                summary: profile.summary,
                careerGoals: profile.careerGoals,
                comments: profile.comments,
                interests: profile.interests,
                careerInterests: profile.careerInterests,
              },
        );
        setSaveMessage(result.message);
        if (verifyBackup) setSaved(true);
        else {
          setProfile((current) => ({ ...current, password: "" }));
          setVerifyBackup(true);
        }
        return;
      }
      const session = await requestApi(endpoint);
      const result = await requestApi(endpoint, {
        method: "POST",
        fields: { profile: JSON.stringify(profile) },
        headers: { "X-CSRF-Token": session.csrfToken },
      });
      setProfile((current) => ({ ...current, password: "" }));
      setSaved(true);
      setSaveMessage(result.message);
    } catch (error) {
      setSaveMessage(error.message);
    } finally {
      setSaving(false);
    }
  }
  async function resendBackupCode() {
    if (saving) return;
    setSaving(true);
    try {
      const result = await partnerRegistrationRequest({ action: "resend" });
      setSaveMessage(result.message);
      setCode("");
    } catch (error) {
      setSaveMessage(error.message);
    } finally {
      setSaving(false);
    }
  }
  const heading = useRef(null);
  const nextId = useRef(2);
  const update = (name, value) => {
    setSaved(false);
    setProfile((current) => ({ ...current, [name]: value }));
    setErrors((current) => ({ ...current, [name]: undefined }));
  };
  const input = (name, label, props = {}) => (
    <Field
      name={name}
      label={label}
      value={profile[name]}
      onChange={(event) => update(name, event.target.value)}
      error={errors[name]}
      {...props}
    />
  );
  function navigate(next) {
    setErrors({});
    setStep(next);
    requestAnimationFrame(() => {
      heading.current?.focus();
      heading.current?.scrollIntoView({ block: "start", behavior: "smooth" });
    });
  }
  function advance(event) {
    event.preventDefault();
    const found = {};
    const invalid = document.querySelector('[data-flow-invalid="true"]');
    if (invalid) {
      invalid.focus();
      return;
    }
    const graduation =
      profile.graduationYear && profile.graduationSeason
        ? termError(
            profile.graduationSeason,
            profile.graduationYear,
            "planned",
            null,
            profile.school || schoolRuntime?.key || "ub",
          )
        : "";
    if (graduation) found.graduationYear = graduation;

    if (step === 0) {
      if (partner) {
        const emailError = partnerLoginError(profile.school, profile.email);
        if (emailError) found.email = emailError;
        if (
          !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(profile.backupEmail.trim()) ||
          profile.backupEmail.trim().toLowerCase() ===
            profile.email.trim().toLowerCase()
        )
          found.backupEmail =
            "Enter a valid backup email different from your school email.";
      } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(profile.email.trim()))
        found.email = "Enter a valid email address.";
      const passwordBytes = new TextEncoder().encode(profile.password).length;
      if (
        passwordBytes < 8 ||
        passwordBytes > 72 ||
        profile.password.includes("\0")
      )
        found.password =
          "Use a password between 8 and 72 bytes without null characters.";
    }
    if (step === 1) {
      for (const name of ["firstName", "lastName", "universityId"])
        if (!profile[name].trim()) found[name] = "Please fill in this field.";
    }
    if (step === 2) {
      for (const name of ["classYear", "graduationSeason", "graduationYear"])
        if (!profile[name]) found[name] = "Please select an option.";
      if (profile.graduationYear && !/^\d{4}$/.test(profile.graduationYear))
        found.graduationYear = "Enter a four-digit year.";
      profile.programs.forEach((program) => {
        if (!program.name.trim())
          found[`program-${program.id}`] = "Enter the name of your program.";
      });
    }
    if (Object.keys(found).length) {
      setErrors(found);
      requestAnimationFrame(() =>
        document.querySelector('[aria-invalid="true"]')?.focus(),
      );
      return;
    }
    navigate(step + 1);
  }
  function updateProgram(id, key, value) {
    update(
      "programs",
      profile.programs.map((program) =>
        program.id === id ? { ...program, [key]: value } : program,
      ),
    );
    setErrors((current) => ({ ...current, [`program-${id}`]: undefined }));
  }
  return (
    <div className="registration-page">
      <header className="header">
        <a
          href="#/home"
          aria-label="Flow homepage"
          className="registration-brand"
        >
          <img src={logo} alt="Flow" />
        </a>
        <span className="header-badge">Student registration</span>
      </header>
      <main className="layout">
        <section className="form-card" aria-labelledby="registration-heading">
          <div className="registration-title">
            <h1 id="registration-heading">Create Your Student Profile</h1>
            <p>Start planning your degree journey</p>
          </div>
          <ol className="steps">
            {steps.map((name, index) => (
              <li
                key={name}
                className={
                  index === step ? "current" : index < step ? "done" : ""
                }
                aria-current={index === step ? "step" : undefined}
              >
                <span className="step-number">
                  {index < step ? "✓" : index + 1}
                </span>
                <strong>{name}</strong>
              </li>
            ))}
          </ol>
          <div className="card-topline">
            <span>
              STEP {step + 1} OF {steps.length}
            </span>
            <span>
              {step === 3
                ? "Optional details"
                : step === 4
                  ? "Your profile preview"
                  : "* Required fields"}
            </span>
          </div>
          <div className="progress" aria-hidden="true">
            <span style={{ width: `${((step + 1) / steps.length) * 100}%` }} />
          </div>
          <h2 id="step-heading" ref={heading} tabIndex="-1">
            {
              [
                "Create your account",
                "Let’s get to know you",
                "Where are you headed?",
                "What are you curious about?",
                "Looking good, " +
                  (profile.preferredName.trim() || profile.firstName.trim()) +
                  ".",
              ][step]
            }
          </h2>
          <p className="subtitle">
            {
              [
                partner
                  ? "Use your school email and enter a backup email for verification."
                  : "Use your email and choose a password with at least 8 characters.",
                "Start with your student information.",
                "Tell us what you’re studying and when you plan to graduate.",
                "Share the things you’d like to explore. You can skip these for now.",
                "Take a moment to review the information you entered.",
              ][step]
            }
          </p>
          {partner && verifyBackup ? (
            <form
              onSubmit={(event) => {
                event.preventDefault();
                saveProfile();
              }}
            >
              <h3>Verify your backup email</h3>
              <p>Verification address: {profile.backupEmail}</p>
              {!saved && (
                <>
                  <label htmlFor="school-verification-code">
                    Verification code
                  </label>
                  <ValidatedInput
                    id="school-verification-code"
                    inputMode="numeric"
                    pattern="[0-9]{6}"
                    maxLength={6}
                    value={code}
                    onChange={(event) => setCode(event.target.value)}
                    required
                  />
                  <button className="primary" type="submit" disabled={saving}>
                    Verify backup email
                  </button>
                  <button
                    className="secondary"
                    type="button"
                    disabled={saving}
                    onClick={resendBackupCode}
                  >
                    Resend code
                  </button>
                </>
              )}
              <p role="status">{saveMessage}</p>
              {saved && <a href="#/school-login">Back to school login</a>}
            </form>
          ) : step < 4 ? (
            <form onSubmit={advance} noValidate>
              {step === 0 && (
                <>
                  {partner && (
                    <div className="field">
                      <label htmlFor="partner-school">School</label>
                      <select
                        id="partner-school"
                        value={profile.school}
                        onChange={(event) => {
                          const school = event.target.value;
                          setProfile((current) => ({
                            ...current,
                            school,
                            programs: [
                              {
                                id: 1,
                                type: "Major",
                                name: partnerSchools[school]?.program ?? "",
                                department: "",
                                catalogYear: "2026",
                              },
                            ],
                          }));
                        }}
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
                  {input(
                    "email",
                    partner ? "School email address" : "Email address",
                    {
                      required: true,
                      type: "email",
                      autoComplete: "email",
                      maxLength: 254,
                      placeholder: partner
                        ? "Your school email"
                        : "you@example.com",
                    },
                  )}
                  {partner &&
                    input("backupEmail", "Backup email", {
                      type: "email",
                      autoComplete: "off",
                      maxLength: 254,
                      required: true,
                    })}
                  {input("password", "Password", {
                    required: true,
                    type: "password",
                    autoComplete: "new-password",
                    minLength: 8,
                    maxLength: 72,
                  })}
                </>
              )}
              {step === 1 && (
                <>
                  <div className="grid">
                    {input("firstName", "First name", {
                      required: true,
                      autoComplete: "given-name",
                      maxLength: 100,
                    })}
                    {input("lastName", "Last name", {
                      required: true,
                      autoComplete: "family-name",
                      maxLength: 100,
                    })}
                  </div>
                  {input("preferredName", "Preferred name", {
                    placeholder: "What should we call you?",
                    maxLength: 100,
                  })}
                  <div className="grid">
                    {input(
                      "universityId",
                      partner ? "School student ID" : "Student ID",
                      {
                        required: true,
                        maxLength: 50,
                        placeholder: partner
                          ? "Your school student ID"
                          : "Your student ID",
                      },
                    )}
                  </div>
                  <label className="textarea-label" htmlFor="summary">
                    A little about you <span>optional</span>
                  </label>
                  <ValidatedTextarea
                    id="summary"
                    value={profile.summary}
                    onChange={(event) => update("summary", event.target.value)}
                    placeholder="Anything you’d like us to know about your academic journey?"
                    maxLength={partner ? 1000 : 10000}
                  />
                </>
              )}
              {step === 2 && (
                <>
                  <div className="grid">
                    {input("classYear", "Class year", {
                      required: true,
                      children: (
                        <>
                          <option value="">Select class year</option>
                          {[
                            "Freshman",
                            "Sophomore",
                            "Junior",
                            "Senior",
                            "Graduate",
                          ].map((value) => (
                            <option key={value}>{value}</option>
                          ))}
                        </>
                      ),
                    })}
                  </div>
                  <h3 className="section-title">Expected graduation</h3>
                  <CalendarEstimateNotice
                    schoolKey={profile.school || schoolRuntime?.key || "ub"}
                  />
                  <div className="grid">
                    {input("graduationSeason", "Term", {
                      required: true,
                      children: (
                        <>
                          <option value="">Select term</option>
                          {["Spring", "Summer", "Fall", "Winter"].map(
                            (value) => (
                              <option key={value}>{value}</option>
                            ),
                          )}
                        </>
                      ),
                    })}
                    {input("graduationYear", "Year", {
                      required: true,
                      inputMode: "numeric",
                      maxLength: 4,
                      calendarYear: true,
                      placeholder: "2028",
                    })}
                  </div>
                  <div className="section-heading">
                    <h3>Your programs</h3>
                    {!partner && (
                      <button
                        className="text-button"
                        type="button"
                        onClick={() =>
                          update("programs", [
                            ...profile.programs,
                            {
                              id: nextId.current++,
                              type: "Minor",
                              name: "",
                              department: "",
                              catalogYear: "",
                            },
                          ])
                        }
                      >
                        + Add program
                      </button>
                    )}
                  </div>
                  <p className="muted">
                    {partner
                      ? "Your school’s starter program is selected for you."
                      : "Add your majors, minors, or certificates."}
                  </p>
                  {profile.programs.map((program, index) => (
                    <fieldset
                      className="program"
                      key={program.id}
                      disabled={partner}
                    >
                      <legend>Program {index + 1}</legend>
                      {profile.programs.length > 1 && (
                        <button
                          type="button"
                          className="remove"
                          aria-label={`Remove program ${index + 1}`}
                          onClick={() =>
                            update(
                              "programs",
                              profile.programs.filter(
                                (item) => item.id !== program.id,
                              ),
                            )
                          }
                        >
                          Remove
                        </button>
                      )}
                      <div className="grid">
                        <Field
                          name={`type-${program.id}`}
                          label="Program type"
                          value={program.type}
                          onChange={(event) =>
                            updateProgram(
                              program.id,
                              "type",
                              event.target.value,
                            )
                          }
                        >
                          {["Major", "Minor", "Certificate"].map((value) => (
                            <option key={value}>{value}</option>
                          ))}
                        </Field>
                        <Field
                          name={`program-${program.id}`}
                          label="Program name"
                          required
                          value={program.name}
                          maxLength={150}
                          placeholder="e.g. Business Administration"
                          error={errors[`program-${program.id}`]}
                          onChange={(event) =>
                            updateProgram(
                              program.id,
                              "name",
                              event.target.value,
                            )
                          }
                        />
                      </div>
                      <div className="grid">
                        <Field
                          name={`department-${program.id}`}
                          label="Department (optional)"
                          maxLength={150}
                          value={program.department}
                          onChange={(event) =>
                            updateProgram(
                              program.id,
                              "department",
                              event.target.value,
                            )
                          }
                        />
                        <Field
                          name={`catalog-${program.id}`}
                          label="Catalog year (optional)"
                          maxLength={20}
                          placeholder="2026–2027"
                          calendarYear
                          value={program.catalogYear}
                          onChange={(event) =>
                            updateProgram(
                              program.id,
                              "catalogYear",
                              event.target.value,
                            )
                          }
                        />
                      </div>
                    </fieldset>
                  ))}
                </>
              )}
              {step === 3 && (
                <>
                  <InterestTags
                    maxItems={partner ? 25 : 50}
                    title="Academic interests"
                    description="Subjects and activities you’d like to explore."
                    values={profile.interests}
                    onChange={(value) => update("interests", value)}
                    suggestions={[
                      "Data & analytics",
                      "Entrepreneurship",
                      "Design",
                      "Technology",
                      "Market research",
                    ]}
                  />
                  <InterestTags
                    maxItems={partner ? 25 : 50}
                    title="Career interests"
                    description="No commitment needed. What possibilities interest you?"
                    values={profile.careerInterests}
                    onChange={(value) => update("careerInterests", value)}
                    suggestions={[
                      "Consulting",
                      "Finance",
                      "Marketing",
                      "Product management",
                      "Research",
                    ]}
                  />
                  <label className="textarea-label" htmlFor="goals">
                    Your career goals <span>optional</span>
                  </label>
                  <ValidatedTextarea
                    id="goals"
                    value={profile.careerGoals}
                    onChange={(event) =>
                      update("careerGoals", event.target.value)
                    }
                    placeholder="What would you like to work toward? It’s okay if you’re still figuring it out."
                    maxLength={partner ? 1000 : 10000}
                  />
                  <label className="textarea-label" htmlFor="comments">
                    Anything else? <span>optional</span>
                  </label>
                  <ValidatedTextarea
                    id="comments"
                    value={profile.comments}
                    onChange={(event) => update("comments", event.target.value)}
                    placeholder="Share any additional comments."
                    maxLength={partner ? 1000 : 10000}
                  />
                </>
              )}
              <div className="actions">
                {step > 0 ? (
                  <button
                    className="secondary"
                    type="button"
                    onClick={() => navigate(step - 1)}
                  >
                    ← Back
                  </button>
                ) : (
                  <span className="muted">Make it yours.</span>
                )}
                <button className="primary" type="submit">
                  {step === 3 ? "Review profile" : "Continue"}{" "}
                  <span aria-hidden="true">→</span>
                </button>
              </div>
            </form>
          ) : (
            <>
              <ReviewSection title="Account" edit={() => navigate(0)}>
                <dl>
                  <dt>Email</dt>
                  <dd>{profile.email}</dd>
                  <dt>Password</dt>
                  <dd>Hidden for your security</dd>
                </dl>
              </ReviewSection>
              <ReviewSection title="About you" edit={() => navigate(1)}>
                <dl>
                  <dt>Name</dt>
                  <dd>
                    {profile.firstName} {profile.lastName}
                  </dd>
                  <dt>Preferred name</dt>
                  <dd>{profile.preferredName || "Not provided"}</dd>
                  <dt>{partner ? "School student ID" : "Student ID"}</dt>
                  <dd>{profile.universityId}</dd>
                  <dt>About you</dt>
                  <dd>{profile.summary || "Not provided"}</dd>
                </dl>
              </ReviewSection>
              <ReviewSection title="Your academics" edit={() => navigate(2)}>
                <dl>
                  <dt>Class year</dt>
                  <dd>{profile.classYear}</dd>
                  <dt>Graduation</dt>
                  <dd>
                    {profile.graduationSeason} {profile.graduationYear}
                  </dd>
                </dl>
                {profile.programs.map((program) => (
                  <div className="review-program" key={program.id}>
                    <span className="mini-badge">{program.type}</span>
                    <strong>{program.name}</strong>
                    {program.department && <p>{program.department}</p>}
                    {program.catalogYear && (
                      <p>Catalog year: {program.catalogYear}</p>
                    )}
                  </div>
                ))}
              </ReviewSection>
              <ReviewSection title="Interests & goals" edit={() => navigate(3)}>
                <dl>
                  <dt>Academic interests</dt>
                  <dd>{profile.interests.join(", ") || "Not provided"}</dd>
                  <dt>Career interests</dt>
                  <dd>
                    {profile.careerInterests.join(", ") || "Not provided"}
                  </dd>
                  <dt>Career goals</dt>
                  <dd>{profile.careerGoals || "Not provided"}</dd>
                  <dt>Comments</dt>
                  <dd>{profile.comments || "Not provided"}</dd>
                </dl>
              </ReviewSection>
              <div className="preview-note" role="status">
                {saveMessage ||
                  "Review your information, then select Create account."}

                {saved && !partner && (
                  <a href="#/profile"> View student profile</a>
                )}
              </div>
              <div className="actions">
                <button className="secondary" onClick={() => navigate(3)}>
                  ← Back
                </button>
                <button
                  className="primary"
                  onClick={saveProfile}
                  disabled={saving || saved}
                >
                  {saving
                    ? "Saving…"
                    : saved
                      ? "Account created ✓"
                      : "Create account"}
                </button>
              </div>
            </>
          )}
        </section>
      </main>
      <footer>
        Flow · A clearer path to your degree
        <span>
          Select Create account to store your information. Unsaved answers clear
          when you refresh.
        </span>
      </footer>
    </div>
  );
}
