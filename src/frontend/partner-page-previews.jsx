import buffaloCurriculum from "../database/seed/partner-schools/buffalo-state-2026.json";
import stonyCurriculum from "../database/seed/partner-schools/stony-brook-2026.json";
import bingCurriculum from "../database/seed/partner-schools/binghamton-2026.json";
const curricula = { "buffalo-state": buffaloCurriculum, "stony-brook": stonyCurriculum, binghamton: bingCurriculum };
const snapshots = Object.fromEntries(Object.entries(curricula).map(([key, value]) => [key, { edition: value.sourceEdition, source: value.sourceUrl, courses: value.courses, reviewNotes: value.notes }]));
import { schoolRuntime } from "./lib/schoolRuntime.js";
import React from "react";
import { createRoot } from "react-dom/client";
import { pages } from "./App.jsx";
import Login from "./pages/login/Login.jsx";
import StudentRegistration from "./pages/student-registration/StudentRegistration.jsx";
import AdvisorRegister from "./pages/advisor-registration/AdvisorRegister.jsx";
import loginCss from "./pages/login/login.css?inline";
import registerCss from "./pages/student-registration/student-registration.css?inline";
import advisorCss from "./pages/advisor-registration/AdvisorRegister.css?inline";
pages["login"] = { Component: () => <Login partner={false} />, css: loginCss };
pages["school-login"] = { Component: () => <Login partner />, css: loginCss };
pages["school-register"] = {
  Component: () => <StudentRegistration partner />,
  css: registerCss,
};
pages["school-advisor-register"] = {
  Component: () => <AdvisorRegister partner />,
  css: advisorCss,
};
import { previewAppointments } from "./pages/student-appointments/appointments.js";
const q = new URLSearchParams(location.search),
  role = q.get("role") || "student",
  school = schoolRuntime?.key || q.get("school") || "buffalo-state";
const schools = {
  "buffalo-state": [
    "Buffalo State University",
    "Mathematics",
    "Bachelor of Arts",
    "MAT 161",
    "Calculus I",
  ],
  "stony-brook": [
    "Stony Brook University",
    "Civil Engineering",
    "Bachelor of Engineering",
    "AMS 151",
    "Applied Calculus I",
  ],
  binghamton: [
    "Binghamton University",
    "Biological Sciences",
    "Bachelor of Science",
    "BIOL 113",
    "Introduction to Cell and Molecular Biology",
  ],
};
const [schoolName, major, degreeType, code, title] =
  schools[school] || schools["buffalo-state"];
const routes =
  role === "advisor"
    ? [
        "advisor-dashboard",
        "degree-programs",
        "create-degree-program",
        "edit-degree-program",
        "curriculum",
        "courses",
        "advisor-profile",
        "advisor-meeting-summary",
        "advisor-meeting-notes",
        "notifications",
      ]
    : [
        "dashboard",
        "degree-plan",
        "flowsheet",
        "student-courses",
        "flow-ai",
        "interest-groups",
        "student-appointments",
        "student-meeting-summary",
        "student-meeting-notes",
        "profile",
        "notifications",
      ];
routes.push("curriculum-review");
routes.unshift("login");
routes.push(
  "school-login",
  role === "advisor" ? "school-advisor-register" : "school-register",
);
const labels = {
  login: "UB Login — Not a UB student/faculty link",
  "curriculum-review": "Curriculum Data Review",
  "school-login": "School Login",
  "school-register": "Student Registration",
  "school-advisor-register": "Advisor Registration",
  dashboard: "Dashboard",
  "advisor-dashboard": "Dashboard",
  "degree-plan": "Degree Plan",
  flowsheet: "Flowsheet",
  "student-courses": "Courses",
  courses: "Courses",
  "degree-programs": "Degree Programs",
  "create-degree-program": "Create Degree Program",
  "edit-degree-program": "Edit Degree Program",
  curriculum: "Curriculum",
  "student-appointments": "Appointments",
  "advisor-profile": "Availability & Meetings",
  "student-meeting-summary": "Meeting Summary",
  "advisor-meeting-summary": "Meeting Summary",
  "student-meeting-notes": "Private Meeting Notes",
  "advisor-meeting-notes": "Private Meeting Notes",
  profile: "Profile",
  "interest-groups": "Interest Groups",
  "flow-ai": "Flow AI",
  notifications: "Notifications",
};
const route = q.get("page");
const url = (r, params = "") =>
  `/partner-page-previews.html?role=${role}&school=${school}&page=${r}${params}`;
