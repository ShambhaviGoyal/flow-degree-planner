import React, { useState } from "react";
import { createRoot } from "react-dom/client";
import StudentFlowsheet from "../../frontend/pages/student-flowsheet/StudentFlowsheet.jsx";
import routeCss from "../../frontend/pages/student-flowsheet/student-flowsheet.css?inline";
const inputs = [
  ["COMPLETED", "completed", "A"],
  ["IN-PROGRESS", "in-progress"],
  ["ENROLLED", "enrolled"],
  ["PLANNED", "planned"],
  ["MISSING", "missing"],
  ["FAILED", "completed", "F"],
  ["UNVERIFIED", "required"],
  ["UNKNOWN", "unknown"],
];
const courses = inputs.map(([name, status, grade], i) => ({
  id: i + 1,
  courseCode: `QA-${name}`,
  title: `Fixture ${name}`,
  status,
  grade,
  credits: 3,
  scheduled: false,
}));
let dataset = "all";
let writes = 0;
window.fetch = async (input, options = {}) => {
  const path = new URL(input, location.href).pathname;
  let data = { success: true };
  if (options.method && options.method !== "GET") {
    writes++;
    return new Response(JSON.stringify({ message: "Fixture is read-only" }), {
      status: 405,
    });
  }
  if (path.endsWith("/auth/session.php"))
    data = { user: { id: 1, role: "student", displayName: "Color QA" } };
  else if (path.endsWith("/student-profile/student-profile.php"))
    data = { profile: { firstName: "Color", lastName: "QA" } };
  else if (path.endsWith("/student-flowsheet/student-flowsheet.php"))
    data = {
      program: {
        name: "Color QA",
        degreeType: "Bachelor of Science",
        catalogYear: 2026,
      },
      terms: [
        {
          key: "year-1-fall",
          courses:
            dataset === "empty"
              ? []
              : dataset === "planned"
                ? [courses[3]]
                : courses,
        },
      ],
      requirementGroups: [],
      requisiteRulesAvailable: false,
    };
  else if (path.endsWith("/degree-plan/plan.php"))
    data = { entries: [], csrfToken: "fixture" };
  else if (path.endsWith("/student-flowsheet/save.php"))
    data = { admissionTerm: "Fall", admissionYear: 2026 };
  else if (path.includes("/notifications/"))
    data = { notifications: [], unreadCount: 0 };
  else throw new Error(`Unexpected fixture request: ${path}`);
  return new Response(JSON.stringify(data), {
    status: 200,
    headers: { "Content-Type": "application/json" },
  });
};
function Fixture() {
  const [version, setVersion] = useState(0);
  const [report, setReport] = useState("");
  return (
    <>
      <aside
        style={{ padding: 16, fontFamily: "Arial", background: "#eef3f8" }}
        aria-label="Fixture controls"
      >
        <label>
          Dataset{" "}
          <select
            onChange={(e) => {
              dataset = e.target.value;
              setVersion((v) => v + 1);
              setReport("");
            }}
            defaultValue="all"
          >
            <option value="all">All statuses</option>
            <option value="empty">Empty</option>
            <option value="planned">Planned only</option>
          </select>
        </label>{" "}
        <button onClick={() => setReport(JSON.stringify({ writes, courses }))}>
          Inspect fixture
        </button>
        <p>
          Local read-only fixture. All requests are intercepted; no live student
          data is used.
        </p>
        <output aria-label="Fixture data">{report}</output>
      </aside>
      <StudentFlowsheet key={version} />
      {/* App.jsx injects this route stylesheet after the bundled status CSS. */}
      <style>{routeCss}</style>
    </>
  );
}
createRoot(document.getElementById("root")).render(<Fixture />);
