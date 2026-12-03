import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import PreviousSchoolWorkspace from "./PreviousSchoolWorkspace.jsx";
import React, { useEffect, useState } from "react";
import AppNavbar from "../../components/AppNavbar.jsx";
import logo from "../../../assets/images/flow-logo.png";
import { requestApi } from "../../lib/api.js";
import PartnerAdvisorPages from "./PartnerAdvisorPages.jsx";
import PartnerCoursePages, { load, editCourse } from "./PartnerCoursePages.jsx";
import PartnerPlanning from "./PartnerPlanning.jsx";
import PartnerAudit from "./PartnerAudit.jsx";
import PartnerAdvising from "./PartnerAdvising.jsx";

import "../degree-programs/degree-programs.css";
import "./partner-workspace.css";

const sessionPath = "controllers/partner-auth/session.php";
const workspacePath = "controllers/partner-curriculum/workspace.php";
const schoolNames = {
  "buffalo-state": "Buffalo State University",
  "stony-brook": "Stony Brook University",
  binghamton: "Binghamton University",
};

function CourseDraft({ draft, onSave, pending }) {
  const [title, setTitle] = useState(draft.title ?? "");
  const [credits, setCredits] = useState(draft.credits ?? "");
  const [year, setYear] = useState(draft.suggested_year ?? "");
  const [semester, setSemester] = useState(draft.suggested_semester ?? "");
  const [note, setNote] = useState(draft.note ?? "");
  const [sourceUrl, setSourceUrl] = useState(draft.source_url ?? "");
  const [confirmed, setConfirmed] = useState(false);

  return (
    <form
      className="partner-form"
      onSubmit={(event) => {
        event.preventDefault();
        const publish = event.nativeEvent.submitter?.value === "publish";
        onSave({
          action: publish ? "publish-course" : "save-draft",
          ...(publish && { sourceUrl, confirmed }),
          courseCode: draft.course_code,
          revision: Number(draft.revision),
          title: title.trim() || null,
          credits: credits === "" ? null : Number(credits),
          suggestedYear: year === "" ? null : Number(year),
          suggestedSemester: semester || null,
          note,
        });
      }}
    >
      <h2>{draft.course_code}</h2>
      <p>
        {draft.verification_status === "reviewed"
          ? "Reviewed"
          : "Not fully verified"}{" "}
        · Draft edits do not affect the published catalog.
      </p>
      <label>
        Course title{" "}
        <ValidatedInput
          value={title}
          maxLength={255}
          onChange={(e) => setTitle(e.target.value)}
        />
      </label>
      <label>
        Credits{" "}
        <ValidatedInput
          type="number"
          min="0"
          max="999.99"
          step="0.01"
          value={credits}
          onChange={(e) => setCredits(e.target.value)}
        />
      </label>
      <label>
        Suggested year{" "}
        <select value={year} onChange={(e) => setYear(e.target.value)}>
          <option value="">Unplaced</option>
          {[1, 2, 3, 4].map((n) => (
            <option key={n} value={n}>
              Year {n}
            </option>
          ))}
        </select>
      </label>
      <label>
        Suggested semester{" "}
        <select value={semester} onChange={(e) => setSemester(e.target.value)}>
          <option value="">Unplaced</option>
          <option>Fall</option>
          <option>Spring</option>
        </select>
      </label>
      <label>
        Review notes{" "}
        <ValidatedTextarea
          value={note}
          maxLength={1000}
          onChange={(e) => setNote(e.target.value)}
        />
      </label>
      <button
        className="degree-primary"
        disabled={pending}
        type="submit"
        value="draft"
      >
        Save course draft
      </button>
      <label>
        Official course source{" "}
        <ValidatedInput
          type="url"
          maxLength={1000}
          value={sourceUrl}
          onChange={(e) => {
            setSourceUrl(e.target.value);
            setConfirmed(false);
          }}
        />
      </label>
      <label>
        <span>
          <ValidatedInput
            type="checkbox"
            checked={confirmed}
            onChange={(e) => setConfirmed(e.target.checked)}
          />{" "}
          I checked the title and credits against the school’s 2026–27 catalog.
        </span>
      </label>
      <button
        className="degree-secondary"
        disabled={
          pending ||
          !confirmed ||
          !title.trim() ||
          credits === "" ||
          !sourceUrl.trim()
        }
        type="submit"
        value="publish"
      >
        Publish reviewed course
      </button>
    </form>
  );
}

