import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import React, { useEffect, useMemo, useRef, useState } from "react";
import { importedEditorEndpoint } from "../degree-programs/importedEditor.js";
import AdvisorHeader from "../../components/AdvisorHeader.jsx";
import { requestApi as ubRequest } from "../../lib/api.js";
import { catalogCourseOptions, findCatalogCourse } from "./catalogOptions.js";

import CourseRequirements from "./CourseRequirements.jsx";
import ImportCourses from "./ImportCourses.jsx";
import {
  courseSubject,
  coursePage,
  filterCourses,
  hasRequirements,
} from "./catalogFilters.js";

const emptyCourse = {
  courseCode: "",
  title: "",
  credits: "",
  professor: "",
  meetingTime: "",
  location: "",
  description: "",
};
const fields = [
  {
    name: "courseCode",
    label: "Course ID",
    placeholder: "Course ID (e.g. CSE 115)",
  },
  { name: "title", label: "Course Title", placeholder: "Course Title" },
  {
    name: "credits",
    label: "Credits",
    placeholder: "Credits",
    inputMode: "numeric",
  },
  { name: "professor", label: "Professor", placeholder: "Professor" },
  {
    name: "meetingTime",
    label: "Time",
    placeholder: "Time (e.g. MWF 9:00 AM)",
  },
  {
    name: "location",
    label: "Location",
    placeholder: "Location (e.g. Davis 101)",
  },
];
const byCode = (a, b) => a.courseCode.localeCompare(b.courseCode);

