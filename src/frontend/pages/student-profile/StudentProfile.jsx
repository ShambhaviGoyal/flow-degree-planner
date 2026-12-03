import { ValidatedInput } from "../../components/ValidatedField.jsx";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import React, { useEffect, useState } from "react";
import StudentProfileExtras from "./StudentProfileExtras.jsx";
import ProfileEditor from "./ProfileEditor.jsx";
import "./profile-editor.css";
import StudentHeader from "../../components/StudentHeader.jsx";
import { requestApi } from "../../lib/api.js";
export default function StudentProfile() {
  const [profile, setProfile] = useState(null);
  const [editing, setEditing] = useState(false);
  const [saved, setSaved] = useState("");
  const [error, setError] = useState("");
  const [interest, setInterest] = useState("");
  const [pending, setPending] = useState(false);
  const [feedback, setFeedback] = useState("");
  useEffect(() => {
    const controller = new AbortController();
    requestApi("controllers/student-profile/student-profile.php", {
      signal: controller.signal,
    })
      .then(setProfile)
      .catch((error) => {
        if (error.status === 401) window.location.hash = "/home";
        else if (error.name !== "AbortError") setError(error.message);
      });
    return () => controller.abort();
  }, []);
  async function addInterest(event) {
    event.preventDefault();
    if (pending) return;
    setPending(true);
    setFeedback("");
    try {
      const result = await requestApi(
        "controllers/student-profile/student-profile.php",
        {
          method: "POST",
          headers: { "X-CSRF-Token": profile.csrfToken },
          fields: { action: "add_interest", interest_name: interest },
        },
      );
      setProfile(result);
      setInterest("");
      setFeedback("Interest added.");
    } catch (error) {
      setFeedback(error.message);
    } finally {
      setPending(false);
    }
  }
  return (
    <>
      <StudentHeader key={profile?.revision || 0} active="profile" />
      <main id="main-content" tabIndex={-1} className="container">
        <div className="divider" />
        {error ? (
          <p role="alert">
            {error} <a href="#/login">Log in</a>
          </p>
        ) : !profile ? (
          <p role="status">Loading your profile…</p>
        ) : (
          <>
            <section className="profile-intro">
              <button
                className="logout profile-edit-trigger"
                type="button"
                disabled={!profile.extensionsAvailable}
                onClick={() => {
                  setSaved("");
                  setEditing(true);
                }}
              >
                Edit profile
              </button>
              <div className="label">Student Profile</div>
              <h1>{profile.studentName}</h1>
              {schoolRuntime && (
                <p className="small-text">School: {schoolRuntime.name}</p>
              )}
              <p className="summary">{profile.summary}</p>
              {saved && (
                <p role="status" className="small-text">
                  {saved}
                </p>
              )}
              {!profile.extensionsAvailable && (
                <p role="status" className="small-text">
                  Profile editing is temporarily unavailable. Your saved
                  information is shown below.
                </p>
              )}
            </section>
            <section className="grid">
              <div className="card">
                <div className="profile-card">
                  {profile.photoUrl ? (
                    <img
                      className="initials profile-photo"
                      src={profile.photoUrl}
                      alt={`${profile.studentName} profile`}
                    />
                  ) : (
                    <div className="initials">{profile.initials}</div>
                  )}
                  <div>
                    <h3>{profile.studentName}</h3>
                    <p className="small-text">
                      {profile.major} · {profile.classYear}
                    </p>
                    <p className="small-text">
                      {profile.interests.slice(0, 3).join(", ")}
                    </p>
                  </div>
                </div>
                {profile.backupEmail && (
                  <p className="small-text">
                    Backup email: {profile.backupEmail}
                  </p>
                )}
                <div className="stats">
                  {profile.stats.map((stat) => (
                    <span key={stat}>{stat}</span>
                  ))}
                </div>
              </div>
              <div className="card">
                <h3>Career goals</h3>
                <p className="small-text">{profile.careerGoal}</p>
                <p className="small-text">{profile.careerDetails}</p>
                {profile.careerTags.map((tag, index) => (
                  <span
                    className={
                      "pill" +
                      (index === 2 ? " yellow" : index === 3 ? " purple" : "")
                    }
                    key={index}
                  >
                    {tag}
                  </span>
                ))}
              </div>
              <StudentProfileExtras
                profileRevision={profile.revision}
                onRevision={(revision) =>
                  setProfile((current) => ({ ...current, revision }))
                }
              />
              <div className="card">
                <h3>Interests</h3>
                {profile.interests.map((item, index) => (
                  <span className="pill" key={index}>
                    {item}
                  </span>
                ))}
                <form className="add-interest" onSubmit={addInterest}>
                  <label htmlFor="interest">
                    <strong>+ Add another interest</strong>
                    <span>
                      Opens an inline field here before an advisor meeting.
                    </span>
                  </label>
                  <div className="inline-interest-row">
                    <ValidatedInput
                      id="interest"
                      required
                      maxLength={100}
                      value={interest}
                      onChange={(event) => setInterest(event.target.value)}
                      placeholder="Example: Data analytics"
                    />
                    <button disabled={pending}>
                      {pending ? "Saving…" : "Save"}
                    </button>
                  </div>
                  <p className="form-message" role="status">
                    {feedback}
                  </p>
                </form>
              </div>
              <div className="card">
                <h3>Additional comments</h3>
                <div className="comment-box">{profile.comments}</div>
              </div>
              <div className="card">
                <h3>Academic information</h3>
                <p className="small-text">
                  {schoolRuntime
                    ? `Started at ${schoolRuntime.name}:`
                    : "Started at UB:"}{" "}
                  {profile.startedAt || "Not added"}
                </p>
                <p className="small-text">
                  Expected graduation:{" "}
                  {[profile.graduationSeason, profile.graduationYear]
                    .filter(Boolean)
                    .join(" ") || "Not added"}
                </p>
                {profile.graduationDate && (
                  <p className="small-text">
                    Graduation date: {profile.graduationDate}
                  </p>
                )}
                {profile.programs.map((program) => (
                  <p className="small-text" key={program.id}>
                    {program.type}: {program.name}
                    {program.catalogYear ? ` · ${program.catalogYear}` : ""}
                    {program.status !== "Active" ? " · Inactive" : ""}
                  </p>
                ))}
              </div>
              <div className="card">
                <h3>Previous education</h3>
                {profile.previousEducation.length ? (
                  profile.previousEducation.map((entry, index) => (
                    <div key={index} className="profile-history">
                      <span className="pill">{entry.type}</span>
                      <p className="small-text">
                        <strong>{entry.institution}</strong>
                        {entry.course ? ` · ${entry.course}` : ""}
                      </p>
                      {entry.credits !== "" && (
                        <p className="small-text">
                          {entry.credits} credits reported
                          {entry.result ? ` · ${entry.result}` : ""}
                        </p>
                      )}
                      {entry.credits === "" && entry.result && (
                        <p className="small-text">{entry.result}</p>
                      )}
                      {entry.notes && (
                        <p className="small-text">{entry.notes}</p>
                      )}
                    </div>
                  ))
                ) : (
                  <p className="small-text">No previous education added yet.</p>
                )}
              </div>
            </section>
            {editing && (
              <ProfileEditor
                profile={profile}
                onClose={() => setEditing(false)}
                onSaved={(next) => {
                  setProfile(next);
                  setEditing(false);
                  setSaved("Your profile has been saved.");
                }}
              />
            )}
          </>
        )}
      </main>
    </>
  );
}
