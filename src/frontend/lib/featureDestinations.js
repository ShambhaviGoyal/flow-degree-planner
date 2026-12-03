export const featureDestinations = {
  flowsheet: "student",
  "student-courses": "student",
  "gpa-calculator": "student",
  "student-appointments": "student",
  courses: "advisor",
  "degree-programs": "advisor",
  "advisor-dashboard": "advisor",
  "advisor-account": "advisor",
};

export function loginRoleForDestination(destination) {
  return Object.hasOwn(featureDestinations, destination)
    ? featureDestinations[destination]
    : "student";
}

export function destinationAfterLogin(role, destination) {
  const permitted = Object.hasOwn(featureDestinations, destination)
    ? featureDestinations[destination]
    : null;
  if (permitted === "student" && role === "student") return destination;
  if (permitted === "advisor" && ["advisor", "admin"].includes(role))
    return destination;
  if (role === "student") return "dashboard";
  if (role === "advisor") return "advisor-dashboard";
  if (role === "admin") return "courses";
  return null;
}
