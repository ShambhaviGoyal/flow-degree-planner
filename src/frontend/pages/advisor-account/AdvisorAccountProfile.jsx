import { listError } from "../../lib/validation.js";
import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import React, { useEffect, useRef, useState } from "react";
import AdvisorHeader from "../../components/AdvisorHeader.jsx";
import { requestApi } from "../../lib/api.js";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import ProfileDialog from "./AdvisorProfileDialog.jsx";
import { monthLabel, profileDateLabel } from "./advisorAccount.js";
import "../student-profile/profile-editor.css";
import "./advisor-account.css";
const endpoint = "controllers/advisor-profile/profile.php";
export default function AdvisorAccountProfile() {
  const [data, setData] = useState(null);
  const [loadError, setLoadError] = useState("");
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");
  const [editing, setEditing] = useState(null);
  const [draft, setDraft] = useState({});
  const [busy, setBusy] = useState(false);
  const [studentPreview, setStudentPreview] = useState(false);
  const [hideConfirm, setHideConfirm] = useState(false);
  const mounted = useRef(true);
  const pending = useRef(false);
  useEffect(() => {
    mounted.current = true;
    const controller = new AbortController();
    requestApi(endpoint, { signal: controller.signal })
      .then(setData)
      .catch((e) => {
        if (e.name !== "AbortError") setLoadError(e.message);
      });
    return () => {
      mounted.current = false;
      controller.abort();
    };
  }, []);
  async function reload() {
    try {
      setData(await requestApi(endpoint));
      setLoadError("");
      setError("");
      setEditing(null);
      setHideConfirm(false);
    } catch (e) {
      setLoadError(e.message);
    }
  }
  function edit(kind) {
    setDraft({
      aboutMe: data.profile.aboutMe,
      interests: data.profile.interests.join(", "),
      message: data.profile.message,
    });
    setError("");
    setEditing(kind);
  }
  async function save(action) {
    if (pending.current || !data) return;
    if (action === "save_profile") {
      const problem = listError(
        draft.interests
          .split(",")
          .map((x) => x.trim())
          .filter(Boolean),
        100,
        20,
        "Advisor interests",
      );
      if (problem) {
        setError(problem);
        return;
      }
    }
    pending.current = true;
    setBusy(true);
    setError("");
    setNotice("");
    const fields = { action, revision: String(data.profile.revision) };
    if (action === "save_profile") {
      fields.aboutMe = draft.aboutMe;
      fields.interests = JSON.stringify(
        draft.interests
          .split(",")
          .map((x) => x.trim())
          .filter(Boolean),
      );
    }
    if (action === "publish_message") fields.message = draft.message;
    try {
      const next = await requestApi(endpoint, {
        method: "POST",
        headers: { "X-CSRF-Token": data.csrfToken },
        fields,
      });
      if (!mounted.current) return;
      setData(next);
      setEditing(null);
      setHideConfirm(false);
      setNotice(
        action === "save_profile"
          ? "Your advisor profile has been saved."
          : action === "publish_message"
            ? "Your message has been published to your advised students."
            : "Your message is hidden from students. You can republish it later.",
      );
    } catch (e) {
      if (mounted.current) setError(e.message);
    } finally {
      pending.current = false;
      if (mounted.current) setBusy(false);
    }
  }
  const profile = data?.profile;
  const initials = profile?.name
    .split(" ")
    .map((x) => x[0])
    .slice(0, 2)
    .join("");
  return (
    <>
      <AdvisorHeader active="#/advisor-account" displayName={profile?.name} />
      <main
        id="main-content"
        tabIndex={-1}
        className="courses-page availability-page advisor-profile-page advisor-account-page"
      >
        {loadError ? (
          <div className="courses-card availability-card">
            <h1>Advisor profile</h1>
            <p role="alert">{loadError}</p>
            <button className="availability-secondary" onClick={reload}>
              Try again
            </button>
          </div>
        ) : !profile ? (
          <p role="status">Loading your advisor profile…</p>
        ) : (
          <>
            <div className="courses-heading">
              <div>
                <div className="advisor-account-label">Advisor profile</div>
                <h1>{profile.name}</h1>
                <p>
                  Academic Advisor
                  {profile.department ? ` · ${profile.department}` : ""}
                </p>
              </div>
              <button
                className="availability-primary"
                disabled={busy || !profile.canEdit}
                onClick={() => edit("profile")}
              >
                Edit profile
              </button>
            </div>
            <div className="advisor-account-identity">
              <div className="advisor-account-initials" aria-hidden="true">
                {initials}
              </div>
              <div>
                <strong>
                  {schoolRuntime?.name ||
                    profile.department ||
                    "Academic advising"}
                </strong>
                <p>
                  {profile.email}
                  {profile.officeNumber ? ` · ${profile.officeNumber}` : ""}
                </p>
              </div>
              <a
                href="#/advisor-profile"
                className="profile-experience-secondary"
              >
                Manage meetings →
              </a>
            </div>
            {notice && (
              <p className="availability-preview" role="status">
                {notice}
              </p>
            )}
            {!profile.canEdit && (
              <p className="availability-preview" role="status">
                Profile editing is temporarily unavailable. Your existing
                advisor information is shown below.
              </p>
            )}
            <section className="availability-layout">
              <div className="advisor-account-column">
                <div className="courses-card availability-card">
                  <div className="profile-experience-heading">
                    <h2>About me</h2>
                    <button
                      className="profile-experience-link"
                      disabled={busy || !profile.canEdit}
                      onClick={() => edit("profile")}
                    >
                      Edit
                    </button>
                  </div>
                  <p className="profile-experience-description">
                    {profile.aboutMe ||
                      "Add an introduction so your students can get to know you."}
                  </p>
                </div>
                <div className="courses-card availability-card">
                  <div className="profile-experience-heading">
                    <h2>Advisor interests</h2>
                    <button
                      className="profile-experience-link"
                      disabled={busy || !profile.canEdit}
                      onClick={() => edit("profile")}
                    >
                      Edit
                    </button>
                  </div>
                  <p>The topics you enjoy helping students explore.</p>
                  <div className="advisor-account-tags">
                    {profile.interests.length ? (
                      profile.interests.map((item) => (
                        <span className="advisor-account-pill" key={item}>
                          {item}
                        </span>
                      ))
                    ) : (
                      <p>No advisor interests added yet.</p>
                    )}
                  </div>
                </div>
              </div>
              <div className="courses-card availability-card">
                <div className="profile-experience-heading">
                  <h2>Inspiration for the week</h2>
                  <span className="profile-experience-count">
                    {profile.publishedAt ? "Published" : "Not published"}
                  </span>
                </div>
                <p>A little encouragement for the students you advise.</p>
                {profile.message ? (
                  <div className="advisor-account-quote">
                    <blockquote>{profile.message}</blockquote>
                    <p>
                      {profile.name}
                      {profile.publishedAt
                        ? ` · ${profileDateLabel(profile.publishedAt)}`
                        : " · Only you can see this unpublished message"}
                    </p>
                  </div>
                ) : (
                  <p className="advisor-account-empty">
                    Write your first message to encourage your students.
                  </p>
                )}
                <p className="profile-experience-help">
                  Published messages are visible only to your assigned students
                  within your school.
                </p>
                <div className="profile-experience-actions">
                  <button
                    className="availability-primary"
                    disabled={busy || !profile.canEdit}
                    onClick={() => edit("message")}
                  >
                    {profile.message ? "Edit message" : "Write a message"}
                  </button>
                  <button
                    className="profile-experience-secondary"
                    disabled={!profile.publishedAt}
                    onClick={() => setStudentPreview(true)}
                  >
                    Student preview
                  </button>
                  {profile.publishedAt && (
                    <button
                      className="profile-experience-link"
                      disabled={busy}
                      onClick={() => {
                        setError("");
                        setHideConfirm(true);
                      }}
                    >
                      Hide message
                    </button>
                  )}
                </div>
              </div>
            </section>
            <section className="courses-card availability-card advisor-account-students">
              <h2>My advised students</h2>
              <p>
                Résumés and internship experience shared by students assigned to
                you.
              </p>
              {profile.students.length ? (
                profile.students.map((student) => (
                  <details className="advisor-account-student" key={student.id}>
                    <summary>
                      <strong>{student.name}</strong>
                      <span>{student.email}</span>
                    </summary>
                    {student.resume ? (
                      <a
                        className="profile-experience-secondary"
                        href={student.resume.url}
                        target="_blank"
                        rel="noopener noreferrer"
                      >
                        View résumé · {student.resume.name}
                      </a>
                    ) : (
                      <p>No résumé uploaded yet.</p>
                    )}
                    <h3>Past internships</h3>
                    {student.internships.length ? (
                      student.internships.map((item) => (
                        <div
                          className="profile-experience-internship"
                          key={item.id}
                        >
                          <strong>{item.role}</strong>
                          <p>
                            {item.company} · {monthLabel(item.start)}–
                            {monthLabel(item.end)}
                          </p>
                          <p className="profile-experience-description">
                            {item.description}
                          </p>
                        </div>
                      ))
                    ) : (
                      <p>No internship experience added yet.</p>
                    )}
                  </details>
                ))
              ) : (
                <p className="advisor-account-empty">
                  No students are assigned to you yet.
                </p>
              )}
            </section>
            <div className="availability-preview advisor-account-meetings">
              <strong>Availability and appointments</strong>
              <p>
                Your availability calendar, requests, summaries, and private
                notes are in Meetings.
              </p>
              <a className="profile-experience-link" href="#/advisor-profile">
                Open Meetings →
              </a>
            </div>
            {editing && (
              <ProfileDialog
                title={
                  editing === "profile"
                    ? "Edit advisor profile"
                    : "Inspiration for the week"
                }
                busy={busy}
                onClose={() => setEditing(null)}
              >
                <form
                  onSubmit={(e) => {
                    e.preventDefault();
                    save(
                      editing === "profile"
                        ? "save_profile"
                        : "publish_message",
                    );
                  }}
                >
                  <fieldset className="profile-edit-fields" disabled={busy}>
                    {editing === "profile" ? (
                      <>
                        <label>
                          About me
                          <ValidatedTextarea
                            rows={6}
                            maxLength={3000}
                            value={draft.aboutMe}
                            onChange={(e) =>
                              setDraft({ ...draft, aboutMe: e.target.value })
                            }
                          />
                        </label>
                        <label>
                          Advisor interests
                          <ValidatedInput
                            maxLength={2200}
                            value={draft.interests}
                            onChange={(e) =>
                              setDraft({ ...draft, interests: e.target.value })
                            }
                          />
                          <span>
                            Separate interests with commas. Up to 20 interests.
                          </span>
                        </label>
                      </>
                    ) : (
                      <>
                        <p>
                          This message appears on the profiles of students
                          assigned to you.
                        </p>
                        <label>
                          Your message
                          <ValidatedTextarea
                            required
                            rows={5}
                            maxLength={1000}
                            value={draft.message}
                            onChange={(e) =>
                              setDraft({ ...draft, message: e.target.value })
                            }
                          />
                        </label>
                        <p>{draft.message.length}/1,000 characters</p>
                        <label>
                          Audience
                          <ValidatedInput
                            readOnly
                            value="My advised students"
                          />
                        </label>
                      </>
                    )}
                  </fieldset>
                  {error && (
                    <p role="alert" className="profile-experience-error">
                      {error}{" "}
                      <button
                        type="button"
                        className="profile-experience-link"
                        disabled={busy}
                        onClick={reload}
                      >
                        Reload profile
                      </button>
                    </p>
                  )}
                  <div className="profile-experience-actions">
                    <button
                      type="submit"
                      className="availability-primary"
                      disabled={
                        busy || (editing === "message" && !draft.message.trim())
                      }
                    >
                      {busy
                        ? "Saving…"
                        : editing === "profile"
                          ? "Save profile"
                          : "Publish message"}
                    </button>
                    <button
                      type="button"
                      className="profile-experience-secondary"
                      disabled={busy}
                      onClick={() => setEditing(null)}
                    >
                      Cancel
                    </button>
                  </div>
                </form>
              </ProfileDialog>
            )}
            {studentPreview && (
              <ProfileDialog
                title="What your students will see"
                onClose={() => setStudentPreview(false)}
              >
                <div className="profile-experience-label">
                  Inspiration for the week
                </div>
                <blockquote className="profile-experience-quote">
                  {profile.message}
                </blockquote>
                <p>{profile.name} · Your advisor</p>
                <p>Published {profileDateLabel(profile.publishedAt)}</p>
              </ProfileDialog>
            )}
            {hideConfirm && (
              <ProfileDialog
                title="Hide this message?"
                busy={busy}
                onClose={() => setHideConfirm(false)}
              >
                <p>
                  Your students will no longer see this encouragement. The
                  message stays in your profile so you can publish it again
                  later.
                </p>
                {error && (
                  <p role="alert" className="profile-experience-error">
                    {error}
                  </p>
                )}
                <div className="profile-experience-actions">
                  <button
                    className="availability-primary"
                    disabled={busy}
                    onClick={() => save("hide_message")}
                  >
                    {busy ? "Saving…" : "Hide message"}
                  </button>
                  <button
                    className="profile-experience-secondary"
                    disabled={busy}
                    onClick={() => setHideConfirm(false)}
                  >
                    Cancel
                  </button>
                </div>
              </ProfileDialog>
            )}
          </>
        )}
      </main>
    </>
  );
}
