import React, { useEffect, useState } from "react";
import { requestApi } from "../lib/api.js";

const endpoint = "controllers/advisor-relationships/advisor.php";

export default function AdvisorStudentManagement() {
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [actionId, setActionId] = useState(null);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  async function refresh(signal) {
    const result = await requestApi(endpoint, { signal });
    setData(result);
    return result;
  }

  useEffect(() => {
    const controller = new AbortController();
    refresh(controller.signal)
      .catch((err) => {
        if (err.name !== "AbortError") setError(err.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, []);

  async function decide(requestId, action) {
    if (!data?.csrfToken || actionId !== null) return;
    setActionId(requestId);
    setError("");
    setNotice("");
    try {
      const result = await requestApi(endpoint, {
        method: "POST",
        headers: { "X-CSRF-Token": data.csrfToken },
        json: { requestId, action },
      });
      setNotice(result.message);
      await refresh();
    } catch (err) {
      setError(err.message || "Unable to update the advisor request.");
    } finally {
      setActionId(null);
    }
  }

  return (
    <section className="advisor-student-management" aria-labelledby="advisor-student-management-heading">
      <div className="advisor-dashboard-section-heading advisor-student-management-heading">
        <div>
          <h2 id="advisor-student-management-heading">Student Advising</h2>
          <p>Review new advisor requests and open flowsheets for students you currently advise.</p>
        </div>
      </div>

      <nav className="advisor-student-advising-links" aria-label="Student advising shortcuts">
        <a className="advisor-dashboard-text-link" href="#/advisor-profile">
          View Schedule
        </a>
        <a className="advisor-dashboard-text-link" href="#/advisor-meeting-summary">
          Meeting Notes &amp; Summaries
        </a>
      </nav>

      {loading ? (
        <div className="advisor-dashboard-card advisor-dashboard-message" role="status">Loading student advising requests…</div>
      ) : error && !data ? (
        <div className="advisor-dashboard-card advisor-dashboard-message" role="alert">{error}</div>
      ) : (
        <div className="advisor-student-management-grid">
          <section aria-labelledby="advisor-pending-students-heading">
            <div className="advisor-student-column-heading">
              <h3 id="advisor-pending-students-heading">Pending Student Requests</h3>
              <span>{data?.pendingRequests?.length || 0}</span>
            </div>
            <div className="advisor-dashboard-card-list">
              {data?.pendingRequests?.length ? data.pendingRequests.map((request) => (
                <article className="advisor-dashboard-card advisor-student-request-card" key={request.id}>
                  <div>
                    <h4>{request.studentName}</h4>
                    <p>{request.programName || "Program not provided"}</p>
                    <small>Requested {request.requestedAt}</small>
                  </div>
                  <div className="advisor-student-request-actions">
                    <button type="button" className="accept" disabled={actionId !== null} onClick={() => decide(request.id, "accept")}> {actionId === request.id ? "Updating…" : "Accept"} </button>
                    <button type="button" className="decline" disabled={actionId !== null} onClick={() => decide(request.id, "decline")}>Decline</button>
                  </div>
                </article>
              )) : (
                <div className="advisor-dashboard-card advisor-dashboard-message">No pending student requests.</div>
              )}
            </div>
          </section>

          <section aria-labelledby="advisor-current-students-heading">
            <div className="advisor-student-column-heading">
              <h3 id="advisor-current-students-heading">Current Students</h3>
              <span>{data?.currentStudents?.length || 0}</span>
            </div>
            <div className="advisor-dashboard-card-list">
              {data?.currentStudents?.length ? data.currentStudents.map((student) => (
                <article className="advisor-dashboard-card advisor-current-student-card" key={student.id}>
                  <div>
                    <h4>{student.name}</h4>
                    <p>{student.programName || "Program not provided"}</p>
                    <small>{student.email}</small>
                  </div>
                  <a href={`#/advisor-student-flowsheet?studentId=${encodeURIComponent(student.id)}`}>View Flowsheet <span aria-hidden="true">→</span></a>
                </article>
              )) : (
                <div className="advisor-dashboard-card advisor-dashboard-message">No current students yet.</div>
              )}
            </div>
          </section>
        </div>
      )}
      {error && data && <p className="advisor-student-management-alert" role="alert">{error}</p>}
      {notice && <p className="advisor-student-management-notice" role="status">{notice}</p>}
    </section>
  );
}
