import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import React, { useEffect, useRef, useState } from "react";
import { requestApi } from "../../lib/api.js";
import { courseGrades, emptyRule } from "./catalogFilters.js";

export function CourseDialog({ title, onClose, busy, children }) {
  const ref = useRef(null);
  const latest = useRef({ busy, onClose });
  latest.current = { busy, onClose };
  useEffect(() => {
    const previous = document.activeElement;
    const dialog = ref.current;
    dialog?.querySelector("input, select, textarea, button")?.focus();
    function keys(event) {
      if (event.key === "Escape" && !latest.current.busy)
        latest.current.onClose();
      if (event.key !== "Tab") return;
      const controls = [
        ...dialog.querySelectorAll(
          "input:not(:disabled), select:not(:disabled), textarea:not(:disabled), button:not(:disabled), a[href]",
        ),
      ];
      if (!controls.length) {
        event.preventDefault();
        dialog.focus();
        return;
      }
      const first = controls[0],
        last = controls.at(-1);
      if (event.shiftKey && document.activeElement === first) {
        event.preventDefault();
        last?.focus();
      } else if (!event.shiftKey && document.activeElement === last) {
        event.preventDefault();
        first?.focus();
      }
    }
    document.addEventListener("keydown", keys);
    return () => {
      document.removeEventListener("keydown", keys);
      previous?.focus();
    };
  }, []);
  return (
    <div
      className="course-modal-backdrop manage-courses-modal-backdrop"
      onClick={() => !busy && onClose()}
    >
      <section
        ref={ref}
        tabIndex={-1}
        className="course-modal course-requirements-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="course-dialog-title"
        onClick={(event) => event.stopPropagation()}
      >
        <h2 id="course-dialog-title">{title}</h2>
        {children}
      </section>
    </div>
  );
}
function GradeSelect({ value, onChange, label }) {
  return (
    <label>
      {label}
      <select
        value={value || ""}
        onChange={(event) => onChange(event.target.value)}
      >
        <option value="">No minimum grade</option>
        {courseGrades.map((grade) => (
          <option key={grade}>{grade}</option>
        ))}
      </select>
    </label>
  );
}
export default function CourseRequirements({
  course,
  initialRule,
  token,
  onClose,
  onSaved,
  catalog,
}) {
  const [rule, setRule] = useState(() => ({
    ...emptyRule(),
    ...initialRule,
    allOf: (initialRule?.allOf || []).map((group) => ({
      ...group,
      codes: group.anyOf.join("; "),
    })),
  }));
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState("");
  const change = (key, value) =>
    setRule((current) => ({ ...current, [key]: value }));
  function changeGroup(index, key, value) {
    setRule((current) => ({
      ...current,
      allOf: current.allOf.map((group, i) =>
        i === index ? { ...group, [key]: value } : group,
      ),
    }));
  }
  async function save(event) {
    event.preventDefault();
    if (saving) return;
    setSaving(true);
    setError("");
    const payload = {
      ...rule,
      allOf: rule.allOf.map(({ codes, ...group }) => ({
        ...group,
        anyOf: codes
          .split(";")
          .map((code) => code.trim())
          .filter(Boolean),
      })),
    };
    try {
      const data = await requestApi("controllers/courses/requirements.php", {
        method: "POST",
        headers: { "X-CSRF-Token": token },
        fields: { courseId: course.id, rule: JSON.stringify(payload) },
      });
      onSaved(course.courseCode, data.rule);
      onClose();
    } catch (e) {
      setError(e.message);
    } finally {
      setSaving(false);
    }
  }
  return (
    <CourseDialog
      title={`${course.courseCode} requirements`}
      onClose={onClose}
      busy={saving}
    >
      <p className="course-modal-subtitle">
        Edit shared catalog requirements. Every group is required; any course
        within a group can satisfy it. Changes also appear in flowsheet checks.
      </p>
      <form onSubmit={save} className="course-rule-form">
        <fieldset disabled={saving}>
          <legend>Course requirements</legend>
          <div className="course-rule-grid">
            <GradeSelect
              label="Minimum grade for degree credit (catalog default)"
              value={rule.minimumGrade}
              onChange={(value) => change("minimumGrade", value)}
            />
            <label>
              Minimum prior credits
              <ValidatedInput
                type="number"
                min="0"
                max="300"
                step="1"
                required
                value={rule.minimumCredits}
                onChange={(e) => change("minimumCredits", e.target.value)}
              />
            </label>
          </div>
          <p className="course-rule-hint">
            Degree-specific exceptions still require advisor review. No minimum
            means this course has no catalog-wide grade floor.
          </p>
          <h3>Prerequisites and corequisites</h3>
          {!rule.allOf.length && (
            <p>
              No prerequisite groups. Add a group to require another course.
            </p>
          )}
          <datalist id="requirement-course-codes">
            {catalog
              .filter((c) => c.id !== course.id)
              .map((c) => (
                <option key={c.id} value={c.courseCode}>
                  {c.title}
                </option>
              ))}
          </datalist>
          {rule.allOf.map((group, index) => (
            <fieldset className="course-rule-group" key={index}>
              <legend>Required group {index + 1}</legend>
              <label>
                Course code or alternatives separated by semicolons
                <ValidatedInput
                  required
                  list="requirement-course-codes"
                  limit={328}
                  value={group.codes}
                  placeholder="CSE 115; MTH 141"
                  onChange={(e) => changeGroup(index, "codes", e.target.value)}
                />
              </label>
              <div className="course-rule-grid">
                <label>
                  When to take it
                  <select
                    value={group.timing}
                    onChange={(e) =>
                      changeGroup(index, "timing", e.target.value)
                    }
                  >
                    <option value="before">Before this course</option>
                    <option value="same">In the same semester</option>
                    <option value="before_or_same">
                      Before or in the same semester
                    </option>
                  </select>
                </label>
                <GradeSelect
                  label="Minimum grade in a prerequisite"
                  value={group.minimumGrade}
                  onChange={(value) =>
                    changeGroup(index, "minimumGrade", value)
                  }
                />
              </div>
              <button
                type="button"
                className="course-delete-button"
                onClick={() =>
                  change(
                    "allOf",
                    rule.allOf.filter((_, i) => i !== index),
                  )
                }
              >
                Remove group {index + 1}
              </button>
            </fieldset>
          ))}
          <button
            type="button"
            className="course-edit-button"
            disabled={rule.allOf.length >= 30}
            onClick={() =>
              change("allOf", [
                ...rule.allOf,
                { codes: "", timing: "before", minimumGrade: "" },
              ])
            }
          >
            + Add requirement group
          </button>
          <label>
            Other requirements / advisor review notes
            <ValidatedTextarea
              maxLength={4000}
              rows={3}
              value={rule.reviewNotes}
              onChange={(e) => change("reviewNotes", e.target.value)}
              placeholder="Major restrictions, placement tests, approval, or other conditions"
            />
          </label>
          <div className="course-rule-grid">
            <label>
              Catalog year
              <ValidatedInput
                maxLength={30}
                calendarYear
                legacyValue={initialRule?.catalogYear}
                value={rule.catalogYear}
                onChange={(e) => change("catalogYear", e.target.value)}
                placeholder="2026–2027"
              />
            </label>
            <label>
              Source URL (optional)
              <ValidatedInput
                type="url"
                value={rule.sourceUrl}
                onChange={(e) => change("sourceUrl", e.target.value)}
                placeholder="https://catalogs.buffalo.edu/…"
              />
            </label>
          </div>
        </fieldset>
        {error && (
          <p role="alert" className="course-form-error">
            {error}
          </p>
        )}
        <div className="course-modal-actions">
          <button
            type="button"
            className="course-cancel"
            disabled={saving}
            onClick={onClose}
          >
            Cancel
          </button>
          <button type="submit" className="course-submit" disabled={saving}>
            {saving ? "Saving…" : "Save Requirements"}
          </button>
        </div>
      </form>
    </CourseDialog>
  );
}
