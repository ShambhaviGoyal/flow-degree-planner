import React, { useEffect, useState } from "react";
import StudentHeader from "../../components/StudentHeader.jsx";
import { requestApi } from "../../lib/api.js";
export default function StudentDashboard() {
  const [student, setStudent] = useState(null);
  const [error, setError] = useState("");
  useEffect(() => {
    const controller = new AbortController();
    requestApi("controllers/student-dashboard/student-home.php", {
      signal: controller.signal,
    })
      .then(setStudent)
      .catch((error) => {
        if (error.name !== "AbortError") setError(error.message);
      });
    return () => controller.abort();
  }, []);
  return (
    <>
      <StudentHeader active="dashboard" />

      <main id="main-content" tabIndex={-1} className="dashboard">
        <section className="welcome" aria-labelledby="welcome-heading">
          <h1 id="welcome-heading">
            {student ? (
              <>
                Welcome back
                <span id="student-name">{`, ${student.studentName}`}</span>
              </>
            ) : (
              "Student Dashboard"
            )}
          </h1>
          {student && (
            <p>
              Manage your degree program, manage your courses or schedule an
              advisor meeting.
            </p>
          )}
        </section>
        <div className="dashboard-grid">
          <section className="degree-section" aria-labelledby="degree-heading">
            <div className="section-heading">
              <h2 id="degree-heading">Your Degree</h2>
              {student && (
                <span className="program-count">
                  Showing {student.degree ? "1 program" : "0 programs"}
                </span>
              )}
            </div>

            {error ? (
              <article className="card degree-card">
                <p role="alert">
                  {error} <a href="#/login">Log in</a>
                </p>
              </article>
            ) : !student ? (
              <article className="card degree-card">
                <p role="status">Loading your dashboard…</p>
              </article>
            ) : student.degree ? (
              <article
                className="card degree-card"
                aria-labelledby="program-name"
              >
                <div className="degree-heading">
                  <div>
                    <h3 id="program-name">{student.degree.programName}</h3>
                    {student.degree.department && (
                      <p id="department" className="department">
                        {student.degree.department}
                      </p>
                    )}
                  </div>
                  <span id="degree-status" className="status-badge">
                    {student.degree.status}
                  </span>
                </div>

                <dl className="degree-facts">
                  <div>
                    <dt>Catalog Year</dt>
                    <dd id="catalog-year">
                      {student.degree.catalogYear ?? "Not available"}
                    </dd>
                  </div>
                </dl>
                <button
                  className="flowsheet-button"
                  type="button"
                  onClick={() => {
                    window.location.hash = "/flowsheet";
                  }}
                >
                  View Your Flowsheet
                </button>
              </article>
            ) : (
              <article className="card degree-card">
                <p>No active major is currently available.</p>
              </article>
            )}
          </section>

          <section
            className="management-section"
            aria-labelledby="management-heading"
          >
            <div className="section-heading">
              <h2 id="management-heading">Quick Management</h2>
            </div>
            <div className="management-cards">
              <article className="card management-card">
                <div className="management-title">
                  <span className="card-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                      <rect x="5" y="3" width="14" height="18" rx="2" />
                      <path d="M5 16h14" />
                    </svg>
                  </span>
                  <h3>Manage Courses</h3>
                </div>
                <p>
                  View, add, edit, or delete university courses. Keep the
                  catalog synchronized with degree requirements.
                </p>
                <button
                  className="text-action"
                  type="button"
                  onClick={() => {
                    window.location.hash = "/student-courses";
                  }}
                >
                  <span>Open Course Catalog</span>
                  <span aria-hidden="true">→</span>
                </button>
              </article>

              <article className="card management-card">
                <div className="management-title">
                  <span className="card-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                      <rect x="4" y="5" width="16" height="16" rx="2" />
                      <path d="M8 3v5m8-5v5M4 11h16" />
                    </svg>
                  </span>
                  <h3>Advisor Meetings</h3>
                </div>
                <p>Schedule a meeting with your advisor</p>
                <button
                  className="text-action"
                  type="button"
                  onClick={() => {
                    window.location.hash = "/student-appointments";
                  }}
                >
                  <span>Schedule Now</span>
                  <span aria-hidden="true">→</span>
                </button>
              </article>

              <article className="card management-card">
                <div className="management-title">
                  <h3>GPA Calculator</h3>
                </div>
                <p>See how possible grades could affect your GPA.</p>
                <a className="text-action" href="#/gpa-calculator">
                  <span>Open GPA Calculator</span>
                  <span aria-hidden="true">→</span>
                </a>
              </article>

              <article className="card management-card">
                <div className="management-title">
                  <span className="card-icon" aria-hidden="true">
                    ◎
                  </span>
                  <h3>Interest Groups</h3>
                </div>
                <p>Find students who share your interests, or start a group.</p>
                <a className="text-action" href="#/interest-groups">
                  <span>Explore Interest Groups</span>
                  <span aria-hidden="true">→</span>
                </a>
              </article>

              <article className="card management-card">
                <div className="management-title">
                  <span className="card-icon">
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                      <rect x="5" y="3" width="14" height="18" rx="2" />
                      <path d="m9 10 2 2 4-4M9 16h6" />
                    </svg>
                  </span>
                  <h3>My Planner</h3>
                </div>
                <p>
                  Keep a to-do list for the semester, including tasks your
                  advisor assigns you.
                </p>
                <a className="text-action" href="#/planner">
                  <span>Open Planner</span>
                  <span aria-hidden="true">→</span>
                </a>
              </article>

            </div>
          </section>
        </div>
      </main>
    </>
  );
}
