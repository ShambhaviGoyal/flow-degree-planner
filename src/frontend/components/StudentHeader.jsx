import React from "react";
import AppNavbar from "./AppNavbar.jsx";

const pages = {
  meetings: "#/student-appointments",
  appointments: "#/student-appointments",
  dashboard: "#/dashboard",
  plan: "#/degree-plan",
  flowsheet: "#/flowsheet",
  courses: "#/student-courses",
  "student-transcript": "#/student-transcript",
  "gpa-calculator": "#/gpa-calculator",
  "flow-ai": "#/flow-ai",
  "interest-groups": "#/interest-groups",
  profile: "#/profile",
};

// Student pages pass a page name: "dashboard", "courses" or "profile".
export default function StudentHeader({ active }) {
  return <AppNavbar role="student" active={pages[active]} />;
}
