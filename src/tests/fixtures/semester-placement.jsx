import React from "react";
import { createRoot } from "react-dom/client";
import StudentFlowsheet from "../../frontend/pages/student-flowsheet/StudentFlowsheet.jsx";
const a = {
  id: 1,
  courseCode: "COL 111",
  title: "Earlier course",
  credits: 3,
  status: "planned",
  term: "Fall",
  year: 2026,
};
const b = {
  id: 2,
  courseCode: "APY 104",
  title: "Later course",
  credits: 3,
  status: "planned",
  term: "Fall",
  year: 2027,
};
window.fetch = async (input, options = {}) => {
  const path = new URL(input, location.href).pathname;
  if (options.method && options.method !== "GET")
    return new Response(JSON.stringify({ message: "Read-only fixture" }), {
      status: 405,
    });
  let data;
  if (path.endsWith("/student-flowsheet/student-flowsheet.php"))
    data = {
      success: true,
      program: {
        name: "Semester QA",
        degreeType: "BS",
        catalogYear: 2026,
        totalCredits: 6,
      },
      requirementCount: 2,
      terms: [
        { key: "year-1-fall", courses: [a] },
        { key: "year-2-fall", courses: [b] },
      ],
      requirementGroups: [],
      requisiteRulesAvailable: false,
    };
  else if (path.endsWith("/degree-plan/plan.php"))
    data = { entries: [a, b], csrfToken: "fixture" };
  else if (path.endsWith("/student-flowsheet/save.php"))
    data = { admissionTerm: "Fall", admissionYear: 2026 };
  else if (path.endsWith("/auth/session.php"))
    data = { user: { id: 1, role: "student", displayName: "Semester QA" } };
  else if (path.endsWith("/student-profile/student-profile.php"))
    data = { profile: { firstName: "Semester", lastName: "QA" } };
  else if (path.includes("/notifications/"))
    data = { notifications: [], unreadCount: 0 };
  else data = { success: true };
  return new Response(JSON.stringify(data), {
    headers: { "Content-Type": "application/json" },
  });
};
createRoot(document.getElementById("root")).render(<StudentFlowsheet />);
