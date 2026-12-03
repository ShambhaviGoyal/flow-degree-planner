import CalendarEstimateNotice from "../../components/CalendarEstimateNotice.jsx";
import {
  currentTerm,
  requiresCurrentTerm,
  termError,
} from "../../lib/validation.js";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import React from "react";
export const statusLabels = {
  planned: "Planned",
  "in-progress": "In progress",
  completed: "Completed",
};
export const gradeOptions = [
  "A+",
  "A",
  "A-",
  "B+",
  "B",
  "B-",
  "C+",
  "C",
  "C-",
  "D+",
  "D",
  "D-",
  "F",
  "P",
  "S",
  "U",
  "W",
  "I",
];
export default function PlanFields({
  value,
  onChange,
  disabled,
  saved = null,
  schoolKey = schoolRuntime?.key || "ub",
}) {
  const field = (key) => ({
    value: value[key],
    disabled,
    onChange: (event) => {
      const updated = { ...value, [key]: event.target.value };
      if (key === "status" && updated.status !== "completed")
        updated.grade = "";
      onChange(updated);
    },
  });
  return (
    <div className="plan-fields">
      <CalendarEstimateNotice
        schoolKey={schoolKey}
        active={requiresCurrentTerm(
          value.term,
          value.year,
          value.status,
          saved,
        )}
      />
      {termError(value.term, value.year, value.status, saved, schoolKey) && (
        <p data-flow-invalid="true" tabIndex={-1} role="alert">
          {termError(value.term, value.year, value.status, saved, schoolKey)}
        </p>
      )}
      <label>
        Semester
        <select {...field("term")} required>
          {["Winter", "Spring", "Summer", "Fall"].map((term) => (
            <option key={term}>{term}</option>
          ))}
        </select>
      </label>
      <label>
        Year
        <ValidatedInput
          type="number"
          calendarYear
          min={
            saved &&
            Number(saved.year) < 2016 &&
            String(saved.year) === String(value.year)
              ? saved.year
              : 2016
          }
          max="2200"
          required
          {...field("year")}
        />
      </label>
      <label>
        Status
        <select {...field("status")} required>
          {Object.entries(statusLabels).map(([key, label]) => (
            <option key={key} value={key}>
              {label}
            </option>
          ))}
        </select>
      </label>
      {value.status === "completed" && (
        <label>
          Final grade (required)
          <select {...field("grade")} value={value.grade ?? ""} required>
            <option value="">Not recorded</option>
            {gradeOptions.map((grade) => (
              <option key={grade} value={grade}>
                {grade}
              </option>
            ))}
          </select>
        </label>
      )}
      <label className="plan-comments-label">
        Comments (optional)
        <ValidatedTextarea
          value={value.comments ?? ""}
          disabled={disabled}
          maxLength={2000}
          rows={3}
          placeholder="Notes about this course"
          onChange={(event) =>
            onChange({ ...value, comments: event.target.value })
          }
        />
      </label>
    </div>
  );
}
export function defaultPlanFields(schoolKey = schoolRuntime?.key || "ub") {
  let term;
  try {
    term = currentTerm(schoolKey);
  } catch {
    term = { term: "", year: "" };
  }
  return {
    term: term.term,
    year: String(term.year),
    status: "planned",
    grade: "",
    comments: "",
  };
}
