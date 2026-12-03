import { ValidatedInput } from "../../components/ValidatedField.jsx";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import React, { useEffect, useRef, useState } from "react";
import ImportProgramCsv from "./ImportProgramCsv.jsx";
import ProgramBuilder from "./ProgramBuilder.jsx";
import { verifySavedProgram, removeStalePlacements } from "./saveContract.js";
import { forAdmission } from "./admissionView.js";
import AdvisorHeader from "../../components/AdvisorHeader.jsx";
import { requestApi as ubRequest } from "../../lib/api.js";

import { loadDegreeCatalog } from "./catalogLoader.js";

const endpoint = "controllers/degree-program-editor/programs.php";
const emptyProgram = {
  name: "",
  degreeType: "",
  year: "",
  courses: [],
  requirements: [],
  placements: [],
};
const degreeTypes = [
  "Bachelor of Science",
  "Bachelor of Arts",
  ...(schoolRuntime ? ["Bachelor of Engineering"] : []),
  "Master of Science",
  "Master of Arts",
  "Doctor of Philosophy",
];
export default function DegreePrograms({ mode = "list", school }) {
  const requestApi = school?.request ?? ubRequest;
  const [program, setProgram] = useState(() =>
    mode === "create" ? emptyProgram : null,
  );
  const savedProgramYear = useRef(null);
  const [programs, setPrograms] = useState([]);
  const [programsPageSize, setProgramsPageSize] = useState(5);
  const [programsRequestedPage, setProgramsRequestedPage] = useState(1);
  const programsTotalPages = Math.max(
    1,
    Math.ceil(programs.length / programsPageSize),
  );
  const programsCurrentPage = Math.min(
    programsRequestedPage,
    programsTotalPages,
  );
  const programsPageStart = (programsCurrentPage - 1) * programsPageSize;
  useEffect(() => {
    setProgramsRequestedPage((current) =>
      Math.min(current, programsTotalPages),
    );
  }, [programsTotalPages]);
  const [importOpen, setImportOpen] = useState(false);
  const [loading, setLoading] = useState(true);
  const [pageError, setPageError] = useState("");
  const [saveError, setSaveError] = useState("");
  const [saving, setSaving] = useState(false);
  const [deletingId, setDeletingId] = useState(null);
  const [busyId, setBusyId] = useState(null);
  const [admissionTerm, setAdmissionTerm] = useState("Fall");
  const [dirty, setDirty] = useState(false);
  const [csrfToken, setCsrfToken] = useState("");
  const programId = new URLSearchParams(window.location.hash.split("?")[1]).get(
    "id",
  );
  useEffect(() => {
    const controller = new AbortController();
    if (mode === "edit" && !programId) {
      setLoading(false);
      return;
    }
    requestApi(
      endpoint +
        (mode === "edit" ? `?id=${encodeURIComponent(programId)}` : ""),
      { signal: controller.signal },
    )
      .then((data) => {
        setCsrfToken(data.csrfToken);
        if (mode === "edit") {
          savedProgramYear.current = data.program.year;
          setProgram(removeStalePlacements(data.program));
          setAdmissionTerm("Fall");
          setDirty(false);
        } else setPrograms(data.programs || []);
      })
      .catch((error) => {
        if (error.name !== "AbortError") setPageError(error.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [mode, programId]);
  async function lifecycleAction(action, item) {
    if (busyId !== null || deletingId !== null || !csrfToken) return;
    const targetYear =
      action === "duplicate"
        ? window.prompt(
            "Target academic year (YYYY):",
            String(Number(item.year) + 1),
          )
        : null;
    if (action === "duplicate" && targetYear === null) return;
    if (
      action === "duplicate" &&
      (!/^\d{4}$/.test(targetYear || "") || Number(targetYear) < 2016)
    ) {
      setSaveError("Enter a four-digit target year from 2016 onward.");
      return;
    }
    if (
      action === "publish" &&
      !window.confirm(
        `Publish "${item.name}" (${item.year})? Published programs cannot be edited or deleted.`,
      )
    )
      return;
    setBusyId(item.id);
    setSaveError("");
    setNotice("");
    try {
      const data = await requestApi(endpoint, {
        method: "POST",
        headers: { "X-CSRF-Token": csrfToken },
        fields: {
          action,
          id: String(item.id),
          ...(action === "duplicate" ? { year: targetYear } : {}),
        },
      });
      if (!data.success)
        throw new Error(data.message || `Could not ${action} program.`);
      if (action === "duplicate") {
        window.location.hash = `#/edit-degree-program?id=${data.program.id}`;
      } else {
        setPrograms((current) =>
          current.map((entry) =>
            entry.id === item.id ? { ...entry, status: "published" } : entry,
          ),
        );
        setProgram((current) =>
          current?.id === item.id
            ? { ...current, status: "published" }
            : current,
        );
        setNotice(`Published "${item.name}".`);
      }
    } catch (error) {
      setSaveError(error.message);
    } finally {
      setBusyId(null);
    }
  }

  function changeAdmissionTerm(term) {
    if (term === admissionTerm || !program) return;
    if (
      dirty &&
      !window.confirm(
        "Discard unsaved changes before switching admission terms?",
      )
    )
      return;
    try {
      const next = forAdmission(program, term, catalog);
      setProgram(next);
      setAdmissionTerm(term);
      setDirty(false);
      setSaveError("");
      setNotice("");
    } catch (error) {
      setSaveError(error.message);
    }
  }

  async function deleteProgram(item) {
    if (deletingId !== null || busyId !== null || !csrfToken) return;
    if (
      !window.confirm(
        `Delete "${item.name}" (${item.degreeType}, ${item.year})? This permanently removes the program template. Catalog courses will be kept.`,
      )
    )
      return;
    setDeletingId(item.id);
    setSaveError("");
    setNotice("");
    try {
      const data = await requestApi(endpoint, {
        method: "POST",
        headers: { "X-CSRF-Token": csrfToken },
        fields: { action: "delete", id: String(item.id) },
      });
      if (!data.success)
        throw new Error(data.message || "Unable to delete degree program.");
      setPrograms((current) =>
        current.filter((program) => program.id !== item.id),
      );
      setNotice(`Deleted "${item.name}".`);
    } catch (error) {
      setSaveError(error.message);
    } finally {
      setDeletingId(null);
    }
  }
  const [errors, setErrors] = useState({});
  const [notice, setNotice] = useState("");
  const [flowsheetView, setFlowsheetView] = useState(false);
  const [catalog, setCatalog] = useState([]);
  const [requisiteRules, setRequisiteRules] = useState(null);
  const [requisiteStatus, setRequisiteStatus] = useState(
    "Loading prerequisite rules…",
  );
  const [catalogStatus, setCatalogStatus] = useState("Loading course catalog…");
  const firstField = useRef(null);
  useEffect(() => {
    if (mode === "list") return;
    const controller = new AbortController();
    setRequisiteRules(null);
    setRequisiteStatus("Loading prerequisite rules…");
    requestApi(`${endpoint}?requisites=1`, { signal: controller.signal })
      .then((data) => {
        if (!data.available || !data.rules)
          throw new Error(
            "Prerequisite checks are unavailable. Deploy the updated backend and run migration 021_create_course_requisite_rules.sql.",
          );
        setRequisiteRules(data.rules);
        setRequisiteStatus("");
      })
      .catch((error) => {
        if (error.name !== "AbortError") setRequisiteStatus(error.message);
      });
    loadDegreeCatalog(requestApi, endpoint, controller.signal)
      .then((courses) => {
        setCatalog(courses);
        setCatalogStatus(
          courses.length ? "" : "No courses are available in the catalog yet.",
        );
      })
      .catch((error) => {
        if (error.name !== "AbortError") setCatalogStatus(error.message);
      });
    return () => controller.abort();
  }, [mode, programId]);
  function update(key, value) {
    setProgram((current) => ({ ...current, [key]: value }));
    setErrors((current) => ({ ...current, [key]: undefined }));
    setNotice("");
    setDirty(true);
  }
  async function persist(next, message) {
    if (
      saving ||
      !csrfToken ||
      (mode === "edit" && program?.status === "published")
    )
      return false;
    next = removeStalePlacements(next);
    setSaving(true);
    setSaveError("");
    setNotice("");
    try {
      const definition = {
        courseIds: next.courses.map((course) => course.id),
        requirements: next.requirements || [],
        placements: next.placements || [],
      };
      const springOnly = mode === "edit" && admissionTerm === "Spring";
      const data = await requestApi(endpoint, {
        method: "POST",
        headers: { "X-CSRF-Token": csrfToken },
        fields: springOnly
          ? {
              action: "save-admission",
              id: String(next.id),
              term: "Spring",
              definition: JSON.stringify(definition),
            }
          : {
              action: mode === "create" ? "create" : "update",
              ...(mode === "edit" ? { id: String(next.id) } : {}),
              program: JSON.stringify({
                name: next.name.trim(),
                degreeType: next.degreeType,
                year: next.year,
                ...definition,
              }),
            },
      });
      if (!springOnly) verifySavedProgram(next, data.program);
      const savedId = springOnly ? next.id : data.program.id;
      const reloaded = await requestApi(
        `${endpoint}?id=${encodeURIComponent(savedId)}`,
      );
      const display = forAdmission(
        reloaded.program,
        admissionTerm,
        catalog.length ? catalog : next.courses,
      );
      verifySavedProgram(next, display);
      setProgram(display);
      setDirty(false);
      if (mode === "create")
        window.location.hash = `/edit-degree-program?id=${savedId}`;
      else {
        const report = reloaded.requisiteReport;
        const count = (report?.warnings || []).filter(
          (w) => w.messages.length,
        ).length;
        setNotice(
          !report?.available
            ? `${message} Prerequisite checks were unavailable; this plan needs advisor review.`
            : count
              ? `${message} Saved as a draft with prerequisite warnings on ${count} card(s). Review the highlighted courses and requirements.`
              : message,
        );
      }
      return true;
    } catch (error) {
      setSaveError(error.message);
      return false;
    } finally {
      setSaving(false);
    }
  }
  async function submit(event) {
    event.preventDefault();
    const found = {};
    if (!program.name.trim()) found.name = "Program name is required.";
    if (!degreeTypes.includes(program.degreeType))
      found.degreeType = "Select a degree type.";
    if (
      !/^\d{4}$/.test(program.year) ||
      (Number(program.year) < 2016 &&
        !(
          mode === "edit" &&
          String(savedProgramYear.current) === String(program.year)
        )) ||
      Number(program.year) > 9999
    )
      found.year = "Enter a valid four-digit catalog year.";
    setErrors(found);
    if (Object.keys(found).length) {
      firstField.current?.focus();
      return;
    }
    const next = { ...program, name: program.name.trim() };
    await persist(next, "Degree program updated.");
  }
  return (
    <>
      {school?.header ?? <AdvisorHeader active="#/degree-programs" />}
      <main
        id="main-content"
        tabIndex={-1}
        className="courses-page degree-page"
      >
        {mode !== "list" && (
          <a
            className="course-cancel degree-secondary degree-back"
            href={school?.listHref ?? "#/degree-programs"}
          >
            Back
          </a>
        )}
        <div className="courses-heading degree-heading">
          <div>
            <h1>
              {mode === "create"
                ? "Create a Degree Program"
                : mode === "edit"
                  ? program?.status === "published"
                    ? "View Published Degree Program"
                    : "Edit Degree Program Draft"
                  : "Degree Programs"}
            </h1>
            <p>
              {mode === "list"
                ? "Create and organize degree programs."
                : "Enter the program details and catalog year."}
            </p>
          </div>
          {mode === "list" && !school && (
            <div className="program-list-actions">
              <a
                className="course-submit degree-primary"
                href="#/create-degree-program"
              >
                + Create Degree Program
              </a>
              <button
                type="button"
                className="course-cancel"
                aria-expanded={importOpen}
                aria-controls="program-import-panel"
                onClick={() => setImportOpen((open) => !open)}
              >
                Import CSV
              </button>
            </div>
          )}
        </div>
        {mode === "list" && importOpen && (
          <ImportProgramCsv
            onClose={() => setImportOpen(false)}
            onImported={(added) =>
              setPrograms((current) =>
                [...current.filter((p) => p.id !== added.id), added].sort(
                  (a, b) =>
                    a.name.localeCompare(b.name) ||
                    Number(b.year) - Number(a.year),
                ),
              )
            }
          />
        )}
        {mode === "list" && notice && <p role="status">{notice}</p>}
        {mode === "list" && saveError && (
          <p role="alert" className="course-form-error">
            {saveError}
          </p>
        )}
        {loading ? (
          <p className="courses-card degree-card" role="status">
            Loading degree programs…
          </p>
        ) : pageError ? (
          <section className="courses-card degree-card" role="alert">
            <p>{pageError}</p>
            <a href="#/login">Go to login</a>
          </section>
        ) : mode === "list" ? (
          <>
            {programs.length ? (
              programs
                .slice(programsPageStart, programsPageStart + programsPageSize)
                .map((item) => (
                  <section className="courses-card degree-card" key={item.id}>
                    <h2>{item.name}</h2>
                    <p>
                      {item.degreeType} · {item.year} ·{" "}
                      <strong>
                        {item.status === "published" ? "Published" : "Draft"}
                      </strong>
                    </p>
                    <a
                      className="course-submit degree-primary"
                      href={
                        school?.viewHref ??
                        `#/edit-degree-program?id=${item.id}`
                      }
                    >
                      {item.status === "published"
                        ? "View Program"
                        : "Edit Draft"}
                    </a>
                    {!school &&
                      (item.status === "published" ? (
                        <button
                          type="button"
                          className="degree-secondary"
                          disabled={busyId !== null || deletingId !== null}
                          onClick={() => lifecycleAction("duplicate", item)}
                        >
                          {busyId === item.id
                            ? "Duplicating…"
                            : "Duplicate to New Year"}
                        </button>
                      ) : (
                        <>
                          <button
                            type="button"
                            className="degree-secondary"
                            disabled={busyId !== null || deletingId !== null}
                            onClick={() => lifecycleAction("publish", item)}
                          >
                            {busyId === item.id ? "Publishing…" : "Publish"}
                          </button>
                          <button
                            type="button"
                            className="degree-delete"
                            disabled={
                              deletingId !== null ||
                              busyId !== null ||
                              !csrfToken
                            }
                            onClick={() => deleteProgram(item)}
                            aria-label={`Delete program ${item.name}`}
                          >
                            {deletingId === item.id
                              ? "Deleting…"
                              : "Delete Draft"}
                          </button>
                        </>
                      ))}
                  </section>
                ))
            ) : (
              <section className="courses-card degree-card">
                <h2>No degree programs yet</h2>
                <p>Select Create Degree Program to get started.</p>
              </section>
            )}
            {programs.length > 0 && (
              <nav
                className="courses-pagination degree-programs-pagination"
                aria-label="Degree program pages"
              >
                <p role="status">
                  {programsPageStart + 1}–
                  {Math.min(
                    programsPageStart + programsPageSize,
                    programs.length,
                  )}{" "}
                  of {programs.length} programs
                </p>
                <label htmlFor="degree-programs-page-size">
                  Per page
                  <select
                    id="degree-programs-page-size"
                    value={programsPageSize}
                    onChange={(event) => {
                      setProgramsPageSize(Number(event.target.value));
                      setProgramsRequestedPage(1);
                    }}
                  >
                    {[5, 10, 25].map((size) => (
                      <option key={size} value={size}>
                        {size}
                      </option>
                    ))}
                  </select>
                </label>
                <button
                  className="course-edit-button"
                  type="button"
                  disabled={programsCurrentPage === 1}
                  onClick={() =>
                    setProgramsRequestedPage(
                      Math.max(1, programsCurrentPage - 1),
                    )
                  }
                >
                  Previous
                </button>
                <span>
                  Page {programsCurrentPage} of {programsTotalPages}
                </span>
                <button
                  className="course-edit-button"
                  type="button"
                  disabled={programsCurrentPage === programsTotalPages}
                  onClick={() =>
                    setProgramsRequestedPage(
                      Math.min(programsTotalPages, programsCurrentPage + 1),
                    )
                  }
                >
                  Next
                </button>
              </nav>
            )}
          </>
        ) : !program ? (
          <section className="courses-card degree-card">
            <h2>No program selected</h2>
            <p>Create a program before opening the editor.</p>
            <a
              className="course-submit degree-primary"
              href="#/create-degree-program"
            >
              Create Degree Program
            </a>
          </section>
        ) : (
          <>
            {mode === "edit" && (
              <section
                className="courses-card degree-card"
                aria-label="Degree program publishing status"
              >
                <p>
                  <strong>Status:</strong>{" "}
                  {program.status === "published"
                    ? "Published (read-only)"
                    : "Draft"}
                </p>
                <label htmlFor="degree-admission-term">
                  Admission requirements for
                </label>{" "}
                <select
                  id="degree-admission-term"
                  className="flow-select"
                  value={admissionTerm}
                  onChange={(event) => changeAdmissionTerm(event.target.value)}
                  disabled={saving || busyId !== null}
                >
                  <option value="Fall">Fall admission</option>
                  <option value="Spring">Spring admission</option>
                </select>
                <p>
                  Each admission term can contain different required courses and
                  placements, within one annual degree program.
                </p>
                {program.status !== "published" && (
                  <button
                    type="button"
                    className="degree-secondary"
                    disabled={saving || busyId !== null || dirty}
                    onClick={() => lifecycleAction("publish", program)}
                  >
                    {busyId === program.id ? "Publishing…" : "Publish Program"}
                  </button>
                )}
                {!school && program.status === "published" && (
                  <button
                    type="button"
                    className="degree-secondary"
                    disabled={busyId !== null}
                    onClick={() => lifecycleAction("duplicate", program)}
                  >
                    Duplicate to New Year
                  </button>
                )}
              </section>
            )}
            <label className="flowsheet-view-toggle">
              <span>Flowsheet view</span>
              <ValidatedInput
                type="checkbox"
                role="switch"
                checked={flowsheetView}
                onChange={(event) => setFlowsheetView(event.target.checked)}
              />
              <span className="flowsheet-view-track" aria-hidden="true" />
            </label>
            {!flowsheetView && (
              <form
                id="degree-program-form"
                className="courses-card degree-card degree-form"
                onSubmit={submit}
                noValidate
              >
                <fieldset
                  className="degree-form-fields"
                  disabled={
                    saving ||
                    program.status === "published" ||
                    (mode === "edit" && admissionTerm === "Spring")
                  }
                >
                  <h2>
                    {mode === "edit" ? program.name : "Program information"}
                  </h2>
                  <div className="degree-fields">
                    <label>
                      Program Name <span aria-hidden="true">*</span>
                      <ValidatedInput
                        ref={firstField}
                        value={program.name}
                        onChange={(event) => update("name", event.target.value)}
                        maxLength={150}
                        required
                        aria-invalid={!!errors.name}
                        aria-describedby={
                          errors.name ? "name-error" : undefined
                        }
                        placeholder="e.g. Computer Science"
                      />
                      {errors.name && (
                        <small id="name-error" role="alert">
                          {errors.name}
                        </small>
                      )}
                    </label>
                    <label>
                      Degree Type <span aria-hidden="true">*</span>
                      <select
                        value={program.degreeType}
                        onChange={(event) =>
                          update("degreeType", event.target.value)
                        }
                        required
                        aria-invalid={!!errors.degreeType}
                        aria-describedby={
                          errors.degreeType ? "type-error" : undefined
                        }
                      >
                        <option value="">Select degree type</option>
                        {degreeTypes.map((type) => (
                          <option key={type}>{type}</option>
                        ))}
                      </select>
                      {errors.degreeType && (
                        <small id="type-error" role="alert">
                          {errors.degreeType}
                        </small>
                      )}
                    </label>
                    <label>
                      Year <span aria-hidden="true">*</span>
                      <ValidatedInput
                        legacyValue={savedProgramYear.current}
                        value={program.year}
                        onChange={(event) => update("year", event.target.value)}
                        inputMode="numeric"
                        maxLength={4}
                        calendarYear
                        required
                        aria-invalid={!!errors.year}
                        aria-describedby={
                          errors.year ? "year-error" : undefined
                        }
                        placeholder="2026"
                      />
                      {errors.year && (
                        <small id="year-error" role="alert">
                          {errors.year}
                        </small>
                      )}
                    </label>
                  </div>
                </fieldset>
              </form>
            )}
            <ProgramBuilder
              readOnly={
                flowsheetView ||
                (mode === "edit" && program.status === "published")
              }
              requisiteRules={requisiteRules}
              requisiteStatus={requisiteStatus}
              program={program}
              catalog={catalog}
              catalogStatus={catalogStatus}
              onChange={(next) => {
                setProgram(next);
                setDirty(true);
                setNotice("Unsaved changes. Submit to save your program.");
              }}
              disabled={saving}
            />
            {!flowsheetView &&
              (mode !== "edit" || program.status !== "published") && (
                <div className="degree-actions degree-submit-actions">
                  <button
                    className="course-submit degree-primary"
                    type="submit"
                    form="degree-program-form"
                    disabled={saving}
                  >
                    {saving ? "Saving…" : "Save Draft"}
                  </button>
                </div>
              )}
            {saveError && (
              <p className="course-form-error" role="alert">
                {saveError}
              </p>
            )}
            {notice && (
              <p className="degree-notice" role="status">
                {notice}
              </p>
            )}
          </>
        )}
      </main>
    </>
  );
}
