import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React, { useEffect, useState } from "react";
import { requestApi } from "../../lib/api.js";
import {
  filterImportedPrograms,
  filterImportedCourses,
  importedSourceUrl,
} from "./importedCatalogData.js";
import "./imported-catalog.css";
import { openImportedFlowsheet } from "./importedEditor.js";
const endpoint = "controllers/degree-programs/imported-catalog.php";
const labels = {
  description: "Description",
  professor: "Professor",
  meeting_time: "Meeting time",
  location: "Location",
  prerequisites_summary: "Prerequisites",
  corequisites_concurrent_required: "Corequisites / concurrent requirements",
  completed_or_concurrent_requirements: "Completed or concurrent requirements",
  requisites_verbatim: "Requisites as published",
  grading: "Grading",
  typically_offered: "Typically offered",
  minimum_grade_for_accounting_program: "Minimum grade for Accounting program",
  program_course_notes: "Program course notes",
  other_catalog_notes: "Other catalog notes",
};
function SourceLink({ url, children }) {
  const safe = importedSourceUrl(url);
  return safe ? (
    <a href={safe} target="_blank" rel="noopener noreferrer">
      {children} ↗
    </a>
  ) : null;
}
export default function ImportedDegreeCatalog() {
  const [opening, setOpening] = useState(null);
  const [editError, setEditError] = useState("");
  async function editProgram(key) {
    if (opening) return;
    setOpening(key);
    setEditError("");
    try {
      window.location.hash = await openImportedFlowsheet(requestApi, key);
    } catch (e) {
      setEditError(e.message);
    } finally {
      setOpening(null);
    }
  }
  const [programs, setPrograms] = useState([]),
    [selectedKey, setSelectedKey] = useState(null),
    [program, setProgram] = useState(null);
  const [query, setQuery] = useState(""),
    [year, setYear] = useState("all"),
    [courseQuery, setCourseQuery] = useState(""),
    [category, setCategory] = useState("all");
  const [loading, setLoading] = useState(true),
    [error, setError] = useState(""),
    [refresh, setRefresh] = useState(0);
  useEffect(() => {
    const c = new AbortController();
    setError("");
    const list = requestApi(endpoint, { signal: c.signal }).then((r) =>
      setPrograms(r.programs),
    );
    const detail = selectedKey
      ? requestApi(`${endpoint}?key=${encodeURIComponent(selectedKey)}`, {
          signal: c.signal,
        }).then((r) => setProgram(r.program))
      : Promise.resolve();
    Promise.all([list, detail])
      .catch((e) => {
        if (e.name !== "AbortError") setError(e.message);
      })
      .finally(() => {
        if (!c.signal.aborted) setLoading(false);
      });
    return () => c.abort();
  }, [selectedKey, refresh]);
  useEffect(() => {
    const update = () => {
      if (document.visibilityState === "visible") setRefresh((n) => n + 1);
    };
    window.addEventListener("focus", update);
    document.addEventListener("visibilitychange", update);
    const timer = setInterval(update, 30000);
    return () => {
      window.removeEventListener("focus", update);
      document.removeEventListener("visibilitychange", update);
      clearInterval(timer);
    };
  }, []);
  const visible = filterImportedPrograms(programs, query, year);
  const courses = filterImportedCourses(
    program?.courses || [],
    courseQuery,
    category,
  );
  function open(key) {
    setLoading(true);
    setSelectedKey(key);
    setProgram(null);
    setCourseQuery("");
    setCategory("all");
  }
  return (
    <section
      className="imported-degree-section"
      aria-labelledby="imported-degree-title"
    >
      <div className="imported-degree-heading">
        <div>
          <p className="imported-degree-eyebrow">UNIVERSITY CURRICULA</p>
          <h2 id="imported-degree-title">
            {selectedKey && program ? program.name : "Imported degree programs"}
          </h2>
          <p>
            {selectedKey
              ? "Imported requirements with current shared course details."
              : "Browse degree curricula uploaded to the database. New imports appear here automatically."}
          </p>
        </div>
        <button
          type="button"
          className="course-cancel degree-secondary"
          disabled={loading}
          onClick={() => setRefresh((n) => n + 1)}
        >
          Refresh imported programs
        </button>
      </div>
      {editError && (
        <p className="course-form-error" role="alert">
          {editError}
        </p>
      )}
      {selectedKey && (
        <button
          type="button"
          className="imported-degree-back"
          onClick={() => open(null)}
        >
          ← All imported programs
        </button>
      )}
      {loading ? (
        <p className="courses-card degree-card" role="status">
          Loading imported degree programs…
        </p>
      ) : error ? (
        <div className="courses-card degree-card" role="alert">
          <h3>Imported programs could not be loaded</h3>
          <p>{error}</p>
          <button
            className="course-submit degree-primary"
            onClick={() => setRefresh((n) => n + 1)}
          >
            Try again
          </button>
        </div>
      ) : selectedKey && program ? (
        <>
          <div className="imported-editor-actions">
            <button
              type="button"
              className="course-submit degree-primary"
              disabled={!!opening}
              onClick={() => editProgram(selectedKey)}
            >
              {opening ? "Opening editor…" : "Edit Program"}
            </button>
            <p>
              Open this program in the same semester flowsheet editor used for
              manual programs. A matching saved program is reused, and missing
              courses are added to the shared catalog. Existing requirements,
              placements, and course edits are preserved.
            </p>
            <a href="#/courses">Edit course details in Courses →</a>
          </div>
          <div className="imported-degree-banner">
            <div>
              <span>Catalog year</span>
              <strong>{program.catalogYear}</strong>
            </div>
            <div>
              <span>Named courses</span>
              <strong>{program.courseCount}</strong>
            </div>
            <div>
              <span>Source</span>
              <strong>Imported curriculum</strong>
            </div>
          </div>
          <p className="imported-degree-guidance">
            Sample-plan terms and elective options are shown as published. They
            do not represent completed credits or changes to a student’s plan.
          </p>
          <details className="courses-card imported-program-notes">
            <summary>Admission, progression & program notes</summary>
            <dl>
              {[
                [
                  "program_admission_and_progression",
                  "Admission and progression",
                ],
                ["program_credit_notes", "Program credit notes"],
                ["retrieved_date", "Source retrieved"],
              ].map(([key, label]) =>
                (program.programNotes[key] || []).length ? (
                  <div key={key}>
                    <dt>{label}</dt>
                    <dd>
                      {program.programNotes[key].map((value, i) => (
                        <p key={i}>{value}</p>
                      ))}
                    </dd>
                  </div>
                ) : null,
              )}
            </dl>
            <div className="imported-source-links">
              {(program.programNotes.program_source_url || []).map((url) => (
                <SourceLink key={url} url={url}>
                  Official program catalog
                </SourceLink>
              ))}
            </div>
          </details>
          <div className="imported-catalog-filters">
            <label>
              Search imported courses
              <ValidatedInput
                type="search"
                value={courseQuery}
                onChange={(e) => setCourseQuery(e.target.value)}
                placeholder="Course code, title, or requirement"
              />
            </label>
            <label>
              Requirement category
              <select
                value={category}
                onChange={(e) => setCategory(e.target.value)}
              >
                <option value="all">All categories</option>
                {[
                  ...new Set(
                    program.courses
                      .map((c) => c.program_category)
                      .filter(Boolean),
                  ),
                ]
                  .sort()
                  .map((c) => (
                    <option key={c}>{c}</option>
                  ))}
              </select>
            </label>
          </div>
          <p className="imported-results-count" role="status">
            Showing {courses.length} of {program.courses.length} imported
            catalog entries
          </p>
          <div className="imported-course-list">
            {courses.length ? (
              courses.map((c) => (
                <details key={c.id} className="courses-card imported-course">
                  <summary>
                    <div>
                      <span className="imported-course-code">
                        {c.course_code || "Curriculum requirement"}
                        {c.component ? ` · ${c.component}` : ""}
                      </span>
                      <h3>{c.title || "Untitled catalog entry"}</h3>
                      <p>{c.program_category || "Category not provided"}</p>
                    </div>
                    <span className="imported-course-credits">
                      {c.credits
                        ? `${c.credits} credits`
                        : "Credits not provided"}
                    </span>
                  </summary>
                  {c.sharedCourseId && (
                    <p className="imported-edit-hint">
                      Current shared course details ·{" "}
                      <a href="#/courses">Edit in Courses</a>
                    </p>
                  )}
                  <div className="imported-course-rule">
                    <p>
                      <strong>Requirement rule:</strong>{" "}
                      {c.requirement_rule || "Not provided in source"}
                    </p>
                    <p>
                      <strong>Sample-plan year and term:</strong>{" "}
                      {c.sample_plan_year_term || "Not provided in source"}
                    </p>
                  </div>
                  <dl>
                    {Object.entries(labels).map(([key, label]) =>
                      c[key] ? (
                        <div key={key}>
                          <dt>{label}</dt>
                          <dd>{c[key]}</dd>
                        </div>
                      ) : null,
                    )}
                  </dl>
                  <div className="imported-source-links">
                    <SourceLink url={c.course_source_url}>
                      Official course catalog
                    </SourceLink>
                  </div>
                </details>
              ))
            ) : (
              <div className="courses-card degree-card">
                <h3>No courses match these filters</h3>
                <p>Try another course code or choose All categories.</p>
                <button
                  className="course-cancel degree-secondary"
                  onClick={() => {
                    setCourseQuery("");
                    setCategory("all");
                  }}
                >
                  Clear course filters
                </button>
              </div>
            )}
          </div>
        </>
      ) : (
        <>
          {programs.length > 0 && (
            <div className="imported-catalog-filters">
              <label>
                Search imported programs
                <ValidatedInput
                  type="search"
                  value={query}
                  onChange={(e) => setQuery(e.target.value)}
                  placeholder="Program name or catalog year"
                />
              </label>
              <label>
                Imported catalog year
                <select value={year} onChange={(e) => setYear(e.target.value)}>
                  <option value="all">All catalog years</option>
                  {[...new Set(programs.map((p) => p.catalogYear))]
                    .sort()
                    .reverse()
                    .map((y) => (
                      <option key={y}>{y}</option>
                    ))}
                </select>
              </label>
            </div>
          )}
          <div className="imported-program-grid">
            {visible.length ? (
              visible.map((p) => (
                <article
                  key={p.key}
                  className="courses-card degree-card imported-program-card"
                >
                  <span className="imported-catalog-badge">
                    Imported curriculum
                  </span>
                  <h3>{p.name}</h3>
                  <p>Catalog {p.catalogYear}</p>
                  <p>
                    {p.courseCount} named{" "}
                    {p.courseCount === 1 ? "course" : "courses"}
                  </p>
                  <button
                    className="course-submit degree-primary"
                    onClick={() => open(p.key)}
                  >
                    View imported curriculum →
                  </button>
                  <button
                    type="button"
                    className="course-edit-button imported-edit-program"
                    disabled={!!opening}
                    onClick={() => editProgram(p.key)}
                  >
                    {opening === p.key ? "Opening editor…" : "Edit Program"}
                  </button>
                  <p className="imported-edit-hint">
                    Uses the shared degree program and course catalog; keeps
                    your saved flowsheet.
                  </p>
                </article>
              ))
            ) : (
              <div className="courses-card degree-card">
                <h3>
                  {programs.length
                    ? "No imported programs match your filters"
                    : "No imported degree programs yet"}
                </h3>
                <p>
                  {programs.length
                    ? "Try a different name or catalog year."
                    : "Programs will appear when a compatible degree CSV has been uploaded to the database."}
                </p>
                {programs.length > 0 && (
                  <button
                    className="course-cancel degree-secondary"
                    onClick={() => {
                      setQuery("");
                      setYear("all");
                    }}
                  >
                    Clear program filters
                  </button>
                )}
              </div>
            )}
          </div>
        </>
      )}
    </section>
  );
}
