import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import React, { useEffect, useRef, useState } from "react";
import { requestApi } from "../../lib/api.js";
import ProfileDialog from "./ProfileDialog.jsx";
import {
  experienceEndpoint,
  internshipError,
  monthLabel,
  profileDateLabel,
  resumeError,
  saveExperience,
} from "./profileExperience.js";
import "./profile-experience.css";

function InternshipEditor({ item, onClose, onSave, onRemove, busy, error }) {
  const [draft, setDraft] = useState(item);
  const [localError, setLocalError] = useState("");
  const update = (key, value) => {
    setDraft((d) => ({ ...d, [key]: value }));
    setLocalError("");
  };
  return (
    <ProfileDialog
      title={item.id ? "Edit internship" : "Add internship"}
      onClose={onClose}
      busy={busy}
    >
      <form
        onSubmit={(e) => {
          e.preventDefault();
          const problem = internshipError(draft, undefined, item);
          setLocalError(problem);
          if (!problem) onSave(draft);
        }}
      >
        <p className="small-text">
          Tell your advisor about your previous experience.
        </p>
        <fieldset className="profile-edit-fields" disabled={busy}>
          <div className="profile-edit-grid">
            <label>
              Organization
              <ValidatedInput
                required
                maxLength={150}
                value={draft.company}
                onChange={(e) => update("company", e.target.value)}
              />
            </label>
            <label>
              Role
              <ValidatedInput
                required
                maxLength={150}
                value={draft.role}
                onChange={(e) => update("role", e.target.value)}
              />
            </label>
            <label>
              Start date
              <ValidatedInput
                required
                limit={7}
                placeholder="YYYY-MM"
                inputMode="numeric"
                pattern="[0-9]{4}-(0[1-9]|1[0-2])"
                value={draft.start}
                onChange={(e) => update("start", e.target.value)}
              />
            </label>
            <label>
              End date
              <ValidatedInput
                required
                limit={7}
                placeholder="YYYY-MM"
                inputMode="numeric"
                pattern="[0-9]{4}-(0[1-9]|1[0-2])"
                value={draft.end}
                onChange={(e) => update("end", e.target.value)}
              />
            </label>
            <label className="profile-edit-wide">
              What did you work on?
              <ValidatedTextarea
                rows={4}
                maxLength={2000}
                value={draft.description}
                onChange={(e) => update("description", e.target.value)}
              />
            </label>
          </div>
        </fieldset>
        {(localError || error) && (
          <p className="profile-experience-error" role="alert">
            {localError || error}
          </p>
        )}
        <div className="profile-experience-actions">
          <button type="submit" className="logout" disabled={busy}>
            {busy ? "Saving…" : "Save internship"}
          </button>
          <button
            type="button"
            className="profile-experience-secondary"
            disabled={busy}
            onClick={onClose}
          >
            Cancel
          </button>
          {item.id && (
            <button
              type="button"
              className="profile-experience-link"
              disabled={busy}
              onClick={() => onRemove(item.id)}
            >
              Remove internship
            </button>
          )}
        </div>
      </form>
    </ProfileDialog>
  );
}

