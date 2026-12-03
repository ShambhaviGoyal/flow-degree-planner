import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React, { useEffect, useState } from "react";
import { requestApi } from "../../lib/api.js";
import {
  importedEditorEndpoint,
  pendingImportMatches,
} from "../degree-programs/importedEditor.js";

export default function ImportedCourses({ catalog, onEdit }) {
  const [rows, setRows] = useState([]);
  const [token, setToken] = useState("");
  const [query, setQuery] = useState("");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);
  const [refresh, setRefresh] = useState(0);
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError("");
    requestApi(`${importedEditorEndpoint}?courses=1`, {
      signal: controller.signal,
    })
      .then((data) => {
        setRows(data.courses);
        setToken(data.csrfToken);
      })
      .catch((e) => {
        if (e.name !== "AbortError") setError(e.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [refresh]);
  const visible = pendingImportMatches(rows, catalog, query);
  return (
    <section
      className="courses-card imported-courses"
      aria-labelledby="imported-courses-heading"
    >
      <h2 id="imported-courses-heading">Courses from CSV imports</h2>
      <p>
        Review and edit an imported course, then save it to the shared catalog.
        Existing catalog courses are listed above. The original CSV source is
        preserved.
      </p>
      {loading ? (
        <p role="status">Loading imported courses…</p>
      ) : error ? (
        <div role="alert">
          <p>{error}</p>
          <button
            type="button"
            className="course-edit-button"
            onClick={() => setRefresh((n) => n + 1)}
          >
            Retry imported courses
          </button>
        </div>
      ) : (
        <>
          <label className="imported-courses-search">
            Search imported courses
            <ValidatedInput
              type="search"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              placeholder="Course code, title, or program"
            />
          </label>
          <p role="status">{visible.length} imported courses available</p>
          <div className="imported-courses-list">
            {visible.map((c) => (
              <article
                className="imported-course-row"
                key={`${c.importKey}-${c.sourceRowId}`}
              >
                <div>
                  <strong>
                    {c.courseCode} · {c.title}
                  </strong>
                  <p>
                    {c.credits} credits · {c.sourceProgram}
                  </p>
                </div>
                <button
                  type="button"
                  className="course-edit-button"
                  onClick={() => onEdit({ ...c, csrfToken: token })}
                >
                  Edit {c.courseCode}
                </button>
              </article>
            ))}
          </div>
          {!visible.length && (
            <p>
              {query
                ? "No imported courses match your search."
                : "All imported courses are already available in the shared catalog, or no CSV courses have been imported."}
            </p>
          )}
        </>
      )}
    </section>
  );
}
