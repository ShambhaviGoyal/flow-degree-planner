import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React, { useState } from "react";
import { CourseDialog } from "./CourseRequirements.jsx";
import { courseCsvTemplate } from "./catalogFilters.js";
import { csvFileError } from "../degree-programs/csvUpload.js";
export default function ImportCourses({ token, onClose, onImported }) {
  const [file, setFile] = useState(null);
  const [preview, setPreview] = useState(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  function download() {
    const url = URL.createObjectURL(
      new Blob([courseCsvTemplate()], { type: "text/csv;charset=utf-8" }),
    );
    const link = document.createElement("a");
    link.href = url;
    link.download = "course-import-template.csv";
    link.click();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  }
  async function upload(action) {
    if (busy) return;
    const invalid = csvFileError(file);
    if (invalid) {
      setError(invalid);
      return;
    }
    setBusy(true);
    setError("");
    try {
      const body = new FormData();
      body.append("file", file);
      body.append("action", action);
      const response = await fetch(
        new URL(
          "../backend/controllers/courses/import-csv.php",
          window.location.href,
        ),
        {
          method: "POST",
          credentials: "same-origin",
          headers: { "X-CSRF-Token": token },
          body,
        },
      );
      let data;
      try {
        data = await response.json();
      } catch {
        throw new Error(
          "The server could not read the upload. Check that the course import files are deployed.",
        );
      }
      if (!response.ok || data.success === false)
        throw new Error(data.message || "Unable to import courses.");
      if (action === "validate") setPreview(data.preview);
      else {
        onImported(data);
        onClose();
      }
    } catch (e) {
      setError(e.message);
      setPreview(null);
    } finally {
      setBusy(false);
    }
  }
  return (
    <CourseDialog title="Import Course CSV" onClose={onClose} busy={busy}>
      <p className="course-modal-subtitle">
        Upload up to 200 courses in a UTF-8 CSV (1 MB maximum). Validate the
        file, review the changes, then import.
      </p>
      <button type="button" className="course-edit-button" onClick={download}>
        Download CSV template
      </button>
      <details className="course-csv-help">
        <summary>CSV format and update rules</summary>
        <p>
          Required columns:{" "}
          <code>
            course_code, title, credits, description, requirements_json
          </code>
          . Export as CSV from Excel or Numbers. Replace the example row before
          uploading.
        </p>
        <p>
          Existing course codes update the title, credits and description.
          Professor, time and location stay unchanged. A blank requirements_json
          cell preserves existing rules. An object replaces all requirements;{" "}
          <code>{"{}"}</code> clears them.
        </p>
        <p>
          The template includes a prerequisite with a minimum grade. Add groups
          to allOf for AND conditions, or codes to anyOf for alternatives.
          Timing: before, same, or before_or_same. Other fields: minimumCredits,
          minimumGrade, reviewNotes, catalogYear, sourceUrl.
        </p>
      </details>
      <label className="course-file-label">
        CSV file
        <ValidatedInput
          type="file"
          accept=".csv,text/csv"
          disabled={busy}
          onChange={(e) => {
            setFile(e.target.files?.[0] || null);
            setPreview(null);
            setError("");
          }}
        />
      </label>
      {preview && (
        <section aria-label="Import preview" className="course-import-preview">
          <h3>{preview.length} courses ready to import</h3>
          <p>
            {preview.filter((row) => row.action === "Create").length} new ·{" "}
            {preview.filter((row) => row.action === "Update").length} updates
          </p>
          <table>
            <thead>
              <tr>
                <th>Course</th>
                <th>Change</th>
                <th>Requirements</th>
              </tr>
            </thead>
            <tbody>
              {preview.map((row) => (
                <tr key={row.courseCode}>
                  <td>
                    {row.courseCode}
                    <small>{row.title}</small>
                  </td>
                  <td>{row.action}</td>
                  <td>{row.requirements}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
      )}
      {error && (
        <p role="alert" className="course-form-error">
          {error}
        </p>
      )}
      <div className="course-modal-actions">
        <button
          type="button"
          className="course-cancel"
          disabled={busy}
          onClick={onClose}
        >
          Cancel
        </button>
        <button
          type="button"
          className="course-submit"
          disabled={busy || !file || !token}
          onClick={() => upload(preview ? "import" : "validate")}
        >
          {busy ? "Processing…" : preview ? "Import Courses" : "Validate CSV"}
        </button>
      </div>
    </CourseDialog>
  );
}
