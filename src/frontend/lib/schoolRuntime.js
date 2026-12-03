import { partnerSchools } from "../pages/partner-login/schools.js";

const key = import.meta.env?.VITE_SCHOOL_KEY || "";
if (key && !Object.hasOwn(partnerSchools, key))
  throw new Error("Unknown school build.");
export const schoolRuntime = key ? { key, ...partnerSchools[key] } : null;

// A school build is deployed at schools/<key>/app/. UB's default path is unchanged.
export const centralBackend = new URL(
  schoolRuntime ? "../../../backend/" : "../backend/",
  window.location.href,
);
export const ubLoginUrl = new URL("../app/#/login", centralBackend).href;

export function schoolEntryUrl(school) {
  if (!Object.hasOwn(partnerSchools, school))
    throw new Error("Choose your school.");
  return new URL(
    `../schools/${school}/backend/controllers/school-runtime/entry.php`,
    centralBackend,
  );
}
export async function enterSchoolRuntime(school, csrfToken) {
  const response = await fetch(schoolEntryUrl(school), {
    method: "POST",
    credentials: "same-origin",
    headers: { "X-CSRF-Token": csrfToken, "Content-Type": "application/json" },
    body: "{}",
  });
  let result;
  try {
    result = await response.json();
  } catch {
    throw new Error("The school workspace could not be opened.");
  }
  if (!response.ok || !result.success)
    throw new Error(
      result.message || "The school workspace could not be opened.",
    );
  const destination = new URL(result.destination, window.location.origin);
  const allowed = new URL(`../schools/${school}/app/`, centralBackend);
  if (
    destination.origin !== allowed.origin ||
    destination.pathname !== allowed.pathname
  )
    throw new Error("Invalid school destination.");
  window.location.assign(destination.href);
}
