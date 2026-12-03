import React, { useState } from "react";
import { changeDegreePlan } from "./planApi.js";
import PlanFields, { defaultPlanFields } from "./PlanFields.jsx";
export default function AddToPlan({
  schoolKey,
  course,
  entry,
  onAdded,
  available,
  token,
  change = changeDegreePlan,
  planHref = "#/degree-plan",
}) {
  const [open, setOpen] = useState(false);
  const [fields, setFields] = useState(() => defaultPlanFields(schoolKey));
  const [pending, setPending] = useState(false);
  const [error, setError] = useState("");
  async function submit(event) {
    event.preventDefault();
    if (pending) return;
    setPending(true);
    setError("");
    try {
      const data = await change("add", { ...course, ...fields }, token);
      onAdded(data.entries);
      setOpen(false);
    } catch (err) {
      setError(err.message);
    } finally {
      setPending(false);
    }
  }
  if (entry)
    return (
      <p className="plan-confirmation" role="status">
        In your degree plan · {entry.term} {entry.year} ·{" "}
        {entry.status === "completed"
          ? "Completed"
          : entry.status === "in-progress"
            ? "In progress"
            : "Planned"}
        {entry.grade ? ` · Grade ${entry.grade}` : ""}.{" "}
        {entry.gradeLocked && (
          <span>Final grade recorded by your advisor. </span>
        )}
        <a href={planHref}>
          {entry.gradeLocked
            ? "View degree plan →"
            : "View or edit degree plan →"}
        </a>
        {entry.comments ? (
          <span className="plan-catalog-notes">Notes: {entry.comments}</span>
        ) : null}
      </p>
    );
  return (
    <div className="plan-add">
      <button
        type="button"
        disabled={!available || pending}
        onClick={() => setOpen(!open)}
        aria-expanded={open}
      >
        Add {course.courseCode} to degree plan
      </button>
      {open && (
        <form onSubmit={submit}>
          <PlanFields
            schoolKey={schoolKey}
            value={fields}
            onChange={setFields}
            disabled={pending}
          />
          <button disabled={pending}>
            {pending ? "Adding…" : "Add to plan"}
          </button>{" "}
          <button
            type="button"
            disabled={pending}
            onClick={() => setOpen(false)}
          >
            Cancel
          </button>
        </form>
      )}
      {error && <p role="alert">{error}</p>}
    </div>
  );
}