export default function ManageCourses({ school } = {}) {
  const requestApi = school?.request ?? ubRequest;
  const [courses, setCourses] = useState([]);
  const [csrfToken, setCsrfToken] = useState("");
  const [loading, setLoading] = useState(true);
  const [metadata, setMetadata] = useState({
    rules: {},
    programs: [],
    members: {},
    available: false,
  });
  const [metadataError, setMetadataError] = useState("");
  const [metadataLoading, setMetadataLoading] = useState(true);
  const [filters, setFilters] = useState({
    search: "",
    subject: "",
    program: "",
    requirements: "",
  });
  const [page, setPage] = useState(1);
  const [pageSize, setPageSize] = useState(25);
  const [requirementCourse, setRequirementCourse] = useState(null);
  const [importOpen, setImportOpen] = useState(false);
  const [notice, setNotice] = useState("");
  const [courseDrafts, setCourseDrafts] = useState([]);
  const [draftError, setDraftError] = useState("");
  async function loadCourseDrafts(signal) {
    if (!schoolRuntime) return;
    try {
      const result = await requestApi(
        "controllers/school-runtime/catalog-drafts.php",
        { signal },
      );
      setCourseDrafts(result.drafts);
      setDraftError("");
    } catch (error) {
      if (error.name !== "AbortError") setDraftError(error.message);
    }
  }
  useEffect(() => {
    if (!schoolRuntime) return;
    const controller = new AbortController();
    loadCourseDrafts(controller.signal);
    return () => controller.abort();
  }, []);
  const subjects = useMemo(
    () => [...new Set(courses.map((c) => courseSubject(c.courseCode)))].sort(),
    [courses],
  );
  const filtered = useMemo(
    () => filterCourses(courses, filters, metadata),
    [courses, filters, metadata],
  );
  const currentPage = coursePage(filtered, page, pageSize);
  function changeFilter(key, value) {
    setFilters((current) => ({ ...current, [key]: value }));
    setPage(1);
  }
  async function loadMetadata(signal) {
    setMetadataLoading(true);
    setMetadataError("");
    try {
      setMetadata(
        await requestApi("controllers/courses/requirements.php", { signal }),
      );
    } catch (error) {
      if (error.name !== "AbortError") setMetadataError(error.message);
    } finally {
      if (!signal?.aborted) setMetadataLoading(false);
    }
  }
  useEffect(() => {
    const controller = new AbortController();
    loadMetadata(controller.signal);
    return () => controller.abort();
  }, []);
  const [pageError, setPageError] = useState("");
  const [formOpen, setFormOpen] = useState(false);
  const [course, setCourse] = useState(emptyCourse);
  const [formError, setFormError] = useState("");
  const [saving, setSaving] = useState(false);
  // null while adding; the course being edited otherwise.
  const [editing, setEditing] = useState(null);
  const editingId = editing?.id ?? null;
  // True when the advisor picked a catalog course from the Course ID list.
  const [fromCatalog, setFromCatalog] = useState(false);
  const catalogOptions = useMemo(
    () => catalogCourseOptions(courses),
    [courses],
  );
  const [removing, setRemoving] = useState(null);
  const [removeError, setRemoveError] = useState("");
  const firstInput = useRef(null);

  useEffect(() => {
    const controller = new AbortController();
    requestApi("controllers/courses/list-courses.php", {
      signal: controller.signal,
    })
      .then((data) => {
        setCourses(data.courses);
        setCsrfToken(data.csrfToken || "");
      })
      .catch((error) => {
        if (error.name !== "AbortError") setPageError(error.message);
      })
      .finally(() => setLoading(false));
    return () => controller.abort();
  }, []);

  useEffect(() => {
    if (!formOpen) return;
    firstInput.current?.focus();
    const closeOnEscape = (event) => event.key === "Escape" && closeForm();
    window.addEventListener("keydown", closeOnEscape);
    return () => window.removeEventListener("keydown", closeOnEscape);
  }, [formOpen]);

  useEffect(() => {
    if (!removing) return;
    const closeOnEscape = (event) => event.key === "Escape" && closeRemove();
    window.addEventListener("keydown", closeOnEscape);
    return () => window.removeEventListener("keydown", closeOnEscape);
  }, [removing]);

  function openAdd() {
    setEditing(null);
    setFromCatalog(false);
    setCourse(emptyCourse);
    setFormOpen(true);
  }

  function openEdit(item) {
    setEditing(item);
    setFromCatalog(false);
    setCourse({
      courseCode: item.courseCode,
      title: item.title,
      credits: String(item.credits ?? ""),
      professor: item.professor ?? "",
      meetingTime: item.meetingTime ?? "",
      location: item.location ?? "",
      description: item.description || "",
    });
    setFormOpen(true);
  }

  function closeForm() {
    setFormOpen(false);
    setEditing(null);
    setFromCatalog(false);
    setCourse(emptyCourse);
    setFormError("");
  }

  // Typing a Course ID that matches a catalog course fills in its details;
  // saving then updates that course.
  function changeCourseCode(value) {
    const match = findCatalogCourse(catalogOptions, value);
    if (!match) {
      setCourse({ ...course, courseCode: value });
      return;
    }
    setEditing(match);
    setFromCatalog(true);
    setFormError("");
    setCourse({
      courseCode: match.courseCode,
      title: match.title,
      credits: String(match.credits),
      professor: match.professor ?? "",
      meetingTime: match.meetingTime ?? "",
      location: match.location ?? "",
      description: match.description || "",
    });
  }

  function chooseDifferentCourse() {
    setEditing(null);
    setFromCatalog(false);
    setFormError("");
    setCourse(emptyCourse);
    firstInput.current?.focus();
  }

  function closeRemove() {
    setRemoving(null);
    setRemoveError("");
  }

  async function confirmRemove() {
    if (saving) return;
    setSaving(true);
    setRemoveError("");
    try {
      await requestApi("controllers/courses/delete-course.php", {
        method: "POST",
        headers: { "X-CSRF-Token": csrfToken },
        fields: { courseId: removing.id },
      });
      setCourses((current) =>
        current.filter((item) => item.id !== removing.id),
      );
      setNotice("Course removed.");
      loadMetadata();
      closeRemove();
    } catch (error) {
      setRemoveError(error.message);
    } finally {
      setSaving(false);
    }
  }

  async function submit(event) {
    event.preventDefault();
    if (saving) return;
    // Course identity is required; offering details are optional.
    const requiredFields = ["courseCode", "title", "credits"];
    if (
      requiredFields.some((name) => String(course[name] ?? "").trim() === "")
    ) {
      setFormError("Please enter the Course ID, title, and credits.");
      return;
    }
    setSaving(true);
    setFormError("");
    try {
      const data = editing?.importKey
        ? await requestApi(importedEditorEndpoint, {
            method: "POST",
            headers: { "X-CSRF-Token": editing.csrfToken },
            fields: {
              ...course,
              action: "course",
              key: editing.importKey,
              sourceRowId: editing.sourceRowId,
            },
          })
        : editingId
          ? await requestApi("controllers/courses/update-course.php", {
              method: "POST",
              headers: { "X-CSRF-Token": csrfToken },
              fields: { ...course, courseId: editingId },
            })
          : await requestApi("controllers/courses/add-course.php", {
              method: "POST",
              headers: { "X-CSRF-Token": csrfToken },
              fields: course,
            });
      setCourses((current) =>
        [
          ...current.filter((item) => item.id !== data.course.id),
          data.course,
        ].sort(byCode),
      );
      setNotice(
        editingId
          ? "Course updated."
          : "Course added. Use Requirements to add prerequisite or grade rules.",
      );
      loadMetadata();
      loadCourseDrafts();
      closeForm();
    } catch (error) {
      setFormError(error.message);
    } finally {
      setSaving(false);
    }
  }

  if (pageError)
    return (
      <>
        {school?.header ?? <AdvisorHeader active="#/courses" />}
        <main
          id="main-content"
          tabIndex={-1}
          className="courses-page manage-courses-page"
        >
          <div className="courses-card courses-message" role="alert">
            <p>{pageError}</p>
            <a href="#/login">Go to login</a>
          </div>
        </main>
      </>
    );

  return (
    <>
      {school?.header ?? <AdvisorHeader active="#/courses" />}
      <main
        id="main-content"
        tabIndex={-1}
        className="courses-page manage-courses-page"
      >
        <div className="courses-heading">
          <div>
            <h1>Manage Courses</h1>
            <p>Add, edit, or remove courses from the university catalog.</p>
          </div>
          <div className="courses-heading-actions">
            {!school && (
              <a className="courses-curricula-link" href="#/curriculum">
                View curricula
              </a>
            )}
            <button
              className="course-edit-button"
              type="button"
              disabled={!!school || loading || !csrfToken}
              onClick={() => setImportOpen(true)}
            >
              Import CSV
            </button>
            <button
              className="courses-add-button"
              type="button"
              onClick={openAdd}
              disabled={!!school || loading}
            >
              + Add New Course
            </button>
          </div>
        </div>

        {schoolRuntime && (
          <details className="courses-card">
            <summary>
              Course drafts needing review ({courseDrafts.length})
            </summary>
            <p>
              Complete missing course details before adding a draft to the
              shared school catalog. Saved courses can be edited later using
              Edit.
            </p>
            {draftError && <p role="alert">{draftError}</p>}
            <ul>
              {courseDrafts.map((draft) => (
                <li key={draft.courseCode}>
                  <strong>{draft.courseCode}</strong>
                  {draft.title ? ` · ${draft.title}` : ""}{" "}
                  <button
                    className="course-edit-button"
                    type="button"
                    onClick={() => openEdit(draft)}
                  >
                    Complete course details
                  </button>
                </li>
              ))}
            </ul>
            {!courseDrafts.length && !draftError && (
              <p>No incomplete course drafts.</p>
            )}
          </details>
        )}

        {notice && (
          <p role="status" className="courses-notice">
            {notice}
          </p>
        )}
        {metadataError && (
          <p role="alert" className="course-form-error">
            Requirement tools could not load: {metadataError}{" "}
            <button type="button" onClick={() => loadMetadata()}>
              Retry
            </button>
          </p>
        )}
        {!metadataError && !metadataLoading && !metadata.available && (
          <p role="alert" className="course-form-error">
            {school
              ? "Course requirement editing is awaiting implementation for partner schools."
              : "Requirements are unavailable. Install database migration 023 to enable editing."}
          </p>
        )}
        <section className="courses-filters" aria-label="Filter courses">
          <label className="courses-search">
            Search courses
            <ValidatedInput
              type="search"
              placeholder="Search code, title, or description"
              value={filters.search}
              onChange={(e) => changeFilter("search", e.target.value)}
            />
          </label>
          <label>
            Subject
            <select
              value={filters.subject}
              onChange={(e) => changeFilter("subject", e.target.value)}
            >
              <option value="">All subjects</option>
              {subjects.map((subject) => (
                <option key={subject}>{subject}</option>
              ))}
            </select>
          </label>
          <label>
            Degree program
            <select
              disabled={metadataLoading || !!metadataError}
              value={filters.program}
              onChange={(e) => changeFilter("program", e.target.value)}
            >
              <option value="">All degree programs</option>
              {metadata.programs.map((program) => (
                <option key={program.id} value={program.id}>
                  {program.name} · {program.degreeType} · {program.year}
                </option>
              ))}
            </select>
          </label>
          <label>
            Requirements
            <select
              disabled={!metadata.available || !!metadataError}
              value={filters.requirements}
              onChange={(e) => changeFilter("requirements", e.target.value)}
            >
              <option value="">All courses</option>
              <option value="with">With requirements</option>
              <option value="without">Without recorded requirements</option>
            </select>
          </label>
          <button
            type="button"
            className="course-edit-button"
            onClick={() => {
              setFilters({
                search: "",
                subject: "",
                program: "",
                requirements: "",
              });
              setPage(1);
            }}
          >
            Clear filters
          </button>
        </section>
        {filters.program && (
          <p className="course-rule-hint">
            Shows courses directly assigned to this degree program. Elective
            requirement options may include additional courses.
          </p>
        )}
        <section className="courses-card" aria-label="Course catalog">
          {loading ? (
            <p className="courses-empty">Loading courses…</p>
          ) : courses.length === 0 ? (
            <p className="courses-empty">
              No courses yet. Click "+ Add New Course" to add the first one.
            </p>
          ) : filtered.length === 0 ? (
            <p className="courses-empty">
              No courses match these filters. Try another search or clear the
              filters.
            </p>
          ) : (
            <div className="courses-table-scroll">
              <table className="courses-table">
                <thead>
                  <tr>
                    <th scope="col">Course ID</th>
                    <th scope="col">Course Title</th>
                    <th scope="col">Credits</th>
                    <th scope="col">Professor</th>
                    <th scope="col">Time</th>
                    <th scope="col">Location</th>
                    <th scope="col">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {currentPage.courses.map((item) => (
                    <tr key={item.id}>
                      <td className="course-code">{item.courseCode}</td>
                      <td className="course-title">{item.title}</td>
                      <td className="course-credits">
                        {item.credits}
                        <span className="mobile-only"> credits</span>
                      </td>
                      <td>{item.professor}</td>
                      <td>{item.meetingTime}</td>
                      <td>{item.location}</td>
                      <td className="course-actions">
                        <button
                          type="button"
                          className="course-edit-button"
                          disabled={
                            !metadata.available ||
                            !!metadataError ||
                            metadataLoading
                          }
                          aria-label={
                            "Edit requirements for " + item.courseCode
                          }
                          onClick={() => setRequirementCourse(item)}
                        >
                          Requirements
                          {hasRequirements(metadata.rules[item.courseCode])
                            ? " •"
                            : ""}
                        </button>
                        <button
                          type="button"
                          className="course-edit-button"
                          aria-label={"Edit " + item.courseCode}
                          onClick={() => openEdit(item)}
                        >
                          Edit
                        </button>
                        <button
                          type="button"
                          className="course-delete-button"
                          aria-label={"Delete " + item.courseCode}
                          disabled={!!school}
                          onClick={() => setRemoving(item)}
                        >
                          Delete
                        </button>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </section>
        {!loading && courses.length > 0 && (
          <nav className="courses-pagination" aria-label="Course pages">
            <p role="status">
              {filtered.length ? (currentPage.page - 1) * pageSize + 1 : 0}–
              {Math.min(currentPage.page * pageSize, filtered.length)} of{" "}
              {filtered.length} courses
            </p>
            <label>
              Per page
              <select
                value={pageSize}
                onChange={(e) => {
                  setPageSize(Number(e.target.value));
                  setPage(1);
                }}
              >
                {[25, 50, 100].map((size) => (
                  <option key={size}>{size}</option>
                ))}
              </select>
            </label>
            <button
              className="course-edit-button"
              type="button"
              disabled={currentPage.page === 1}
              onClick={() => setPage(currentPage.page - 1)}
            >
              Previous
            </button>
            <span>
              Page {currentPage.page} of {currentPage.pages}
            </span>
            <button
              className="course-edit-button"
              type="button"
              disabled={currentPage.page === currentPage.pages}
              onClick={() => setPage(currentPage.page + 1)}
            >
              Next
            </button>
          </nav>
        )}
      </main>
      {requirementCourse && (
        <CourseRequirements
          course={requirementCourse}
          initialRule={metadata.rules[requirementCourse.courseCode]}
          token={csrfToken}
          catalog={courses}
          onClose={() => setRequirementCourse(null)}
          onSaved={(code, rule) => {
            setMetadata((current) => ({
              ...current,
              rules: { ...current.rules, [code]: rule },
            }));
            setNotice(`${code} requirements saved.`);
          }}
        />
      )}
      {importOpen && (
        <ImportCourses
          token={csrfToken}
          onClose={() => setImportOpen(false)}
          onImported={(data) => {
            setCourses(data.courses);
            setPage(1);
            setNotice(data.message);
            loadMetadata();
          }}
        />
      )}

      {formOpen && (
        <div
          className="course-modal-backdrop manage-courses-modal-backdrop"
          onClick={closeForm}
        >
          <form
            className="course-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="add-course-title"
            onClick={(event) => event.stopPropagation()}
            onSubmit={submit}
            noValidate
          >
            <h2 id="add-course-title">
              {editing?.pendingDraft
                ? "Complete Course Details: " + editing.courseCode
                : editing?.importKey
                  ? "Edit Imported Course: " + editing.courseCode
                  : fromCatalog
                    ? "Course Details: " + editing.courseCode
                    : editingId
                      ? "Edit Course: " + editing.courseCode
                      : "Add New Course"}
            </h2>
            <p className="course-modal-subtitle">
              {editing?.pendingDraft
                ? "Enter the missing title and credits. Unknown values have been left blank. Saving adds the course to this school’s catalog."
                : editing?.importKey
                  ? "Save an editable course to the shared catalog. The original CSV source stays unchanged."
                  : fromCatalog
                    ? "The details came from the catalog. Add or update the professor, time, and location."
                    : editingId
                      ? "Update course information and scheduling."
                      : "Pick a Course ID from the list to fill in the title and credits, or type a new course."}
            </p>
            {fromCatalog && (
              <button
                className="course-picked-clear"
                type="button"
                onClick={chooseDifferentCourse}
              >
                Choose a different course
              </button>
            )}
            {!editingId && (
              <datalist id="catalog-course-options">
                {catalogOptions.map((item) => (
                  <option key={item.id} value={item.courseCode}>
                    {item.title}
                  </option>
                ))}
              </datalist>
            )}
            <div className="course-fields">
              {fields.map((field, index) => (
                <label key={field.name}>
                  <span className="sr-only">{field.label}</span>
                  <ValidatedInput
                    ref={index === 0 ? firstInput : undefined}
                    name={field.name}
                    limit={
                      (school
                        ? {
                            courseCode: 24,
                            title: 255,
                            credits: 6,
                            professor: 255,
                            meetingTime: 255,
                            location: 255,
                          }
                        : {
                            courseCode: 20,
                            title: 150,
                            credits: 2,
                            professor: 100,
                            meetingTime: 50,
                            location: 100,
                          })[field.name]
                    }
                    value={course[field.name]}
                    placeholder={field.placeholder}
                    inputMode={field.inputMode}
                    readOnly={
                      (!!school ||
                        fromCatalog ||
                        !!editing?.importKey ||
                        !!editing?.pendingDraft) &&
                      field.name === "courseCode"
                    }
                    list={
                      field.name === "courseCode" && !editingId
                        ? "catalog-course-options"
                        : undefined
                    }
                    autoComplete={
                      field.name === "courseCode" ? "off" : undefined
                    }
                    onChange={(event) =>
                      field.name === "courseCode" && !editingId
                        ? changeCourseCode(event.target.value)
                        : setCourse({
                            ...course,
                            [field.name]: event.target.value,
                          })
                    }
                  />
                </label>
              ))}
              <label className="course-description">
                <span className="sr-only">Description (optional)</span>
                <ValidatedTextarea
                  name="description"
                  value={course.description}
                  placeholder="Description (optional)"
                  maxLength={school ? 4000 : 2000}
                  rows={4}
                  onChange={(event) =>
                    setCourse({ ...course, description: event.target.value })
                  }
                />
              </label>
            </div>
            {formError && (
              <p className="course-form-error" role="alert">
                {formError}
              </p>
            )}
            <div className="course-modal-actions">
              <button
                className="course-cancel"
                type="button"
                onClick={closeForm}
              >
                Cancel
              </button>
              <button className="course-submit" type="submit" disabled={saving}>
                {editing?.importKey
                  ? saving
                    ? "Saving…"
                    : "Save to Catalog"
                  : editingId
                    ? saving
                      ? "Saving…"
                      : fromCatalog
                        ? "Save Course Details"
                        : "Save Changes"
                    : saving
                      ? "Adding…"
                      : "Add Course"}
              </button>
            </div>
          </form>
        </div>
      )}

      {removing && (
        <div
          className="course-modal-backdrop manage-courses-modal-backdrop"
          onClick={closeRemove}
        >
          <div
            className="course-modal course-remove-modal"
            role="alertdialog"
            aria-modal="true"
            aria-labelledby="remove-course-title"
            aria-describedby="remove-course-warning"
            onClick={(event) => event.stopPropagation()}
          >
            <h2 id="remove-course-title">Remove Course</h2>
            <p className="course-modal-subtitle">
              Are you sure you want to remove this course from the catalog?
            </p>
            <div className="course-remove-summary">
              <strong>{removing.courseCode}</strong>
              <span>{removing.title}</span>
              <span>{removing.credits} credits</span>
            </div>
            <p id="remove-course-warning" className="course-remove-warning">
              Removing this course also removes it from any degree programs and
              student favorites.
            </p>
            {removeError && (
              <p className="course-form-error" role="alert">
                {removeError}
              </p>
            )}
            <div className="course-modal-actions">
              <button
                className="course-keep"
                type="button"
                onClick={closeRemove}
                autoFocus
              >
                Cancel
              </button>
              <button
                className="course-remove-confirm"
                type="button"
                onClick={confirmRemove}
                disabled={saving}
              >
                {saving ? "Removing…" : "Remove Course"}
              </button>
            </div>
          </div>
        </div>
      )}
    </>
  );
}
