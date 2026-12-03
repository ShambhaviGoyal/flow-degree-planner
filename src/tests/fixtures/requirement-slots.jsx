import React from "react";
import { createRoot } from "react-dom/client";
import StudentFlowsheet from "../../frontend/pages/student-flowsheet/StudentFlowsheet.jsx";
const fixed = {
  id: 1,
  courseCode: "FIX 101",
  title: "Fixed course",
  credits: 3,
  status: "planned",
  term: "Fall",
  year: 2026,
};
const a = {
  id: 2,
  courseCode: "OPT 101",
  title: "First option",
  credits: 3,
  status: "planned",
  term: "Fall",
  year: 2026,
};
const b = { id: 3, courseCode: "OPT 102", title: "Second option", credits: 3 };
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
        name: "Slot QA",
        degreeType: "BS",
        catalogYear: 2026,
        totalCredits: 3,
      },
      requirementCount: 1,
      terms: [{ key: "year-1-fall", courses: [fixed, a] }],
      requirementGroups: [
        {
          id: "slot",
          name: "Choose an option",
          yearNumber: 1,
          semester: "Fall",
          eligibleCourses: [a, b],
        },
      ],
      selectedRequirements: { slot: 2 },
      requisiteRulesAvailable: false,
    };
  else if (path.endsWith("/degree-plan/plan.php"))
    data = { entries: [fixed, a], csrfToken: "fixture" };
  else if (path.endsWith("/student-flowsheet/save.php"))
    data = { admissionTerm: "Fall", admissionYear: 2026 };
  else if (path.endsWith("/auth/session.php"))
    data = { user: { id: 1, role: "student", displayName: "Slot QA" } };
  else if (path.endsWith("/student-profile/student-profile.php"))
    data = { profile: { firstName: "Slot", lastName: "QA" } };
  else if (path.includes("/notifications/"))
    data = { notifications: [], unreadCount: 0 };
  else data = { success: true };
  return new Response(JSON.stringify(data), {
    headers: { "Content-Type": "application/json" },
  });
};
createRoot(document.getElementById("root")).render(<StudentFlowsheet />);
