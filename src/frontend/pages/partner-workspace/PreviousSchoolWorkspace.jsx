import React, { useEffect, useState } from "react";
import { requestApi } from "../../lib/api.js";
import { enterSchoolRuntime } from "../../lib/schoolRuntime.js";
import logo from "../../../assets/images/flow-logo.png";
import AppNavbar from "../../components/AppNavbar.jsx";
import "../manage-courses/manage-courses.css";

// Old records stay readable; new edits belong to the shared school application.
export default function PreviousSchoolWorkspace({ session, data, logout }) {
  const [saved, setSaved] = useState(null);
  const [error, setError] = useState("");
  useEffect(() => {
    const controller = new AbortController();
    Promise.all([
      requestApi("controllers/partner-curriculum/course-planning.php", { signal: controller.signal }),
      requestApi("controllers/partner-curriculum/advising.php", { signal: controller.signal }),
    ]).then(([catalog, meetings]) => setSaved({ catalog, meetings }))
      .catch((e) => { if (e.name !== "AbortError") setError(e.message); });
    return () => controller.abort();
  }, []);
  const openCurrent = () => enterSchoolRuntime(session.account.school, session.csrfToken).catch((e) => setError(e.message));
  return <>
    <AppNavbar role={session.account.role} displayName={session.account.profile?.firstName}
      workspace={{ logo, home: "#/school-workspace", label: "Previous school workspace", logout, links: [] }} />
    <main className="manage-courses-page" id="main-content" tabIndex={-1}>
      <div className="courses-heading"><div><h1>Previous school workspace</h1>
        <p>Your previous records are preserved here for reference. Use your current school workspace for all changes.</p></div>
        <button className="courses-add-button" onClick={openCurrent}>Open current workspace</button></div>
      {error && <p className="course-form-error" role="alert">{error}</p>}
      <details className="courses-card"><summary>Previous degree and semester choices</summary>
        <h2>{data.program?.program_name || "No previous degree"}</h2>
        <ul>{(data.plan?.moves || []).map((m) => <li key={m.courseCode}>{m.courseCode}: Year {m.yearNumber}, {m.semester}</li>)}</ul>
        <p>Previous completed-course checkmarks: {(data.completed || []).join(", ") || "None"}.</p>
      </details>
      <details className="courses-card"><summary>Previous course catalog and personal plan</summary>
        {!saved ? <p>Loading previous courses…</p> : <ul>{saved.catalog.courses.map((c) => {
          const plan = saved.catalog.entries.find((e) => e.courseCode === c.courseCode);
          return <li key={c.courseCode}><strong>{c.courseCode}: {c.title}</strong> · {c.credits} credits
            {c.description && <p>{c.description}</p>}
            {c.isFavorite && <p>Saved as a favorite</p>}
            {plan && <p>{plan.term} {plan.year} · {plan.status}{plan.grade ? ` · ${plan.grade}` : ""}{plan.comments ? ` · ${plan.comments}` : ""}</p>}
          </li>;
        })}</ul>}
      </details>
      <details className="courses-card"><summary>Previous meeting history</summary>
        {!saved ? <p>Loading previous meetings…</p> : <ul>{saved.meetings.advising.meetings.map((m) => <li key={m.id}>
          {new Date(m.starts_at.replace(" ", "T") + "Z").toLocaleString("en-US", { timeZone: "America/New_York" })} ET · {m.status}{m.note ? ` · ${m.note}` : ""}
        </li>)}</ul>}
      </details>
    </main>
  </>;
}
