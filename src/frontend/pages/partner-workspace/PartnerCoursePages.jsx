import React from "react";
import DegreePlan from "../degree-plan/DegreePlan.jsx";
import StudentCourseCatalog from "../student-courses/StudentCourseCatalog.jsx";
import { requestApi } from "../../lib/api.js";

const endpoint = "controllers/partner-curriculum/course-planning.php";
export const load = (signal) => requestApi(endpoint, { signal });
const save = (json, token) =>
  requestApi(endpoint, {
    method: "POST",
    json,
    headers: { "X-CSRF-Token": token },
  });
export const editCourse = (fields, token) =>
  save({ ...fields, action: "edit-course" }, token);
const change = (action, entry, token) =>
  save({ ...entry, action, courseId: entry.id }, token);
const favorite = async (course, token) => {
  const result = await save(
    { action: "favorite", courseId: course.id, favorite: !course.isFavorite },
    token,
  );
  return result.courses.find((item) => item.id === course.id);
};

export default function PartnerCoursePages({
  schoolKey,
  view,
  header,
  role,
  workspaceLink,
  groups,
}) {
  const school = {
    key: schoolKey,
    header,
    load,
    change,
    favorite,
    coursesHref: workspaceLink("Courses"),
    planHref: workspaceLink("Degree Plan"),
    requirements: groups.length ? (
      <ul>
        {groups.map((group, index) => (
          <li key={index}>
            {group.name}
            {typeof group.met === "boolean" &&
              (group.met ? " · Met" : " · Not yet met")}
          </li>
        ))}
      </ul>
    ) : (
      <p className="plan-empty">
        Your school has not published audit requirements yet.
      </p>
    ),
  };
  return view === "Degree Plan" ? (
    <DegreePlan school={school} />
  ) : (
    <StudentCourseCatalog school={school} />
  );
}
