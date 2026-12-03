import CalendarEstimateNotice from "../../components/CalendarEstimateNotice.jsx";
import {
  listError,
  requiresCurrentTerm,
  termError,
} from "../../lib/validation.js";
import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import React, { useEffect, useRef, useState } from "react";
import {
  linesToList,
  photoError,
  profileDraft,
  saveProfile,
} from "./profileEditor.js";

export default function ProfileEditor({ profile, onSaved, onClose }) {
  const [draft, setDraft] = useState(() => profileDraft(profile));
  const [file, setFile] = useState(null);
  const [removePhoto, setRemovePhoto] = useState(false);
  const [preview, setPreview] = useState(profile.photoUrl);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const dialog = useRef(null);
  useEffect(() => {
    const popup = dialog.current,
      previous = document.activeElement,
      overflow = document.body.style.overflow;
    popup.showModal();
    document.body.style.overflow = "hidden";
    popup.querySelector("input")?.focus();
    return () => {
      popup.close();
      document.body.style.overflow = overflow;
      previous?.focus();
    };
  }, []);
  useEffect(() => {
    if (!file) return;
    const url = URL.createObjectURL(file);
    setPreview(url);
    return () => URL.revokeObjectURL(url);
  }, [file]);
  function update(key, value) {
    setDraft((d) => ({ ...d, [key]: value }));
    setError("");
  }
  function education(index, key, value) {
    setDraft((d) => ({
      ...d,
      previousEducation: d.previousEducation.map((p, i) =>
        i === index ? { ...p, [key]: value } : p,
      ),
    }));
  }
  async function submit(event) {
    event.preventDefault();
    if (busy) return;
    const problem =
      listError(linesToList(draft.interests.join("\n"))) ||
      listError(linesToList(draft.careerTags.join("\n"))) ||
      termError(
        draft.graduationSeason,
        draft.graduationYear,
        "planned",
        { term: profile.graduationSeason, year: profile.graduationYear },
        schoolRuntime?.key || "ub",
      );
    if (problem) {
      setError(problem);
      return;
    }
    setBusy(true);
    setError("");
    try {
      const saved = await saveProfile(
        {
          ...draft,
          interests: linesToList(draft.interests.join("\n")),
          careerTags: linesToList(draft.careerTags.join("\n")),
        },
        file,
        removePhoto,
        profile.csrfToken,
      );
      onSaved(saved);
    } catch (e) {
      if (e.status === 401) {
        window.location.hash = "/home";
        return;
      }
      setError(e.message);
    } finally {
      setBusy(false);
    }
  }
  const input = (label, key, props = {}) => (
    <label>
      {label}
      <ValidatedInput
        name={key}
        value={draft[key] || ""}
        onChange={(e) => update(key, e.target.value)}
        {...props}
      />
    </label>
  );
  const text = (label, key) => (
    <label className="profile-edit-wide">
      {label}
      <ValidatedTextarea
        rows={3}
        maxLength={10000}
        name={key}
        value={draft[key] || ""}
        onChange={(e) => update(key, e.target.value)}
      />
    </label>
  );
  return (
    <dialog
      className="profile-edit-dialog"
      ref={dialog}
      aria-labelledby="profile-edit-title"
      onCancel={(e) => {
        e.preventDefault();
        if (!busy) onClose();
      }}
    >
      <div className="card profile-edit-card">
        <div className="profile-edit-heading">
          <h2 id="profile-edit-title">Edit student profile</h2>
          <button
            type="button"
            className="profile-close"
            aria-label="Close profile editor"
            disabled={busy}
            onClick={onClose}
          >
            ×
          </button>
        </div>
        <form onSubmit={submit}>
          <fieldset disabled={busy} className="profile-edit-fields">
            <legend className="profile-sr">Student profile information</legend>
            <section>
              <h3>Profile picture</h3>
              <div className="profile-photo-row">
                {preview && !removePhoto ? (
                  <img
                    className="initials profile-photo"
                    src={preview}
                    alt="Profile preview"
                  />
                ) : (
                  <div className="initials">{profile.initials}</div>
                )}
                <label>
                  Choose picture
                  <ValidatedInput
                    type="file"
                    className="flow-file-input"
                    accept="image/jpeg,image/png,image/webp"
                    aria-describedby="profile-photo-help"
                    onChange={(e) => {
                      const photo = e.target.files?.[0] || null;
                      const message = photoError(photo);
                      setError(message);
                      if (message) {
                        setFile(null);
                        setPreview(profile.photoUrl);
                        setRemovePhoto(false);
                        e.target.value = "";
                        return;
                      }
                      setFile(photo);
                      setRemovePhoto(false);
                      if (!photo) setPreview(profile.photoUrl);
                    }}
                  />
                </label>
              </div>
              <p id="profile-photo-help" className="small-text">
                JPG, PNG or WebP, up to 2 MB. Your picture keeps the same avatar
                size.
              </p>
              {(preview || profile.photoUrl) && (
                <button
                  type="button"
                  className="profile-secondary"
                  onClick={() => {
                    setRemovePhoto(true);
                    setFile(null);
                    setPreview(null);
                  }}
                >
                  Remove picture
                </button>
              )}
            </section>
            <section>
              <h3>Personal information</h3>
              <div className="profile-edit-grid">
                {input("First name", "firstName", {
                  maxLength: 100,
                  required: true,
                })}
                {input("Last name", "lastName", {
                  maxLength: 100,
                  required: true,
                })}
                {input("Preferred name", "preferredName", { maxLength: 100 })}
                <label>
                  University email
                  <ValidatedInput value={profile.email} readOnly />
                </label>
                {input("Backup email (optional)", "backupEmail", {
                  type: "email",
                  maxLength: 254,
                })}
                <label>
                  {schoolRuntime ? "School username" : "UBIT name"}
                  <ValidatedInput
                    value={profile.ubit ?? profile.email.split("@")[0]}
                    readOnly
                  />
                </label>
                <label>
                  {schoolRuntime ? "School student ID" : "UBID"}
                  <ValidatedInput value={profile.universityId} readOnly />
                </label>
              </div>
              {text("Profile summary", "summary")}
            </section>
            <section>
              <h3>Academic information</h3>
              <div className="profile-edit-grid">
                <label>
                  Class year
                  <select
                    value={draft.classYear}
                    onChange={(e) => update("classYear", e.target.value)}
                    required
                  >
                    <option value="">Select class year</option>
                    {[
                      "Freshman",
                      "Sophomore",
                      "Junior",
                      "Senior",
                      "Graduate",
                    ].map((v) => (
                      <option key={v}>{v}</option>
                    ))}
                  </select>
                </label>
                {input(
                  schoolRuntime
                    ? "Date started at your school"
                    : "Date started at UB",
                  "startedAt",
                  { type: "date" },
                )}
                <CalendarEstimateNotice
                  active={requiresCurrentTerm(
                    draft.graduationSeason,
                    draft.graduationYear,
                    "planned",
                    {
                      term: profile.graduationSeason,
                      year: profile.graduationYear,
                    },
                  )}
                />
                <label>
                  Graduation term
                  <select
                    value={draft.graduationSeason}
                    onChange={(e) => update("graduationSeason", e.target.value)}
                    required
                  >
                    <option value="">Select term</option>
                    {["Spring", "Summer", "Fall", "Winter"].map((v) => (
                      <option key={v}>{v}</option>
                    ))}
                  </select>
                </label>
                {input("Graduation year", "graduationYear", {
                  inputMode: "numeric",
                  pattern: "[0-9]{4}",
                  maxLength: 4,
                  required: true,
                })}
                {input("Expected graduation date", "graduationDate", {
                  type: "date",
                })}
              </div>
              <div>
                <h3>Academic programs</h3>
                {draft.programs.map((p) => (
                  <p className="small-text" key={p.id}>
                    {p.type}: {p.name} · {p.catalogYear}
                    {p.status !== "Active" ? " · Inactive" : ""}
                  </p>
                ))}
                <p className="small-text">
                  Contact your advisor to change your major or academic
                  programs.
                </p>
              </div>
            </section>
            <section>
              <h3>Previous education</h3>
              <p className="small-text">
                Record high school, AP, dual enrollment or transfer history.
                These entries do not automatically award degree credit.
              </p>
              {draft.previousEducation.map((row, index) => (
                <div className="profile-education-row" key={index}>
                  <div className="profile-edit-grid">
                    <label>
                      Education type
                      <select
                        value={row.type}
                        onChange={(e) =>
                          education(index, "type", e.target.value)
                        }
                      >
                        {[
                          "High school",
                          "AP",
                          "Dual enrollment",
                          "Transfer",
                        ].map((v) => (
                          <option key={v}>{v}</option>
                        ))}
                      </select>
                    </label>
                    <label>
                      School or institution
                      <ValidatedInput
                        value={row.institution}
                        maxLength={150}
                        required
                        onChange={(e) =>
                          education(index, "institution", e.target.value)
                        }
                      />
                    </label>
                    <label>
                      Course or exam
                      <ValidatedInput
                        value={row.course}
                        maxLength={150}
                        onChange={(e) =>
                          education(index, "course", e.target.value)
                        }
                      />
                    </label>
                    <label>
                      Credits reported
                      <ValidatedInput
                        type="number"
                        min="0"
                        max="200"
                        step="any"
                        value={row.credits}
                        onChange={(e) =>
                          education(index, "credits", e.target.value)
                        }
                      />
                    </label>
                    <label>
                      Grade, score or result
                      <ValidatedInput
                        value={row.result}
                        maxLength={100}
                        onChange={(e) =>
                          education(index, "result", e.target.value)
                        }
                      />
                    </label>
                    <label className="profile-edit-wide">
                      Education notes
                      <ValidatedTextarea
                        rows={2}
                        value={row.notes}
                        maxLength={2000}
                        onChange={(e) =>
                          education(index, "notes", e.target.value)
                        }
                      />
                    </label>
                  </div>
                  <button
                    type="button"
                    className="profile-secondary"
                    onClick={() =>
                      update(
                        "previousEducation",
                        draft.previousEducation.filter((_, i) => i !== index),
                      )
                    }
                  >
                    Remove education entry
                  </button>
                </div>
              ))}
              <button
                type="button"
                className="profile-secondary"
                disabled={draft.previousEducation.length >= 20}
                onClick={() =>
                  update("previousEducation", [
                    ...draft.previousEducation,
                    {
                      type: "High school",
                      institution: "",
                      course: "",
                      credits: "",
                      result: "",
                      notes: "",
                    },
                  ])
                }
              >
                Add previous education
              </button>
            </section>
            <section>
              <h3>Goals and interests</h3>
              {text("Career goals", "careerGoal")}
              {text("Career details", "careerDetails")}
              <label>
                Interests — one per line
                <ValidatedTextarea
                  rows={4}
                  maxLength={5049}
                  value={draft.interests.join("\n")}
                  onChange={(e) =>
                    update("interests", e.target.value.split("\n"))
                  }
                  onBlur={() =>
                    update("interests", linesToList(draft.interests.join("\n")))
                  }
                />
              </label>
              <label>
                Career tags — one per line
                <ValidatedTextarea
                  rows={3}
                  maxLength={5049}
                  value={draft.careerTags.join("\n")}
                  onChange={(e) =>
                    update("careerTags", e.target.value.split("\n"))
                  }
                  onBlur={() =>
                    update(
                      "careerTags",
                      linesToList(draft.careerTags.join("\n")),
                    )
                  }
                />
              </label>
              {text("Additional comments", "comments")}
            </section>
          </fieldset>
          {error && (
            <p role="alert" className="form-message">
              {error}
            </p>
          )}
          <div className="profile-edit-actions">
            <button className="profile-primary" type="submit" disabled={busy}>
              {busy ? "Saving…" : "Save profile"}
            </button>
            <button
              className="profile-secondary"
              type="button"
              disabled={busy}
              onClick={onClose}
            >
              Cancel
            </button>
          </div>
        </form>
      </div>
    </dialog>
  );
}
