import React from "react";
import { currentTerm } from "../lib/validation.js";
import { schoolRuntime } from "../lib/schoolRuntime.js";

// Only mount beside actions whose current-term check may use estimates. This
// status message is informational: it never marks the form invalid or blocks it.
export default function CalendarEstimateNotice({
  schoolKey = schoolRuntime?.key || "ub",
  active = true,
  now,
}) {
  if (!active) return null;
  let current;
  try {
    current = currentTerm(schoolKey, now);
  } catch {
    return null; // Configuration errors are handled by the actual validator.
  }
  if (!current.usesEstimates) return null;
  return (
    <p className="flow-calendar-notice" role="status">
      Future institutional dates are not yet verified. Flow is using estimated
      term boundaries for planning. Confirm official dates with your school.
    </p>
  );
}
