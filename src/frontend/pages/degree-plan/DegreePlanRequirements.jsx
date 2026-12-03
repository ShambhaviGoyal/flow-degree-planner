import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React, { useEffect, useMemo, useState } from "react";
import { requestApi } from "../../lib/api.js";

/** Degree Plan edits use the exact same student-owned choice save endpoint as Flowsheet. */
export default function DegreePlanRequirements({
  flowsheet,
  preferences,
  token,
  onSaved,
}) {
  const groups = useMemo(
    () =>
      Array.isArray(flowsheet?.requirementGroups)
        ? flowsheet.requirementGroups
        : [],
    [flowsheet],
  );
  const stored = useMemo(
    () => flowsheet?.selectedRequirements || {},
    [flowsheet],
  );
  const [chosen, setChosen] = useState(stored);
  const [searches, setSearches] = useState({});
  const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState("");
  useEffect(() => setChosen(stored), [stored]);
  const changes = useMemo(() => {
    const changed = {};
    for (const key of new Set([
      ...Object.keys(chosen),
      ...Object.keys(stored),
    ])) {
      const before = stored[key] == null ? null : Number(stored[key]);
      const after = chosen[key] == null ? null : Number(chosen[key]);
      if (before !== after) changed[key] = after;
    }
    return changed;
  }, [chosen, stored]);
  if (!groups.length) return null;

  async function saveChoices() {
    if (
      saving ||
      !Object.keys(changes).length ||
      !preferences?.admissionYear ||
      !preferences?.admissionTerm
    )
      return;
    setSaving(true);
    setMessage("");
    try {
      const result = await requestApi(
        "controllers/student-flowsheet/save.php",
        {
          method: "POST",
          headers: { "X-CSRF-Token": token },
          fields: {
            admissionYear: String(preferences.admissionYear),
            admissionTerm: preferences.admissionTerm,
            moves: "[]",
            choices: JSON.stringify(changes),
          },
        },
      );
      if (
        !result.success ||
        !Array.isArray(result.entries) ||
        !result.selectedRequirements
      )
        throw new Error("The server did not confirm requirement choices.");
      onSaved(result);
      setMessage(
        "Requirement choices saved. They now appear in your Degree Plan and Flowsheet.",
      );
    } catch (err) {
      setMessage(
        `Unable to save requirement choices: ${err?.message || "Unknown error"}`,
      );
    } finally {
      setSaving(false);
    }
  }
  return (
    <section
      className="plan-requirements"
      aria-label="Choose degree requirement courses"
    >
      <h2>Requirement course choices</h2>
      <p>
        Choose a course for each advisor-defined requirement. These are Flow
        planning drafts, not HUB registration or verified degree credits.
      </p>
      {!preferences?.admissionYear || !preferences?.admissionTerm ? (
        <p role="alert">
          First set and save your admission semester/year in{" "}
          <a href="#/flowsheet">Student Flowsheet</a> to enable requirement
          saving.
        </p>
      ) : null}
      <div className="plan-requirement-grid">
        {groups.map((group) => {
          const key = String(group.id);
          const current = chosen[key] == null ? "" : String(chosen[key]);
          const list = Array.isArray(group.eligibleCourses)
            ? group.eligibleCourses
            : [];
          const query = (searches[key] || "")
            .trim()
            .toLowerCase()
            .replace(/\s+/g, "");
          const matches = list.filter((course) => {
            const name = `${course.courseCode || ""} ${course.title || ""}`;
            return name.toLowerCase().replace(/\s+/g, "").includes(query);
          });
          const visible = [
            ...list.filter((course) => String(course.id) === current),
            ...matches.filter((course) => String(course.id) !== current),
          ].slice(0, 100);
          const conflicts = new Set(
            Object.entries(chosen)
              .filter(([other, id]) => other !== key && id != null)
              .map(([, id]) => Number(id)),
          );
          return (
            <div key={key} className="plan-requirement-card">
              <h3>{group.requirementName || group.name || "Requirement"}</h3>
              {group.description ? <p>{group.description}</p> : null}
              <label>
                Search eligible courses
                <ValidatedInput
                  type="search"
                  value={searches[key] || ""}
                  onChange={(e) =>
                    setSearches((prev) => ({ ...prev, [key]: e.target.value }))
                  }
                  placeholder="Code or title"
                  disabled={saving}
                />
              </label>
              <label>
                Choose course
                <select
                  value={current}
                  disabled={saving}
                  onChange={(e) =>
                    setChosen((prev) => ({
                      ...prev,
                      [key]: e.target.value ? Number(e.target.value) : null,
                    }))
                  }
                >
                  <option value="">Not selected</option>
                  {visible.map((course) => (
                    <option
                      key={course.id}
                      value={course.id}
                      disabled={conflicts.has(Number(course.id))}
                    >
                      {course.courseCode} · {course.title}
                    </option>
                  ))}
                </select>
              </label>
              {!list.length ? (
                <p role="status">
                  No eligible courses configured for this requirement.{" "}
                  <a href="#/student-courses">Browse the course catalog</a>.
                </p>
              ) : query && !matches.length ? (
                <p role="status">
                  No matching eligible courses. Try another code or title.
                </p>
              ) : (
                <small>
                  {matches.length} eligible course(s) match. Showing up to 100.
                </small>
              )}
            </div>
          );
        })}
      </div>
      <p className="plan-requirements-note">
        Changing or clearing a requirement does not automatically delete a
        previously selected course from your personal Degree Plan, to protect
        any recorded grades. Remove it separately if appropriate.
      </p>
      <button
        type="button"
        disabled={
          saving ||
          !Object.keys(changes).length ||
          !preferences?.admissionYear ||
          !preferences?.admissionTerm
        }
        onClick={saveChoices}
      >
        {saving
          ? "Saving choices…"
          : `Save ${Object.keys(changes).length || ""} requirement choice(s)`}
      </button>
      {message && <p role="status">{message}</p>}
    </section>
  );
}
