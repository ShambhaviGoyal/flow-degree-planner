export const publicRoutes = new Set([
  "home",
  "faq",
  "register",
  "login",
  "forgot-password",
  "reset-password",
  "database-status",
  "advisor-register",
]);

if (import.meta.env?.VITE_PARTNER_SCHOOLS !== "0") {
  for (const route of [
    "school-login",
    "school-register",
    "school-advisor-register",
    "school-recovery",
  ])
    publicRoutes.add(route);
}

if (import.meta.env?.VITE_PARTNER_SCHOOLS !== "0")
  publicRoutes.add("school-workspace");

export const protectedRouteRoles = {
  curriculum: ["student", "advisor", "admin"],
  dashboard: ["student"],
  "degree-plan": ["student"],
  flowsheet: ["student"],
  "flow-ai": ["student"],
  "student-courses": ["student"],
  "student-transcript": ["student"],
  "gpa-calculator": ["student"],
  "interest-groups": ["student"],
  "interest-group": ["student"],
  profile: ["student"],
  "student-appointments": ["student"],
  "student-messages": ["student"],
  "advisor-messages": ["advisor"],
  "student-meeting-summary": ["student"],
  "student-meeting-notes": ["student"],
  "advisor-profile": ["advisor", "admin"],
  "advisor-account": ["advisor"],
  "advisor-grades": ["advisor"],
  "advisor-dashboard": ["advisor", "admin"],
  "advisor-student-flowsheet": ["advisor"],
  "degree-programs": ["advisor", "admin"],
  "create-degree-program": ["advisor", "admin"],
  "edit-degree-program": ["advisor", "admin"],
  courses: ["advisor", "admin"],
  "advisor-meeting-summary": ["advisor", "admin"],
  "advisor-meeting-notes": ["advisor", "admin"],
  notifications: ["student", "advisor", "admin"],
  planner: ["student", "advisor"],
};

export const routeNameOf = (route) => route.split("?")[0];

export function routeAccess(routeName, auth, routeVersion) {
  if (publicRoutes.has(routeName)) return "public";
  const roles = Object.hasOwn(protectedRouteRoles, routeName)
    ? protectedRouteRoles[routeName]
    : null;
  if (!roles) return "denied";
  if (auth.routeVersion !== routeVersion || auth.status === "checking")
    return "checking";
  if (auth.status === "error") return "error";
  if (auth.status !== "ready") return "checking";
  return roles.includes(auth.role) ? "allowed" : "denied";
}

export function sessionFailureAction(error) {
  if (error.name === "AbortError") return "ignore";
  return error.status === 401 ? "redirect-home" : "show-error";
}
