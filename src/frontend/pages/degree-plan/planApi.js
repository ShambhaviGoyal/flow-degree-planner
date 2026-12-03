import { requestApi } from "../../lib/api.js";
const endpoint = "controllers/degree-plan/plan.php";
function validate(data) {
  if (!Array.isArray(data.entries) || typeof data.csrfToken !== "string") {
    throw new Error("The degree plan response is incomplete. Please reload.");
  }
  return data;
}
export async function loadDegreePlan(signal) {
  return validate(await requestApi(endpoint, { signal }));
}
export async function changeDegreePlan(action, entry, token) {
  const fields = { action, courseId: String(entry.id) };
  if (action !== "remove")
    Object.assign(fields, {
      term: entry.term,
      year: String(entry.year),
      status: entry.status,
      grade: entry.status === "completed" ? (entry.grade ?? "") : "",
      comments: entry.comments ?? "",
    });
  return validate(
    await requestApi(endpoint, {
      method: "POST",
      headers: { "X-CSRF-Token": token },
      fields,
    }),
  );
}
