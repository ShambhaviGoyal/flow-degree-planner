import React from "react";
import { createRoot } from "react-dom/client";
import Curriculum from "../../frontend/pages/curriculum/Curriculum.jsx";
import "../../frontend/pages/curriculum/curriculum.css";
import corrections from "../../database/imports/pathway_requisite_corrections_2026.json";
import facts from "../../database/imports/pathway_course_facts_2026.json";

const rules = Object.fromEntries(
  Object.entries(corrections).map(([code, change]) => [code, change.after]),
);
// These unresolved alternatives are deliberately not converted into mandatory courses.
rules["CHI 202"] = {
  allOf: [],
  status: "conditional",
  reviewNotes: "Pre-Requisite: CHI 201 or AVANT Placement Scores of 5.",
};
const codes = [
  "CHI 301",
  "CHI 302",
  "CHI 202",
  "CHI 204",
  "CHI 104",
  "CHI 114",
];
const nodes = codes.map((code, i) => ({
  code,
  membership: i < 2 ? "required" : "prerequisite",
  course: {
    id: i + 1,
    courseCode: code,
    title: facts.find((c) => c.courseCode === code)?.title || code,
    credits: 3,
  },
  rule: rules[code] || null,
  ruleKnown: !!rules[code],
}));
const edges = nodes.flatMap((node) =>
  (node.rule?.allOf || []).flatMap((group, i) =>
    group.anyOf.map((from) => ({
      from,
      to: node.code,
      group: i,
      alternative: group.anyOf.length > 1,
      timing: group.timing,
    })),
  ),
);
const program = {
  id: 1,
  name: "Prerequisite correction fixture",
  degreeType: "Bachelor of Science",
  year: 2026,
};
window.fetch = async (input, options = {}) => {
  if (options.method && options.method !== "GET")
    throw new Error("Read-only fixture");
  const url = new URL(input, location.href);
  let data;
  if (url.pathname.endsWith("/curriculum/view.php"))
    data = url.searchParams.has("programId")
      ? { program, nodes, edges }
      : { programs: [program] };
  else if (url.pathname.endsWith("/auth/session.php"))
    data = { user: { id: 1, role: "student", displayName: "Local QA" } };
  else if (url.pathname.includes("/notifications/"))
    data = { notifications: [], unreadCount: 0 };
  else data = { profile: { firstName: "Local", lastName: "QA" } };
  return new Response(JSON.stringify({ success: true, ...data }), {
    headers: { "Content-Type": "application/json" },
  });
};
createRoot(document.getElementById("root")).render(<Curriculum />);
