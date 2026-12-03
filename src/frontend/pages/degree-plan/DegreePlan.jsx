import React, { useEffect, useState } from "react";
import StudentHeader from "../../components/StudentHeader.jsx";
import { loadDegreePlan, changeDegreePlan } from "./planApi.js";
import { requestApi } from "../../lib/api.js";
import DegreePlanRequirements from "./DegreePlanRequirements.jsx";
import PlanTabs from "./PlanTabs.jsx";
import PlanFields, { statusLabels } from "./PlanFields.jsx";
function PlanCourse({
  schoolKey,
  entry,
  onSaved,
  token,
  change = changeDegreePlan,
}) {
  const [editing, setEditing] = useState(false);
  const [fields, setFields] = useState(entry);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState("");
  async function save(action) {
    if (pending) return;
    setPending(true);
    setError("");
    try {
      const data = await change(action, { ...entry, ...fields }, token);
      onSaved(data.entries);
      setEditing(false);
    } catch (err) {
      setError(err.message);
    } finally {
      setPending(false);
    }
  }
  return (
    <article className="card plan-course">
      <div>
        <strong>{entry.courseCode}</strong>
        <h3>{entry.title}</h3>
        <p>
          {entry.credits} credits ·{" "}
          <span className={`plan-status ${entry.status}`}>
            {statusLabels[entry.status]}
          </span>
        </p>
        {entry.grade && (
          <p className="plan-course-grade">
            Grade: <strong>{entry.grade}</strong>
          </p>
        )}
        {entry.comments && (
          <p className="plan-course-comments">{entry.comments}</p>
        )}
      </div>
      {entry.gradeLocked ? (
        <p>Final grade recorded by your advisor.</p>
      ) : editing ? (
        <form
          onSubmit={(event) => {
            event.preventDefault();
            save("update");
          }}
        >
          <PlanFields
            schoolKey={schoolKey}
            saved={entry}
            value={fields}
            onChange={setFields}
            disabled={pending}
          />
          <button disabled={pending}>Save changes</button>{" "}
          <button
            type="button"
            disabled={pending}
            onClick={() => setEditing(false)}
          >
            Cancel
          </button>
        </form>
      ) : (
        <button
          type="button"
          disabled={pending}
          onClick={() => {
            setFields(entry);
            setEditing(true);
          }}
          aria-label={`Edit ${entry.courseCode} semester, grade or comments`}
        >
          Edit course details
        </button>
      )}
      {!entry.gradeLocked && (
        <button
          type="button"
          disabled={pending}
          onClick={() => save("remove")}
          aria-label={`Remove ${entry.courseCode} from degree plan`}
        >
          {pending ? "Saving…" : "Remove"}
        </button>
      )}
      {error && <p role="alert">{error}</p>}
    </article>
  );
}
export default function DegreePlan({ school } = {}) {
  const [entries, setEntries] = useState([]);
  const [flowsheet, setFlowsheet] = useState(null);
  const [preferences, setPreferences] = useState(null);
  const [flowsheetWarning, setFlowsheetWarning] = useState("");
  const [token, setToken] = useState("");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [reload, setReload] = useState(0);
  const [activeTab, setActiveTab] = useState("required");
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError("");
    Promise.all(
      school
        ? []
        : [
            requestApi("controllers/student-flowsheet/student-flowsheet.php", {
              signal: controller.signal,
            })
              .then((data) => {
                if (!controller.signal.aborted) setFlowsheet(data);
              })
              .catch(() => {
                if (!controller.signal.aborted)
                  setFlowsheetWarning(
                    "Flowsheet requirements are unavailable; regular Degree Plan editing still works.",
                  );
              }),
            requestApi("controllers/student-flowsheet/save.php", {
              signal: controller.signal,
            })
              .then((data) => {
                if (!controller.signal.aborted) setPreferences(data);
              })
              .catch(() => null),
          ],
    )
      .then(() => (school?.load ?? loadDegreePlan)(controller.signal))
      .then((data) => {
        if (controller.signal.aborted) return;
        setEntries(data.entries);
        setToken(data.csrfToken);
      })
      .catch((err) => {
        if (err.name !== "AbortError") setError(err.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [reload, school?.load]);
  const [message, setMessage] = useState("");
  const terms = ["Winter", "Spring", "Summer", "Fall"];
  const sorted = [...entries].sort(
    (a, b) => a.year - b.year || terms.indexOf(a.term) - terms.indexOf(b.term),
  );
  const groups = Object.groupBy
    ? Object.groupBy(sorted, (entry) => `${entry.term} ${entry.year}`)
    : sorted.reduce((all, entry) => {
        (all[`${entry.term} ${entry.year}`] ??= []).push(entry);
        return all;
      }, {});
  const completed = entries
    .filter(
      (entry) =>
        entry.status === "completed" &&
        !["F", "U", "W", "I"].includes(entry.grade),
    )
    .reduce((sum, entry) => sum + entry.credits, 0);
  return (
    <>
      {school?.header ?? <StudentHeader active="plan" />}
      <main
        id="main-content"
        tabIndex={-1}
        className="student-catalog degree-plan"
      >
        <header className="catalog-intro">
          <p className="catalog-eyebrow">Your path forward</p>
          <div className="plan-heading-row">
            <h1>Degree Plan</h1>
            <a
              className="plan-browse-button"
              href={school?.coursesHref ?? "#/student-courses"}
            >
              Browse courses →
            </a>
          </div>
          <p className="plan-description">
            Plan upcoming semesters and log past courses as completed. Your
            saved courses appear below by semester.
          </p>
          {!loading && !error && (
            <div className="plan-summary" aria-label="Degree plan totals">
              <span>
                <strong>{entries.length}</strong> courses planned
              </span>
              <span>
                <strong>{completed}</strong> completed credits
              </span>
            </div>
          )}
        </header>
        <p role="status">{message}</p>
        {loading ? (
          <p role="status">Loading your degree plan…</p>
        ) : error ? (
          <div className="card catalog-message" role="alert">
            <p>{error}</p>
            <button onClick={() => setReload((value) => value + 1)}>
              Try again
            </button>{" "}
            <a href={school ? "#/school-login" : "#/login"}>Log in</a>
          </div>
        ) : (
          <>
            <p className="plan-note">
              Advisor-finalized grades are locked. Other grades and completion
              details are self-reported in Flow. Catalog prerequisites are
              reviewed as planning guidance in Student Flowsheet, not verified
              enrollment eligibility.
            </p>
            {flowsheetWarning ? <p role="status">{flowsheetWarning}</p> : null}
            <PlanTabs
              activeTab={activeTab}
              onChange={setActiveTab}
              requiredCourses={
                school?.requirements ?? (
                  <DegreePlanRequirements
                    flowsheet={flowsheet}
                    preferences={preferences}
                    token={token}
                    onSaved={(data) => {
                      setEntries(data.entries);
                      setToken(data.csrfToken);
                      setFlowsheet((previous) =>
                        previous
                          ? {
                              ...previous,
                              selectedRequirements: data.selectedRequirements,
                            }
                          : previous,
                      );
                      setMessage("Degree Plan requirement choices updated.");
                    }}
                  />
                )
              }
              yourDegree={
                <>
                  {!entries.length ? (
                    <p className="plan-empty">No courses added.</p>
                  ) : (
                    Object.entries(groups).map(([semester, courses]) => (
                      <section className="plan-semester" key={semester}>
                        <h2>
                          {semester}{" "}
                          <small>
                            ·{" "}
                            {courses.reduce(
                              (sum, entry) => sum + entry.credits,
                              0,
                            )}{" "}
                            credits
                          </small>
                        </h2>
                        <div className="plan-grid">
                          {courses.map((entry) => (
                            <PlanCourse
                              schoolKey={school?.key}
                              key={entry.id}
                              entry={entry}
                              token={token}
                              change={school?.change}
                              onSaved={(next) => {
                                setEntries(next);
                                setMessage(
                                  `${entry.courseCode}: degree plan updated.`,
                                );
                              }}
                            />
                          ))}
                        </div>
                      </section>
                    ))
                  )}
                </>
              }
            />
          </>
        )}
      </main>
    </>
  );
}
