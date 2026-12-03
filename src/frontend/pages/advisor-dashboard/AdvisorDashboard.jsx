import React, { useEffect, useState } from "react";
import AdvisorHeader from "../../components/AdvisorHeader.jsx";
import { requestApi } from "../../lib/api.js";
import AdvisorStudentManagement from "../../components/AdvisorStudentManagement.jsx";

const programsPerPage = 5;
const advisorEndpoint = "controllers/advisor-dashboard/advisor-home.php";
const programsEndpoint = "controllers/degree-program-editor/programs.php";
const dateFormatter = new Intl.DateTimeFormat(undefined, {
  weekday: "short",
  month: "short",
  day: "numeric",
  year: "numeric",
});
const timeFormatter = new Intl.DateTimeFormat(undefined, {
  hour: "numeric",
  minute: "2-digit",
  timeZoneName: "short",
});

function AppointmentCard({ appointment }) {
  const start = new Date(appointment.startsAt);
  const end = new Date(appointment.endsAt);
  const startDate = dateFormatter.format(start);
  const endDate = dateFormatter.format(end);
  const location = appointment.location?.trim();

  return (
    <article className="advisor-dashboard-card advisor-dashboard-appointment-card">
      <h3>{appointment.student.displayName}</h3>
      <p className="advisor-dashboard-appointment-date">
        <time dateTime={appointment.startsAt}>{startDate}</time>
      </p>
      <p>
        <time dateTime={appointment.startsAt}>
          {timeFormatter.format(start)}
        </time>
        {" – "}
        <time dateTime={appointment.endsAt}>
          {endDate !== startDate ? `${endDate}, ` : ""}
          {timeFormatter.format(end)}
        </time>
      </p>
      {location ? (
        <p className="advisor-dashboard-appointment-location">
          Location: {location}
        </p>
      ) : (
        <p className="advisor-dashboard-appointment-location">
          Location not provided
        </p>
      )}
    </article>
  );
}

function ManagementIcon({ kind }) {
  return (
    <span className="advisor-dashboard-card-icon" aria-hidden="true">
      {kind === "courses" ? (
        <svg viewBox="0 0 24 24">
          <rect x="5" y="3" width="14" height="18" rx="2" />
          <path d="M5 16h14" />
        </svg>
      ) : (
        <svg viewBox="0 0 24 24">
          <rect x="4" y="5" width="16" height="16" rx="2" />
          <path d="M8 3v5m8-5v5M4 11h16" />
        </svg>
      )}
    </span>
  );
}