if (route)
  location.hash =
    "/" +
    route +
    ([
      "edit-degree-program",
      "student-meeting-summary",
      "student-meeting-notes",
      "advisor-meeting-summary",
      "advisor-meeting-notes",
    ].includes(route)
      ? "?id=103"
      : "");
const course = {
  id: 1,
  courseCode: code,
  title,
  credits: 4,
  description:
    "Sample course used to review the shared page layout. This preview does not certify degree requirements.",
  professor: "Taylor Morgan",
  meetingTime: "MWF 10:00 AM",
  location: "Science Building 204",
  isFavorite: true,
};
let courses = snapshots[school].courses.map((c, i) => ({
  ...course,
  ...c,
  id: i + 1,
  isFavorite: i === 0,
  credits: Number(c.credits),
  professor: c.professor || "",
  meetingTime: c.meetingTime || "",
  location: c.location || "",
  description: c.description,
}));
const previewKey = "flow-school-curriculum-review-v3-" + school;
try {
  const saved = JSON.parse(localStorage.getItem(previewKey) || "null");
  if (saved?.courses) courses = saved.courses;
} catch {}
let entries = [];
const sourceCurriculum = curricula[school];
const idsByCode = Object.fromEntries(courses.map(c => [c.courseCode,c.id]));
const required = courses.filter(c => sourceCurriculum.courses.find(row => row.courseCode === c.courseCode)?.required);
let program = {
  id: 1, name: major, programName: major, degreeType, year: "2026", catalogYear: "2026",
  status: "draft", source: "csv", courses: required,
  requirements: sourceCurriculum.requirements.map(r => ({
    id: "requirement-" + r.key, name: r.name, description: r.description,
    courseIds: r.includedCourseCodes.map(code => idsByCode[code]),
    excludedCourseIds: r.excludedCourseCodes.map(code => idsByCode[code]),
    creditMinimum: r.creditMinimum, creditMaximum: r.creditMaximum,
  })),
  placements: sourceCurriculum.placements.map(p => ({
    itemId: p.courseCode ? "course-" + idsByCode[p.courseCode] : "requirement-" + p.requirementKey,
    yearNumber: p.yearNumber, semester: p.semester,
  })),
};
try {
  const saved = JSON.parse(localStorage.getItem(previewKey) || "null");
  if (saved?.entries) entries = saved.entries;
  if (saved?.program) program = saved.program;
} catch {}
function persist() {
  localStorage.setItem(
    previewKey,
    JSON.stringify({ courses, entries, program }),
  );
}
const profile = {
  success: true,
  csrfToken: "preview",
  studentName: "Alex Student",
  firstName: "Alex",
  lastName: "Student",
  preferredName: "Alex",
  initials: "AS",
  major,
  classYear: "Junior",
  summary: `${major} student at ${schoolName}`,
  interests: ["Research", "Community"],
  careerTags: ["Graduate studies"],
  careerGoal: "Explore career opportunities",
  careerDetails: "Discuss next steps with my advisor.",
  comments: "Preparing for next semester.",
  stats: ["1 program", "2 interests", "1 career tag"],
  programs: [
    {
      id: 1,
      name: major,
      type: "Major",
      status: "Active",
      catalogYear: "2026",
    },
  ],
  previousEducation: [],
  extensionsAvailable: true,
  startedAt: "2026-08-24",
  graduationSeason: "Spring",
  graduationYear: "2030",
  graduationDate: "",
  backupEmail: "alex@example.com",
  ubit: "alexstudent",
  email:
    "alex@" +
    {
      "buffalo-state": "buffalostate.edu",
      "stony-brook": "stonybrook.edu",
      binghamton: "binghamton.edu",
    }[school],
  revision: 1,
};
const appointments = previewAppointments();
appointments.advisors.forEach((a) => {
  a.name = a.id === 1 ? "Taylor Morgan" : "Jordan Lee";
  a.email = "advisor@example.com";
});
const meeting = {
  id: 103,
  source: "request",
  status: "Scheduled",
  startsAt: appointments.slots[0].startsAt,
  endsAt: appointments.slots[0].endsAt,
  mode: "Online",
  location: "Online",
  student: { id: 1, name: "Alex Student", displayName: "Alex Student" },
  advisor: { id: 2, name: "Taylor Morgan", displayName: "Taylor Morgan" },
  studentName: "Alex Student",
  advisorName: "Taylor Morgan",
  counterpart: "Taylor Morgan",
  summaryPublished: true,
  note: "Review next semester courses",
  canWrite: true,
  privateNote: {
    body: "Questions to discuss at our meeting.",
    revision: 0,
    updatedAt: null,
  },
  draft: {
    body: "Reviewed next semester courses.",
    actions: "Confirm course selections with your advisor.",
    revision: 0,
  },
  summary: {
    body: "Reviewed next semester courses.",
    actions: "Confirm course selections with your advisor.",
    publishedAt: "2026-11-11 12:00:00",
  },
};
appointments.appointments = [{ ...meeting, advisorId: 1 }];
const advisorRequests = [
  {
    appointment_id: meeting.id,
    first_name: "Alex",
    last_name: "Student",
    starts_at: meeting.startsAt.slice(0, 19).replace("T", " "),
    ends_at: meeting.endsAt.slice(0, 19).replace("T", " "),
    status: "Scheduled",
    meeting_mode: "Online",
    location: "Online",
    student_note: meeting.note,
  },
];
window.fetch = async (input, options = {}) => {
  const u = new URL(String(input), location.href);
  let data = { success: true, csrfToken: "preview" };
  const fields =
    options.body instanceof FormData
      ? Object.fromEntries(options.body)
      : Object.fromEntries(
          new URLSearchParams(
            typeof options.body === "string" ||
              options.body instanceof URLSearchParams
              ? options.body
              : "",
          ),
        );
  if (
    options.method === "POST" &&
    u.pathname.includes("/courses/") &&
    (u.pathname.includes("update-course") || u.pathname.includes("add-course"))
  ) {
    const id =
      Number(fields.courseId) || Math.max(...courses.map((c) => c.id)) + 1;
    const changed = {
      ...courses.find((c) => c.id === id),
      ...fields,
      id,
      credits: Number(fields.credits),
    };
    courses = [...courses.filter((c) => c.id !== id), changed];
    persist();
    return new Response(JSON.stringify({ ...data, course: changed }), {
      headers: { "Content-Type": "application/json" },
    });
  }
  if (
    options.method === "POST" &&
    u.pathname.includes("degree-program") &&
    fields.program
  ) {
    const saved = JSON.parse(fields.program);
    program = {
      ...program,
      ...saved,
      courses: (saved.courseIds || [])
        .map((id) => courses.find((c) => c.id === id))
        .filter(Boolean),
    };
    persist();
    return new Response(JSON.stringify({ ...data, program }), {
      headers: { "Content-Type": "application/json" },
    });
  }

  if (u.pathname.includes("school-runtime/catalog-drafts.php"))
    data.drafts = sourceCurriculum.unresolvedCourses
      .filter(draft => !courses.some(c => c.courseCode === draft.courseCode))
      .map(draft => ({...draft, title: draft.title || "", credits: "", pendingDraft: true,
        description: `${draft.reason}\nSource: ${draft.sourceUrl}`}));
  else if (u.pathname.includes("session.php"))
    data.user = {
      id: role === "advisor" ? 2 : 1,
      role,
      displayName: role === "advisor" ? "Taylor Morgan" : "Alex Student",
    };
  else if (u.pathname.includes("student-profile")) data = profile;
  else if (u.pathname.includes("student-home"))
    data = {
      ...data,
      studentName: "Alex",
      degree: {
        programName: major,
        department: schoolName,
        catalogYear: "2026–2027",
        status: "Active",
      },
      upcomingAppointments: [],
      appointments: [],
    };
  else if (u.pathname.includes("advisor-home"))
    data = {
      ...data,
      advisor: { displayName: "Taylor Morgan" },
      upcomingAppointments: [],
    };
  else if (u.pathname.includes("student-flowsheet/save"))
    data = {
      ...data,
      admissionTerm: "Fall",
      admissionYear: 2026,
      moves: [],
      selectedRequirements: {},
    };
  else if (u.pathname.includes("student-flowsheet"))
    data = {
      ...data,
      program: { ...program, totalCredits: required.reduce((n,c)=>n+c.credits,0) },
      programs: [program],
      terms: Array.from({ length: 4 }, (_, i) =>
        ["Fall", "Spring"].map((semester) => ({
          key: `year-${i + 1}-${semester.toLowerCase()}`,
          yearNumber: i + 1,
          semester,
          courses: required.filter((c) =>
            program.placements.some(
              (p) =>
                p.itemId === "course-" + c.id &&
                p.yearNumber === i + 1 &&
                p.semester === semester,
            ),
          ),
        })),
      ).flat(),
      requirementGroups: program.requirements.map((r) => ({
        ...r,
        ...program.placements.find(p => p.itemId === r.id),
        eligibleCourses: r.courseIds
          .map((id) => courses.find((c) => c.id === id))
          .filter(Boolean),
        credits: null,
      })),
      requirementCount: required.length,
      requisiteRules: {},
      requisiteRulesAvailable: false,
    };
  else if (u.pathname.includes("degree-plan")) {
    if (options.method === "POST") {
      const f = new URLSearchParams(options.body),
        id = Number(f.get("courseId")),
        entry = {
          ...courses.find((c) => c.id === id),
          ...Object.fromEntries(f),
          id,
          year: Number(f.get("year")),
        };
      entries = entries.filter((e) => e.id !== id);
      if (f.get("action") !== "remove") entries.push(entry);
      persist();
    }
    data = { ...data, entries };
  } else if (u.pathname.includes("meeting-records"))
    data = {
      ...data,
      viewer: { id: role === "advisor" ? 2 : 1 },
      meetings: [meeting],
      record: meeting,
    };
  else if (u.pathname.includes("student-appointments"))
    data = { ...data, ...appointments };
  else if (u.pathname.includes("appointments"))
    data = {
      ...data,
      timeZone: "America/New_York",
      availability: appointments.slots.map((s) => ({
        starts_at: s.startsAt.slice(0, 19).replace("T", " "),
        ends_at: s.endsAt.slice(0, 19).replace("T", " "),
      })),
      requests: advisorRequests,
    };
  else if (u.pathname.includes("notifications"))
    data = { ...data, notifications: [], unreadCount: 0, available: true };
  else if (u.pathname.includes("interest-group"))
    data = { ...data, groups: [], available: true, memberships: [] };
  else if (
    u.pathname.includes("degree-program") ||
    u.pathname.includes("curriculum")
  )
    data = {
      ...data,
      programs: [program],
      program,
      courses,
      rules: {},
      available: true,
      members: {},
      nodes: [],
      edges: [],
    };
  else
    data = {
      ...data,
      courses,
      entries,
      programs: [program],
      rules: {},
      available: true,
    };
  return new Response(JSON.stringify(data), {
    status: 200,
    headers: { "Content-Type": "application/json" },
  });
};
class Boundary extends React.Component {
  state = { error: null };
  static getDerivedStateFromError(error) {
    return { error };
  }
  render() {
    return this.state.error ? (
      <main style={{ padding: 40 }}>
        This page preview needs an additional sample-data adapter:{" "}
        {this.state.error.message}
      </main>
    ) : (
      this.props.children
    );
  }
}
pages["curriculum-review"] = {
  css: "",
  Component: () => (
    <main className="preview-index">
      <h1>{major}: curriculum data review</h1>
      <p>
        Source edition: {snapshots[school].edition}. {courses.length} course records. Prerequisite and degree-policy approval remains with the advisor.
      </p>
      <a href={snapshots[school].source} target="_blank" rel="noreferrer">
        Official program source
      </a>
      {snapshots[school].reviewNotes.map((t) => (
        <p key={t}>{t}</p>
      ))}
      <h2>Unresolved source records ({sourceCurriculum.unresolvedCourses.length})</h2>
      {sourceCurriculum.unresolvedCourses.map(c => <p key={c.courseCode}>{c.courseCode}: {c.reason}</p>)}
      <table>
        <thead>
          <tr>
            <th>Course</th>
            <th>Title</th>
            <th>Credits</th>
          </tr>
        </thead>
        <tbody>
          {snapshots[school].courses.map((c) => (
            <tr key={c.courseCode}>
              <td>{c.courseCode}</td>
              <td>{c.title}</td>
              <td>{c.credits}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </main>
  ),
};
function Preview() {
  const page = pages[route];
  return (
    <>
      <style>{`body{margin:0}.preview-bar{font:14px Arial,sans-serif;padding:12px 20px;background:#f5f8fa;border-bottom:1px solid #dbe2ea;display:flex;gap:16px;align-items:center;flex-wrap:wrap}.preview-bar a{color:#253651}.preview-index{max-width:1000px;margin:50px auto;font:16px Arial;padding:20px}.preview-index a{display:block;padding:18px;border:1px solid #dbe2ea;border-radius:12px;margin:12px 0;color:#1c2230}.preview-index h1{font-size:32px}`}</style>
      <aside className="preview-bar">
        <a href={`/partner-page-previews.html?role=${role}&school=${school}`}>
          All {role} pages
        </a>
        <strong>{route === "login" ? "UB login preview" : route === "school-login" ? "Partner-school login preview" : schoolName}</strong>
        <span>Design preview · no real sign-in or live saves</span>
        <a
          href={`/partner-page-previews.html?role=${role === "student" ? "advisor" : "student"}&school=${school}`}
        >
          Switch to {role === "student" ? "advisor" : "student"}
        </a>
        <select
          hidden={["login", "school-login", "school-register", "school-advisor-register"].includes(route)}
          aria-label="Preview school (design control only)"
          value={school}
          onChange={(e) =>
            (location.href = `http://127.0.0.1:${{ "buffalo-state": 5237, "stony-brook": 5238, binghamton: 5239 }[e.target.value]}/partner-page-previews.html?role=${role}&school=${e.target.value}${route ? "&page=" + route : ""}`)
          }
        >
          {Object.entries(schools).map(([k, v]) => (
            <option key={k} value={k}>
              {v[0]}
            </option>
          ))}
        </select>
      </aside>
      {!route ? (
        <main className="preview-index">
          <h1>{role === "student" ? "Student" : "Advisor"} page previews</h1>
          <p>
            Each page uses the current UB React layout. The planned live version uses the existing database and limits records to the signed-in account’s school. Accounts and meetings are samples. Course lists use the cited school catalogs; degree rule
            modeling remains incomplete. Semester placements in this preview are
            illustrative, not official. Saving does not update Aptitude.
          </p>
          {routes.map((r) => (
            <a key={r} href={url(r)}>
              {labels[r]}
            </a>
          ))}
        </main>
      ) : page ? (
        <Boundary key={route}>
          <style>{page.css}</style>
          <page.Component />
        </Boundary>
      ) : (
        <p>Page unavailable.</p>
      )}
    </>
  );
}
createRoot(document.getElementById("root")).render(<Preview />);
document.addEventListener("click", (e) => {
  const a = e.target.closest("a");
  if (a?.getAttribute("href")?.startsWith("#/")) {
    const target = a.getAttribute("href").slice(2).split("?")[0];
    if (pages[target]) {
      e.preventDefault();
      location.href = url(target);
    }
  }
});

window.addEventListener("hashchange", () => {
  const next = location.hash.replace(/^#\//, "").split("?")[0];
  if (next !== route && pages[next]) location.href = url(next);
});