export default function PartnerWorkspace() {
  const [session, setSession] = useState(null);
  const [data, setData] = useState(null);
  const section = new URLSearchParams(window.location.hash.split("?")[1]).get(
    "section",
  );
  const tabs = [
    "Profile",
    "Courses",
    "Degree Plan",
    "Flowsheet",
    "Degree audit",
    "Advising",
  ];
  if (session?.account.role === "advisor") {
    tabs[tabs.indexOf("Degree Plan")] = "Degree Programs";
    tabs.push("Course review");
  }
  const tab = tabs.includes(section) ? section : "Profile";
  useEffect(() => {
    setError("");
    setNotice("");
  }, [tab]);
  const [selection, setSelection] = useState("");
  const [moveCourse, setMoveCourse] = useState("");
  const [moveYear, setMoveYear] = useState("1");
  const [moveSemester, setMoveSemester] = useState("Fall");
  const [notice, setNotice] = useState("");
  const [error, setError] = useState("");
  const [pending, setPending] = useState(false);
  useEffect(() => {
    const controller = new AbortController();
    async function load() {
      try {
        const identity = await requestApi(sessionPath, {
          signal: controller.signal,
        });
        const { workspace } = await requestApi(workspacePath, {
          signal: controller.signal,
        });
        if (!controller.signal.aborted) {
          setSession(identity);
          setData(workspace);
        }
      } catch (e) {
        if (e.name !== "AbortError") setError(e.message);
      }
    }
    load();
    return () => controller.abort();
  }, []);
  async function save(json) {
    setPending(true);
    setNotice("");
    setError("");
    try {
      const result = await requestApi(workspacePath, {
        method: "POST",
        headers: { "X-CSRF-Token": session.csrfToken },
        json,
      });
      if (result.plan) {
        setData((previous) => ({ ...previous, plan: result.plan }));
        setNotice("Semester placement saved.");
      } else {
        setNotice(result.message);
        setData((await requestApi(workspacePath)).workspace);
      }
    } catch (e) {
      setError(e.message);
    } finally {
      setPending(false);
    }
  }
  async function logout() {
    try {
      await requestApi(sessionPath, {
        method: "POST",
        headers: { "X-CSRF-Token": session.csrfToken },
      });
      window.location.hash = "/school-login";
    } catch (e) {
      setError(e.message);
    }
  }
  if (!session || !data)
    return (
      <main className="partner-workspace">
        {error ? (
          <>
            <p role="alert">{error}</p>
            <a href="#/school-login">Back to school login</a>
          </>
        ) : (
          <p role="status">Loading your school workspace…</p>
        )}
      </main>
    );
  if (session.runtimeReady)
    return (
      <PreviousSchoolWorkspace session={session} data={data} logout={logout} />
    );
  const { account } = session;
  const school = schoolNames[account.school];
  const profile = account.profile ?? {};
  const courses = data.courses.map((course, index) => ({
    id: index + 1,
    courseCode: course.course_code,
    title: course.title,
    credits: Number(course.credits),
  }));
  const plan = data.plan ?? { moves: [], revision: 0 };
  const layout = new Map(
    data.placements.map((item) => [
      item.course_code,
      {
        yearNumber: Number(item.year_number),
        semester: item.semester,
      },
    ]),
  );
  for (const move of plan.moves) layout.set(move.courseCode, move);
  const planning = ["Degree Plan", "Flowsheet"].includes(tab);
  const workspaceLink = (label) =>
    window.location.hash.split("?")[0] +
    "?section=" +
    encodeURIComponent(label);
  const draft = data.drafts?.find((item) => item.course_code === selection);
  const header = (
    <AppNavbar
      role={account.role}
      displayName={profile.preferredName || profile.firstName || school}
      active={workspaceLink(tab)}
      workspace={{
        home: workspaceLink("Profile"),
        label: "School navigation",
        logo,
        logout,
        links: tabs.map((label) => ({ label, href: workspaceLink(label) })),
      }}
    />
  );
  if (
    account.role === "advisor" &&
    ["Courses", "Degree Programs"].includes(tab)
  ) {
    return (
      <PartnerAdvisorPages
        view={tab}
        header={header}
        load={load}
        editCourse={editCourse}
        data={data}
        workspaceLink={workspaceLink}
      />
    );
  }
  if (
    tab === "Courses" ||
    (tab === "Degree Plan" && account.role === "student")
  ) {
    return (
      <PartnerCoursePages
        schoolKey={account.school}
        view={tab}
        header={header}
        role={account.role}
        workspaceLink={workspaceLink}
        groups={data.audit ?? data.program?.definition?.auditGroups ?? []}
      />
    );
  }
  return (
    <>
      {header}
      <main
        className={planning ? undefined : "partner-workspace"}
        id="main-content"
        tabIndex={-1}
      >
        {!planning && <h1>{school}</h1>}
        <section className={planning ? undefined : "partner-workspace-card"}>
          {error && <p role="alert">{error}</p>}
          {notice && <p role="status">{notice}</p>}
          {tab === "Degree audit" && (
            <PartnerAudit
              data={data}
              role={account.role}
              save={save}
              pending={pending}
            />
          )}
          {tab === "Advising" && (
            <PartnerAdvising
              role={account.role}
              csrfToken={session.csrfToken}
            />
          )}

          {tab === "Profile" && (
            <>
              <h2>
                {account.role === "advisor" ? "Advisor" : "Student"} profile
              </h2>
              <p>
                {[profile.preferredName || profile.firstName, profile.lastName]
                  .filter(Boolean)
                  .join(" ")}
              </p>
              <p>School: {school}</p>
              <p>School email: {account.email}</p>
              {account.role === "student" && (
                <>
                  <p>Class year: {profile.classYear}</p>
                  <p>
                    Expected graduation: {profile.graduationSeason}{" "}
                    {profile.graduationYear}
                  </p>
                  {profile.summary && <p>{profile.summary}</p>}
                  {profile.interests?.length > 0 && (
                    <p>Interests: {profile.interests.join(", ")}</p>
                  )}
                  {profile.careerGoals && (
                    <p>Career goals: {profile.careerGoals}</p>
                  )}
                </>
              )}
              {account.role === "advisor" && profile.department && (
                <p>Department: {profile.department}</p>
              )}
            </>
          )}
          {planning && (
            <PartnerPlanning
              view={tab}
              school={school}
              program={data.program}
              courses={courses}
              layout={layout}
              completed={data.completed ?? []}
              audit={data.audit ?? data.program?.definition?.auditGroups ?? []}
              browseHref={workspaceLink("Courses")}
            >
              {data.program &&
                account.role === "student" &&
                courses.length > 0 && (
                  <form
                    className="partner-form"
                    onSubmit={(event) => {
                      event.preventDefault();
                      if (!moveCourse || pending) return;
                      save({
                        action: "save-plan",
                        revision: plan.revision,
                        moves: [
                          ...plan.moves.filter(
                            (move) => move.courseCode !== moveCourse,
                          ),
                          {
                            courseCode: moveCourse,
                            yearNumber: Number(moveYear),
                            semester: moveSemester,
                          },
                        ],
                      });
                    }}
                  >
                    <h3>Move a course</h3>
                    <label>
                      Course{" "}
                      <select
                        required
                        value={moveCourse}
                        onChange={(e) => setMoveCourse(e.target.value)}
                      >
                        <option value="">Choose a course</option>
                        {courses.map((course) => (
                          <option key={course.id} value={course.courseCode}>
                            {course.courseCode} · {course.title}
                          </option>
                        ))}
                      </select>
                    </label>
                    <label>
                      Year{" "}
                      <select
                        value={moveYear}
                        onChange={(e) => setMoveYear(e.target.value)}
                      >
                        {[1, 2, 3, 4].map((year) => (
                          <option key={year} value={year}>
                            Year {year}
                          </option>
                        ))}
                      </select>
                    </label>
                    <label>
                      Semester{" "}
                      <select
                        value={moveSemester}
                        onChange={(e) => setMoveSemester(e.target.value)}
                      >
                        <option>Fall</option>
                        <option>Spring</option>
                      </select>
                    </label>
                    <button className="degree-primary" disabled={pending}>
                      Save semester placement
                    </button>
                  </form>
                )}
            </PartnerPlanning>
          )}
          {tab === "Course review" && (
            <>
              <label>
                Course draft{" "}
                <select
                  value={selection}
                  onChange={(e) => setSelection(e.target.value)}
                >
                  <option value="">Choose a draft</option>
                  {data.drafts?.map((item) => (
                    <option key={item.course_code}>{item.course_code}</option>
                  ))}
                </select>
              </label>
              {draft && (
                <CourseDraft
                  key={draft.course_code + ":" + draft.revision}
                  draft={draft}
                  pending={pending}
                  onSave={save}
                />
              )}
            </>
          )}
        </section>
      </main>
    </>
  );
}