export default function StudentProfileExtras({ profileRevision, onRevision }) {
  const [data, setData] = useState(null);
  const [loadError, setLoadError] = useState("");
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const [notice, setNotice] = useState("");
  const [editing, setEditing] = useState(null);
  const [advisorOpen, setAdvisorOpen] = useState(false);
  const [removeResume, setRemoveResume] = useState(false);
  const fileInput = useRef(null);
  const mounted = useRef(true);
  const pending = useRef(false);
  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);
  useEffect(() => {
    const controller = new AbortController();
    requestApi(experienceEndpoint, { signal: controller.signal })
      .then((result) => {
        setData(result);
        setLoadError("");
      })
      .catch((e) => {
        if (e.name !== "AbortError") setLoadError(e.message);
      });
    return () => controller.abort();
  }, [profileRevision]);
  async function reload() {
    try {
      setData(await requestApi(experienceEndpoint));
      setLoadError("");
      setError("");
      setEditing(null);
      setRemoveResume(false);
    } catch (e) {
      setLoadError(e.message);
    }
  }
  async function save(action, values = {}) {
    if (pending.current || !data) return;
    pending.current = true;
    setBusy(true);
    setError("");
    setNotice("");
    try {
      const next = await saveExperience(
        action,
        data.revision,
        data.csrfToken,
        values,
      );
      if (!mounted.current) return;
      setData(next);
      onRevision(next.revision);
      setEditing(null);
      setRemoveResume(false);
      setNotice(
        action === "upload_resume"
          ? "Your résumé has been updated."
          : action === "remove_resume"
            ? "Your résumé has been removed."
            : "Your internships have been saved.",
      );
    } catch (e) {
      if (mounted.current) setError(e.message);
    } finally {
      pending.current = false;
      if (mounted.current) setBusy(false);
      if (fileInput.current) fileInput.current.value = "";
    }
  }
  if (loadError)
    return (
      <div className="card">
        <h3>Profile experience</h3>
        <p role="alert" className="profile-experience-error">
          {loadError}
        </p>
        <button className="profile-experience-secondary" onClick={reload}>
          Try again
        </button>
      </div>
    );
  if (!data)
    return (
      <div className="card" role="status">
        Loading your classes, groups, and experience…
      </div>
    );
  const {
    currentClasses,
    joinedGroups,
    resume,
    internships,
    advisor,
    storageAvailable,
  } = data.experience;
  const terms = [
    ...new Set(currentClasses.map((c) => `${c.term} ${c.year}`)),
  ].join(" · ");
  return (
    <>
      <div className="card">
        <div className="profile-experience-heading">
          <h3>Current classes</h3>
          {terms && <span className="profile-experience-count">{terms}</span>}
        </div>
        <p className="small-text">
          Courses marked In progress in your degree plan.
        </p>
        {currentClasses.length ? (
          <div className="profile-experience-list">
            {currentClasses.map((course) => (
              <div className="profile-experience-row" key={course.id}>
                <div>
                  <strong>{course.code}</strong>
                  <p className="small-text">{course.title}</p>
                </div>
                <span className="small-text">{course.credits} credits</span>
              </div>
            ))}
          </div>
        ) : (
          <p className="small-text">
            No courses are currently marked In progress.
          </p>
        )}
        <a className="profile-experience-link" href="#/degree-plan">
          View degree plan →
        </a>
      </div>
      <div className="card">
        <div className="profile-experience-heading">
          <h3>Joined interest groups</h3>
          <span className="profile-experience-count">
            {joinedGroups.length}{" "}
            {joinedGroups.length === 1 ? "group" : "groups"}
          </span>
        </div>
        <p className="small-text">
          The communities you’re already a member of.
        </p>
        {joinedGroups.length ? (
          <div className="profile-experience-list">
            {joinedGroups.map((group) => (
              <a
                className="profile-experience-row profile-experience-group"
                href={`#/interest-group?group_id=${group.id}`}
                key={group.id}
              >
                <div>
                  <strong>{group.name}</strong>
                  <p className="small-text">
                    {group.topic} · {group.memberCount}{" "}
                    {group.memberCount === 1 ? "member" : "members"}
                    {group.visibility === "Private" ? " · Private" : ""}
                  </p>
                </div>
                <span aria-hidden="true">→</span>
              </a>
            ))}
          </div>
        ) : (
          <p className="small-text">
            You haven’t joined any interest groups yet.
          </p>
        )}
        <a className="profile-experience-link" href="#/interest-groups">
          Explore interest groups →
        </a>
      </div>
      <div className="card">
        <div className="profile-experience-heading">
          <h3>Résumé</h3>
          <span className="profile-experience-count">Private</span>
        </div>
        <p className="small-text">
          Keep your latest résumé ready for advising and opportunities.
        </p>
        {resume ? (
          <div className="profile-experience-file">
            <span className="profile-experience-document" aria-hidden="true">
              PDF
            </span>
            <div>
              <strong>{resume.name}</strong>
              <p className="small-text">
                {Math.max(1, Math.ceil(resume.bytes / 1024))} KB ·{" "}
                {profileDateLabel(resume.uploadedAt)}
              </p>
            </div>
          </div>
        ) : (
          <p className="small-text">You haven’t uploaded a résumé yet.</p>
        )}
        <div className="profile-experience-actions">
          {resume && (
            <a
              href={resume.url}
              target="_blank"
              rel="noopener noreferrer"
              className="profile-experience-secondary"
            >
              View résumé
            </a>
          )}
          <button
            className="logout"
            disabled={busy || !storageAvailable}
            onClick={() => fileInput.current.click()}
          >
            {busy ? "Saving…" : resume ? "Update résumé" : "Upload résumé"}
          </button>
          {resume && (
            <button
              className="profile-experience-link"
              disabled={busy}
              onClick={() => {
                setError("");
                setRemoveResume(true);
              }}
            >
              Remove
            </button>
          )}
        </div>
        <ValidatedInput
          hidden
          ref={fileInput}
          type="file"
          accept=".pdf,application/pdf"
          aria-label="Upload PDF résumé"
          onChange={(e) => {
            const file = e.target.files[0];
            const problem = resumeError(file, data.resumeMaxBytes);
            if (problem) {
              setError(problem);
              e.target.value = "";
            } else save("upload_resume", { file });
          }}
        />
        <p className="small-text profile-experience-help">
          PDF, up to{" "}
          {(data.resumeMaxBytes / (1024 * 1024)).toLocaleString(undefined, {
            maximumFractionDigits: 1,
          })}{" "}
          MB. Only you and your assigned advisor can view it.
        </p>
        {!storageAvailable && (
          <p className="small-text" role="status">
            Résumé and internship editing is temporarily unavailable.
          </p>
        )}
        {error && !editing && !removeResume && (
          <p className="profile-experience-error" role="alert">
            {error}{" "}
            <button className="profile-experience-link" onClick={reload}>
              Reload profile
            </button>
          </p>
        )}
      </div>
      <div className="card">
        <div className="profile-experience-heading">
          <h3>Past internships</h3>
          <button
            className="profile-experience-secondary"
            disabled={busy || !storageAvailable || internships.length >= 20}
            onClick={() => {
              setError("");
              setEditing({
                id: null,
                company: "",
                role: "",
                start: "",
                end: "",
                description: "",
              });
            }}
          >
            + Add internship
          </button>
        </div>
        {internships.length ? (
          internships.map((item) => (
            <div className="profile-experience-internship" key={item.id}>
              <div className="profile-experience-heading">
                <div>
                  <strong>{item.role}</strong>
                  <p className="small-text">
                    {item.company} · {monthLabel(item.start)}–
                    {monthLabel(item.end)}
                  </p>
                </div>
                <button
                  className="profile-experience-link"
                  disabled={busy}
                  onClick={() => {
                    setError("");
                    setEditing({ ...item });
                  }}
                >
                  Edit
                </button>
              </div>
              <p className="small-text profile-experience-description">
                {item.description}
              </p>
            </div>
          ))
        ) : (
          <p className="small-text">
            Add a past internship to share your experience with your advisor.
          </p>
        )}
        <p className="small-text profile-experience-help">
          Your experience stays with your profile; it doesn’t change academic
          credit.
        </p>
      </div>
      {advisor?.inspiration ? (
        <div className="card">
          <div className="profile-experience-label">
            Inspiration for the week
          </div>
          <blockquote className="profile-experience-quote">
            {advisor.inspiration.message}
          </blockquote>
          <p className="small-text">{advisor.name} · Your advisor</p>
          <p className="small-text">
            Published {profileDateLabel(advisor.inspiration.publishedAt)}
          </p>
          <button
            className="profile-experience-link"
            onClick={() => setAdvisorOpen(true)}
          >
            View your advisor’s profile →
          </button>
        </div>
      ) : !advisor ? (
        <div className="card">
          <h3>Your advisor</h3>
          <p className="small-text">
            Your advisor’s encouragement will appear here once you’re connected.
          </p>
        </div>
      ) : null}
      {notice && (
        <div className="profile-experience-notice" role="status">
          {notice}
        </div>
      )}
      {editing && (
        <InternshipEditor
          item={editing}
          busy={busy}
          error={error}
          onClose={() => setEditing(null)}
          onSave={(item) =>
            save("save_internships", {
              internships: item.id
                ? internships.map((row) => (row.id === item.id ? item : row))
                : [...internships, item],
            })
          }
          onRemove={(id) =>
            save("save_internships", {
              internships: internships.filter((row) => row.id !== id),
            })
          }
        />
      )}
      {removeResume && (
        <ProfileDialog
          title="Remove résumé?"
          busy={busy}
          onClose={() => setRemoveResume(false)}
        >
          <p className="small-text">
            Your assigned advisor will no longer be able to view this résumé.
            You can upload it again later.
          </p>
          {error && (
            <p role="alert" className="profile-experience-error">
              {error}
            </p>
          )}
          <div className="profile-experience-actions">
            <button
              className="logout"
              disabled={busy}
              onClick={() => save("remove_resume")}
            >
              {busy ? "Removing…" : "Remove résumé"}
            </button>
            <button
              className="profile-experience-secondary"
              disabled={busy}
              onClick={() => setRemoveResume(false)}
            >
              Cancel
            </button>
          </div>
        </ProfileDialog>
      )}
      {advisorOpen && (
        <ProfileDialog
          title={advisor.name}
          onClose={() => setAdvisorOpen(false)}
        >
          <p className="small-text">
            {advisor.department}
            {advisor.officeNumber ? ` · ${advisor.officeNumber}` : ""}
          </p>
          <h3>About me</h3>
          <p className="small-text profile-experience-description">
            {advisor.aboutMe ||
              "Your advisor has not added an introduction yet."}
          </p>
          <h3>Advisor interests</h3>
          {advisor.interests.length ? (
            advisor.interests.map((value) => (
              <span className="pill" key={value}>
                {value}
              </span>
            ))
          ) : (
            <p className="small-text">No advisor interests added yet.</p>
          )}
          <div className="profile-experience-actions">
            <a
              className="profile-experience-secondary"
              href="#/student-appointments"
              onClick={() => setAdvisorOpen(false)}
            >
              Schedule a meeting →
            </a>
          </div>
        </ProfileDialog>
      )}
    </>
  );
}
