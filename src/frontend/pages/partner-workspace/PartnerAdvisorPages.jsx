import React from "react";
import ManageCourses from "../manage-courses/ManageCourses.jsx";
import DegreePrograms from "../degree-programs/DegreePrograms.jsx";
import "../manage-courses/manage-courses.css";
import "../degree-programs/degree-programs.css";

export default function PartnerAdvisorPages({ view, header, load, editCourse, data, workspaceLink }) {
  const program = data.program;
  const request = async (path, options = {}) => {
    if (path === "controllers/courses/requirements.php") {
      return { available: false, rules: {}, programs: [], members: {} };
    }
    if (path.endsWith("/update-course.php")) {
      const { courses } = await editCourse(options.fields, options.headers["X-CSRF-Token"]);
      return { course: courses.find((course) => course.id === options.fields.courseId) };
    }
    if (options.method === "POST") throw new Error("This action is unavailable for partner schools.");
    if (path.endsWith("?requisites=1")) return { available: true, rules: {} };
    const catalog = await load(options.signal);
    if (path.endsWith("?catalog=1") || path.endsWith("/list-courses.php")) return catalog;
    const degree = program && {
      id: "school",
      name: program.program_name,
      degreeType: program.degree_type,
      year: String(data.catalogYear),
      status: "published",
      courses: catalog.courses,
      requirements: [],
      placements: data.placements.map((placement) => ({
        itemId: "course-" + placement.course_code,
        yearNumber: Number(placement.year_number),
        semester: placement.semester,
      })),
    };
    return { program: degree, programs: degree ? [degree] : [], csrfToken: catalog.csrfToken };
  };
  const school = {
    header, request,
    viewHref: workspaceLink("Degree Programs") + "&id=school",
    listHref: workspaceLink("Degree Programs"),
  };
  if (view === "Courses") return <ManageCourses school={school} />;
  const mode = new URLSearchParams(location.hash.split("?")[1]).has("id") ? "edit" : "list";
  return <DegreePrograms key={mode} school={school} mode={mode} />;
}
