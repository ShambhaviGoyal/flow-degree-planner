import { ValidatedInput } from "../../components/ValidatedField.jsx";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import React, { useEffect, useRef, useState } from "react";
import { requestApi } from "../../lib/api.js";
import { csvColumns, csvFileError, requestProgramImport } from "./csvUpload.js";
import "./import-program-csv.css";

const types = [
  "Bachelor of Science",
  "Bachelor of Arts",
  ...(schoolRuntime ? ["Bachelor of Engineering"] : []),
  "Master of Science",
  "Master of Arts",
  "Doctor of Philosophy",
];
const template =
  csvColumns.join(",") +
  "\r\ncourse,CSE 115,,,,,,,1,Fall\r\nrequirement,,science-elective,Science Elective,CSE 116;MTH 141,MTH 141,4,4,2,Spring\r\n";

export default function ImportProgramCsv({ onImported, onClose }) {
  const [name, setName] = useState("");
  const [degreeType, setDegreeType] = useState("");
  const [year, setYear] = useState("");
  const [file, setFile] = useState(null);
  const [token, setToken] = useState("");
  const [error, setError] = useState("");
  const [summary, setSummary] = useState(null);
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState(null);
  const controller = useRef(null);
  const dialog = useRef(null);
  useEffect(() => {
    const popup = dialog.current;
    const previousFocus = document.activeElement;
    const previousOverflow = document.body.style.overflow;
    popup.showModal();
    document.body.style.overflow = "hidden";
    popup.querySelector("input")?.focus();
    return () => {
      popup.close();
      document.body.style.overflow = previousOverflow;
      previousFocus?.focus();
    };
  }, []);
  useEffect(() => {
    const abort = new AbortController();
    requestApi("controllers/degree-programs/import-csv.php", {
      signal: abort.signal,
    })
      .then((data) => setToken(data.csrfToken))
      .catch((e) => {
        if (e.name !== "AbortError") setError(e.message);
      });
    return () => {
      abort.abort();
      controller.current?.abort();
    };
  }, []);
  function change(setter, value) {
    setter(value);
    setSummary(null);
    setResult(null);
    setError("");
  }
  async function submit(event) {
    event.preventDefault();
    if (busy || !token) return;
    const invalid = csvFileError(file);
    if (invalid) {
      setError(invalid);
      return;
    }
    if (
      !name.trim() ||
      !types.includes(degreeType) ||
      !/^\d{4}$/.test(year) ||
      Number(year) < 2016
    ) {
      setError(
        "Enter a program name, degree type, and four-digit catalog year from 2016 onward.",
      );
      return;
    }
    const action = summary ? "import" : "validate";
    setBusy(true);
    setError("");
    controller.current = new AbortController();
    try {
      const data = await requestProgramImport({
        file,
        name,
        degreeType,
        year,
        action,
        token,
        signal: controller.current.signal,
      });
      if (action === "validate") setSummary(data.summary);
      else {
        setResult(data.program);
        setSummary(null);
        onImported(data.program);
      }
    } catch (e) {
      if (e.name !== "AbortError") {
        setError(e.message);
        setSummary(null);
      }
    } finally {
      setBusy(false);
    }
  }
  return (
    <dialog
      ref={dialog}
      id="program-import-panel"
      className="program-csv-dialog"
      aria-labelledby="program-csv-title"
      onCancel={(event) => {
        event.preventDefault();
        if (!busy) onClose();
      }}
      onClick={(event) => {
        if (event.target === event.currentTarget && !busy) onClose();
      }}
    >
      <section
        className="courses-card degree-card program-csv"
        aria-labelledby="program-csv-title"
      >
        <button
          type="button"
          className="program-csv-close"
          aria-label="Close CSV import"
          disabled={busy}
          onClick={onClose}
        >
          ×
        </button>
        <h2 id="program-csv-title">Import a degree program</h2>
        <p>
          Upload a flowsheet CSV and choose its program details. Courses must
          already exist in Courses. Existing programs and courses will not be
          overwritten.
        </p>
        <form onSubmit={submit} noValidate>
          <fieldset disabled={busy || !!result}>
            <legend className="program-csv-sr">
              CSV and program information
            </legend>
            <div className="program-csv-fields">
              <label>
                Program name
                <ValidatedInput
                  value={name}
                  maxLength={150}
                  onChange={(e) => change(setName, e.target.value)}
                  required
                />
              </label>
              <label>
                Degree type
                <select
                  value={degreeType}
                  onChange={(e) => change(setDegreeType, e.target.value)}
                  required
                >
                  <option value="">Select degree type</option>
                  {types.map((type) => (
                    <option key={type}>{type}</option>
                  ))}
                </select>
              </label>
              <label>
                Catalog year
                <ValidatedInput
                  value={year}
                  inputMode="numeric"
                  maxLength={4}
                  calendarYear
                  placeholder="2026"
                  onChange={(e) => change(setYear, e.target.value)}
                  required
                />
              </label>
              <label className="program-csv-file">
                CSV file
                <ValidatedInput
                  type="file"
                  className="flow-file-input"
                  accept=".csv,text/csv"
                  aria-describedby="program-csv-help"
                  onChange={(e) => change(setFile, e.target.files?.[0] || null)}
                  required
                />
              </label>
            </div>
          </fieldset>
          <p id="program-csv-help">
            UTF-8 CSV, up to 1 MB and 200 data rows. Include the header and at
            least one course or requirement row. Export .numbers files as CSV
            first.
          </p>
          <details>
            <summary>CSV format and sample</summary>
            <p>
              Use these exact column names. Separate course lists with
              semicolons. Use year 1–4 and Fall or Spring, or leave both
              placement fields empty.
            </p>
            <code className="program-csv-columns">{csvColumns.join(", ")}</code>
            <p>
              Course rows use course_code; leave requirement fields empty.
              Requirement rows use a unique requirement_key, a name, included
              courses, optional exclusions, and minimum/maximum credits. All
              referenced course codes must already exist.
            </p>
            <a
              download="degree-program-template.csv"
              href={
                "data:text/csv;charset=utf-8," + encodeURIComponent(template)
              }
            >
              Download sample CSV
            </a>
          </details>
          {error && (
            <p role="alert" className="course-form-error">
              {error}
            </p>
          )}
          {summary && (
            <div role="status" className="program-csv-preview">
              <h3>CSV validated — ready to import</h3>
              <p>
                {summary.name} · {summary.degreeType} · {summary.year}
              </p>
              <p>
                {summary.courseCount} course rows, {summary.requirementCount}{" "}
                requirements, {summary.placementCount} semester placements.
              </p>
              <p>
                No changes have been saved. Select Import program to continue.
              </p>
            </div>
          )}
          {result && (
            <p role="status">
              {result.name} imported successfully.{" "}
              <a href={`#/edit-degree-program?id=${result.id}`}>Edit Program</a>
            </p>
          )}
          <div className="program-csv-actions">
            {!result && (
              <button
                className="course-submit degree-primary"
                disabled={busy || !token}
                type="submit"
              >
                {busy
                  ? "Checking…"
                  : summary
                    ? "Import program"
                    : "Validate CSV"}
              </button>
            )}
            <button
              type="button"
              className="course-cancel"
              disabled={busy}
              onClick={onClose}
            >
              {result ? "Close" : "Cancel"}
            </button>
          </div>
        </form>
      </section>
    </dialog>
  );
}
