// Presentation only: preserve the existing academic status normalization.
export const STATUS_LABELS = {
  completed: "Completed",
  "in-progress": "In progress",
  enrolled: "Enrolled",
  planned: "Planned (Flow)",
  required: "Not verified",
  missing: "Unmet requirement",
  failed: "No credit earned",
};

export function statusOf(item) {
  const raw = String(item?.status || "")
    .trim()
    .toLowerCase()
    .replaceAll("_", "-");
  if (raw === "completed" && ["F", "U", "W", "I"].includes(gradeOf(item)))
    return "failed";
  if (Object.prototype.hasOwnProperty.call(STATUS_LABELS, raw)) return raw;
  return item?.scheduled ? "planned" : "required";
}

export function gradeOf(item) {
  const grade = item?.finalGrade ?? item?.letterGrade ?? item?.grade;
  return typeof grade === "string" && grade.trim()
    ? grade.trim().toUpperCase()
    : null;
}
