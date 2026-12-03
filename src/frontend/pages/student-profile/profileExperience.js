import { requestApi } from "../../lib/api.js";
export const experienceEndpoint = "controllers/student-profile/experience.php";
export const resumeLimit = 5 * 1024 * 1024;
export function resumeError(file, limit = resumeLimit) {
  if (
    !file ||
    !file.size ||
    !/\.pdf$/i.test(file.name) ||
    (file.type && file.type !== "application/pdf")
  )
    return "Choose a PDF résumé.";
  if (file.size > limit)
    return `Choose a PDF résumé no larger than ${(limit / (1024 * 1024)).toLocaleString(undefined, { maximumFractionDigits: 1 })} MB.`;
  return "";
}
export function internshipError(
  item,
  today = new Date().toISOString().slice(0, 7),
  saved = null,
) {
  if (!item.company?.trim() || !item.role?.trim())
    return "Enter an organization and internship role.";
  if (
    [...item.company.trim()].length > 150 ||
    [...item.role.trim()].length > 150 ||
    [...(item.description || "")].length > 2000
  )
    return "Your internship information is too long.";
  const month = /^[0-9]{4}-(0[1-9]|1[0-2])$/;
  if (!month.test(item.start) || !month.test(item.end))
    return "Enter start and end dates as YYYY-MM.";
  if (
    ["start", "end"].some((k) => item[k] < "2016-01" && item[k] !== saved?.[k])
  )
    return "Internship dates must be January 2016 or later.";
  if (item.end < item.start)
    return "End date must be on or after the start date.";
  if (item.end > today) return "Past internships cannot end in the future.";
  return "";
}
export function monthLabel(value) {
  if (!/^[0-9]{4}-(0[1-9]|1[0-2])$/.test(value)) return "";
  return new Date(value + "-02T12:00:00").toLocaleDateString(undefined, {
    month: "short",
    year: "numeric",
  });
}
export function profileDateLabel(value) {
  if (!value) return "";
  const date = new Date(
    value.replace(" ", "T") + (value.includes("Z") ? "" : "Z"),
  );
  return Number.isNaN(date.getTime())
    ? ""
    : date.toLocaleDateString(undefined, {
        month: "short",
        day: "numeric",
        year: "numeric",
      });
}
export async function saveExperience(
  action,
  revision,
  token,
  { internships, file, signal } = {},
) {
  const fields = new FormData();
  fields.append("action", action);
  fields.append("revision", String(revision));
  if (file) fields.append("resume", file);
  if (internships) fields.append("internships", JSON.stringify(internships));
  return requestApi(experienceEndpoint, {
    method: "POST",
    formData: fields,
    headers: { "X-CSRF-Token": token },
    signal,
  });
}