export default function AdvisorDashboard() {
  const [advisorData, setAdvisorData] = useState(null);
  const [advisorLoading, setAdvisorLoading] = useState(true);
  const [advisorError, setAdvisorError] = useState(null);
  const [programs, setPrograms] = useState([]);
  const [programPage, setProgramPage] = useState(1);
  const [programsLoading, setProgramsLoading] = useState(true);
  const [programsError, setProgramsError] = useState(null);

  useEffect(() => {
    const controller = new AbortController();
    requestApi(advisorEndpoint, { signal: controller.signal })
      .then(setAdvisorData)
      .catch((error) => {
        if (error.name !== "AbortError") setAdvisorError(error);
      })
      .finally(() => {
        if (!controller.signal.aborted) setAdvisorLoading(false);
      });
    requestApi(programsEndpoint, { signal: controller.signal })
      .then((data) => setPrograms(data.programs || []))
      .catch((error) => {
        if (error.name !== "AbortError") setProgramsError(error);
      })
      .finally(() => {
        if (!controller.signal.aborted) setProgramsLoading(false);
      });
    return () => controller.abort();
  }, []);

  const authorizationError =
    advisorError?.status === 401 || advisorError?.status === 403;
  const advisorName = advisorData?.advisor.displayName;
  const appointments = advisorData?.upcomingAppointments || [];
  const programPageCount = Math.max(
    1,
    Math.ceil(programs.length / programsPerPage),
  );
  const currentProgramPage = Math.min(programPage, programPageCount);
  const pageStart = (currentProgramPage - 1) * programsPerPage;
  const pageEnd = Math.min(pageStart + programsPerPage, programs.length);
  const visiblePrograms = programs.slice(pageStart, pageEnd);

  return (
    <>
      <AdvisorHeader active="#/advisor-dashboard" displayName={advisorName} />
      <main id="main-content" className="advisor-dashboard" tabIndex={-1}>
        {authorizationError ? (
          <section
            className="advisor-dashboard-card advisor-dashboard-access"
            role="alert"
          >
            <h1>Advisor dashboard</h1>
            <p>
              {advisorError.status === 401
                ? "Your session has expired. Log in to view your advisor dashboard."
                : "Advisor access is required to view this dashboard."}
            </p>
            <a href="#/login">Go to login</a>
          </section>
        ) : (
          <>
            <section
              className="advisor-dashboard-welcome"
              aria-labelledby="advisor-welcome-heading"
            >
              <div>
                <h1 id="advisor-welcome-heading">
                  {advisorName
                    ? `Welcome back, ${advisorName}`
                    : "Advisor dashboard"}
                </h1>
                <p>
                  Manage degree programs, courses, and student advising sessions
                  from your central dashboard.
                </p>
                {advisorLoading && (
                  <p className="advisor-dashboard-notice" role="status">
                    Loading your advisor dashboard…
                  </p>
                )}
                {advisorError && (
                  <p className="advisor-dashboard-notice" role="alert">
                    We couldn't load your advisor information and appointments
                    right now.
                  </p>
                )}
              </div>
              <a
                className="advisor-dashboard-create"
                href="#/create-degree-program"
              >
                <span aria-hidden="true">＋</span> Create Degree Program
              </a>
            </section>

            <AdvisorStudentManagement />

            <div className="advisor-dashboard-grid">
              <section
                className="advisor-dashboard-programs"
                aria-labelledby="advisor-programs-heading"
              >
                <div className="advisor-dashboard-section-heading">
                  <h2 id="advisor-programs-heading">Active Degree Programs</h2>
                  {!programsLoading && !programsError && (
                    <span className="advisor-dashboard-count">
                      Showing{" "}
                      {programs.length
                        ? `${pageStart + 1}–${pageEnd} of ${programs.length}`
                        : 0}{" "}
                      {programs.length === 1 ? "program" : "programs"}
                    </span>
                  )}
                </div>
                <div className="advisor-dashboard-card-list">
                  {programsLoading ? (
                    <div
                      className="advisor-dashboard-card advisor-dashboard-message"
                      role="status"
                    >
                      Loading degree programs…
                    </div>
                  ) : programsError ? (
                    <div
                      className="advisor-dashboard-card advisor-dashboard-message"
                      role="alert"
                    >
                      <p>Degree programs could not be loaded right now.</p>
                      {programsError.status === 401 && (
                        <a href="#/login">Go to login</a>
                      )}
                    </div>
                  ) : programs.length ? (
                    visiblePrograms.map((program) => (
                      <article
                        className="advisor-dashboard-card advisor-dashboard-program-card"
                        key={program.id}
                      >
                        <h3>{program.name}</h3>
                        <p className="advisor-dashboard-program-type">
                          {program.degreeType}
                        </p>
                        <dl>
                          <div>
                            <dt>Catalog year</dt>
                            <dd>{program.year}</dd>
                          </div>
                        </dl>
                        <a
                          className="advisor-dashboard-edit"
                          href={`#/edit-degree-program?id=${encodeURIComponent(program.id)}`}
                        >
                          Edit Program
                        </a>
                      </article>
                    ))
                  ) : (
                    <div className="advisor-dashboard-card advisor-dashboard-message">
                      <p>No degree programs available.</p>
                      <p>Create a degree program to get started.</p>
                    </div>
                  )}
                </div>
                {!programsLoading && !programsError && programs.length > 0 && (
                  <nav
                    className="advisor-dashboard-pagination"
                    aria-label="Degree Programs pagination"
                  >
                    <button
                      type="button"
                      disabled={currentProgramPage === 1}
                      onClick={() =>
                        setProgramPage((page) => Math.max(1, page - 1))
                      }
                    >
                      Previous
                    </button>
                    <span aria-live="polite">
                      Page {currentProgramPage} of {programPageCount}
                    </span>
                    <button
                      type="button"
                      disabled={currentProgramPage === programPageCount}
                      onClick={() =>
                        setProgramPage((page) =>
                          Math.min(programPageCount, page + 1),
                        )
                      }
                    >
                      Next
                    </button>
                  </nav>
                )}
              </section>

              <div className="advisor-dashboard-right-column">
                <section aria-labelledby="advisor-appointments-heading">
                  <div className="advisor-dashboard-section-heading">
                    <h2 id="advisor-appointments-heading">
                      Upcoming Appointments
                    </h2>
                  </div>
                  <div className="advisor-dashboard-card-list">
                    {advisorLoading ? (
                      <div
                        className="advisor-dashboard-card advisor-dashboard-message"
                        role="status"
                      >
                        Loading appointments…
                      </div>
                    ) : advisorError ? (
                      <div
                        className="advisor-dashboard-card advisor-dashboard-message"
                        role="alert"
                      >
                        Upcoming appointments could not be loaded right now.
                      </div>
                    ) : appointments.length ? (
                      appointments.map((appointment) => (
                        <AppointmentCard
                          appointment={appointment}
                          key={appointment.id}
                        />
                      ))
                    ) : (
                      <div className="advisor-dashboard-card advisor-dashboard-message">
                        No upcoming appointments.
                      </div>
                    )}
                  </div>
                </section>

                <section aria-labelledby="advisor-management-heading">
                  <div className="advisor-dashboard-section-heading">
                    <h2 id="advisor-management-heading">Quick Management</h2>
                  </div>
                  <div className="advisor-dashboard-card-list">
                    <article className="advisor-dashboard-card advisor-dashboard-management-card">
                      <div className="advisor-dashboard-management-title">
                        <ManagementIcon kind="courses" />
                        <h3>Manage Courses</h3>
                      </div>
                      <p>
                        View, add, edit, or delete university courses. Keep the
                        catalog synchronized with degree requirements.
                      </p>
                      <a
                        className="advisor-dashboard-text-link"
                        href="#/courses"
                      >
                        Open Course Catalog <span aria-hidden="true">→</span>
                      </a>
                    </article>
                    <article className="advisor-dashboard-card advisor-dashboard-management-card">
                      <div className="advisor-dashboard-management-title">
                        <ManagementIcon kind="meetings" />
                        <h3>Advisor Meetings</h3>
                      </div>
                      <p>
                        Manage your advising availability, review requests, and
                        look up notes from scheduled student sessions.
                      </p>
                      <a
                        className="advisor-dashboard-text-link"
                        href="#/advisor-profile"
                      >
                        View Schedule <span aria-hidden="true">→</span>
                      </a>
                    </article>
                    <article className="advisor-dashboard-card advisor-dashboard-management-card">
                      <div className="advisor-dashboard-management-title">
                        <ManagementIcon kind="meetings" />
                        <h3>Student Tasks</h3>
                      </div>
                      <p>
                        Assign to-do items to the students you advise and see
                        which ones are finished.
                      </p>
                      <a
                        className="advisor-dashboard-text-link"
                        href="#/planner"
                      >
                        Assign Tasks <span aria-hidden="true">→</span>
                      </a>
                    </article>
                  </div>
                </section>
              </div>
            </div>
          </>
        )}
      </main>
    </>
  );
}
