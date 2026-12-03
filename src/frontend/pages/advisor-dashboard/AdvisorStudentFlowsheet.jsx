import React, { useEffect, useState } from "react";
import AdvisorHeader from "../../components/AdvisorHeader.jsx";
import { requestApi } from "../../lib/api.js";

function statusLabel(status) {
  return ({
    completed: "Completed",
    "in-progress": "In progress",
    planned: "Planned",
    required: "Required",
    missing: "Missing",
    failed: "No credit earned",
  })[String(status || "").toLowerCase()] || "Requirement";
}

export default function AdvisorStudentFlowsheet() {
  const params = new URLSearchParams(window.location.hash.split("?")[1] || "");
  const studentId = params.get("studentId") || "";
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  useEffect(() => {
    const controller = new AbortController();
    if (!/^\d+$/.test(studentId)) {
      setError("Choose a student from Current Students to view a flowsheet.");
      setLoading(false);
      return () => controller.abort();
    }
    requestApi(`controllers/student-flowsheet/student-flowsheet.php?studentId=${encodeURIComponent(studentId)}`, {
      signal: controller.signal,
    })
      .then(setData)
      .catch((err) => {
        if (err.name !== "AbortError") setError(err.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [studentId]);

  const studentName = data?.student?.displayName || "Student";
  return (
    <>
      <AdvisorHeader active="#/advisor-dashboard" />
      <main id="main-content" className="advisor-readonly-flowsheet" tabIndex={-1}>
        <a className="advisor-flowsheet-back" href="#/advisor-dashboard">← Back to Advisor Dashboard</a>
        {loading ? (
          <section className="advisor-dashboard-card" role="status">Loading student flowsheet…</section>
        ) : error ? (
          <section className="advisor-dashboard-card advisor-dashboard-access" role="alert">
            <h1>Student flowsheet</h1>
            <p>{error}</p>
            <a href="#/advisor-dashboard">Return to Current Students</a>
          </section>
        ) : (
          <>
            <header className="advisor-flowsheet-heading">
              <div>
                <span>READ-ONLY ADVISING VIEW</span>
                <h1>{studentName}'s Flowsheet</h1>
                <p>
                  You can view this academic plan because {studentName} currently has you assigned as their advisor.
                </p>
              </div>
              <div className="advisor-flowsheet-program">
                <small>Program</small>
                <strong>{data?.program?.name || "No matching degree program"}</strong>
                {data?.program && <span>{data.program.degreeType} · Catalog {data.program.catalogYear}</span>}
              </div>
            </header>

            {data?.note && <p className="advisor-flowsheet-note">{data.note}</p>}
            <section className="advisor-flowsheet-grid" aria-label={`${studentName}'s degree plan`}>
              {(data?.terms || []).map((term) => (
                <article className="advisor-flowsheet-term" key={term.key}>
                  <div className="advisor-flowsheet-term-heading">
                    <h2>{term.label}</h2>
                    <span>{term.courses?.length || 0} item{term.courses?.length === 1 ? "" : "s"}</span>
                  </div>
                  {term.courses?.length ? (
                    <ul>
                      {term.courses.map((course, index) => (
                        <li key={`${term.key}-${course.id ?? index}`}>
                          <div>
                            <strong>{course.courseCode || course.title || "Degree requirement"}</strong>
                            {course.courseCode && <span>{course.title}</span>}
                            {course.comments && <small>Student note: {course.comments}</small>}
                          </div>
                          <div className="advisor-flowsheet-course-status">
                            <span className={`status-${String(course.status || "required").replaceAll("_", "-")}`}>{statusLabel(course.status)}</span>
                            {course.grade && <small>Grade {course.grade}</small>}
                          </div>
                        </li>
                      ))}
                    </ul>
                  ) : (
                    <p className="advisor-flowsheet-empty">No mapped courses in this section.</p>
                  )}
                </article>
              ))}
            </section>
          </>
        )}
      </main>
    </>
  );
}
