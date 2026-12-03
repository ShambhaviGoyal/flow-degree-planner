import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import {
  itemCreditRange,
  sumCreditRanges,
  formatCreditRange,
} from "./creditRanges.js";
import {
  evaluateProgramRequisites,
  courseRequisiteInfo,
} from "./requisiteChecks.js";
import React, { useEffect, useRef, useState } from "react";

const terms = [1, 2, 3, 4].flatMap((yearNumber) =>
  ["Fall", "Spring"].map((semester) => ({ yearNumber, semester })),
);
const termKey = (term) => `${term.yearNumber}-${term.semester}`;
const courseKey = (course) => `course-${course.id}`;
const emptyRequirement = () => ({
  id: `requirement-${crypto.randomUUID()}`,
  name: "",
  description: "",
  courseIds: [],
  excludedCourseIds: [],
});
export function eligibleCourses(requirement, catalog) {
  return catalog.filter((course) => {
    return (
      requirement.courseIds.includes(course.id) &&
      !requirement.excludedCourseIds.includes(course.id)
    );
  });
}

function RequirementDialog({
  requirement,
  catalog,
  onClose,
  onSave,
  disabled,
  requisiteWarning,
}) {
  const dialog = useRef(null);
  const [draft, setDraft] = useState(requirement);
  const [search, setSearch] = useState("");
  const [error, setError] = useState("");
  useEffect(() => {
    dialog.current.showModal();
  }, []);
  const edit = !!onSave;
  const set = (key, value) =>
    setDraft((current) => ({ ...current, [key]: value }));
  const toggle = (key, id) =>
    set(
      key,
      draft[key].includes(id)
        ? draft[key].filter((value) => value !== id)
        : [...draft[key], id],
    );
  const matches = catalog.filter((c) =>
    `${c.courseCode} ${c.title}`.toLowerCase().includes(search.toLowerCase()),
  );
  const eligible = eligibleCourses(draft, catalog);
  function submit(event) {
    event.preventDefault();
    if (!draft.courseIds.length)
      return setError("Include at least one course.");
    if (!eligible.length)
      return setError(
        "This requirement has no eligible catalog courses. Include a course that is not excluded.",
      );
    const minimum = draft.creditMinimum;
    const maximum = draft.creditMaximum;
    if (
      (minimum != null || maximum != null) &&
      (minimum == null || maximum == null || minimum > maximum)
    )
      return setError(
        "Enter both credit bounds, with minimum no greater than maximum.",
      );
    onSave({
      ...draft,
      name: draft.name.trim(),
    });
  }
  return (
    <dialog
      ref={dialog}
      className="requirement-dialog"
      onCancel={onClose}
      onClose={onClose}
      aria-labelledby="requirement-title"
    >
      <form onSubmit={submit}>
        <div className="builder-section-heading">
          <h2 id="requirement-title">
            {edit
              ? requirement.name
                ? "Edit requirement"
                : "Create requirement"
              : draft.name}
          </h2>
          <button type="button" className="degree-secondary" onClick={onClose}>
            Close
          </button>
        </div>
        <RequisiteDetails report={requisiteWarning} />
        {edit ? (
          <fieldset disabled={disabled} className="requirement-fields">
            <label>
              Requirement name
              <ValidatedInput
                autoFocus
                required
                maxLength={150}
                value={draft.name}
                onChange={(e) => set("name", e.target.value)}
                placeholder="e.g. Math/Science Elective"
              />
            </label>
            <label>
              Description
              <ValidatedTextarea
                maxLength={5000}
                value={draft.description}
                onChange={(e) => set("description", e.target.value)}
              />
            </label>
            <p>
              Planned credits estimate an unfilled requirement. Leave both
              bounds empty to use eligible course credits.
            </p>
            <label>
              Minimum planned credits
              <ValidatedInput
                type="number"
                min="0"
                max="30"
                step="0.5"
                value={draft.creditMinimum ?? ""}
                onChange={(e) =>
                  set(
                    "creditMinimum",
                    e.target.value === "" ? null : Number(e.target.value),
                  )
                }
              />
            </label>
            <label>
              Maximum planned credits
              <ValidatedInput
                type="number"
                min="0"
                max="30"
                step="0.5"
                value={draft.creditMaximum ?? ""}
                onChange={(e) =>
                  set(
                    "creditMaximum",
                    e.target.value === "" ? null : Number(e.target.value),
                  )
                }
              />
            </label>
            <h3>Specific courses and exclusions</h3>
            <label>
              Search courses
              <ValidatedInput
                type="search"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search by code or title"
              />
            </label>
            <p>
              {draft.courseIds.length} explicitly included ·{" "}
              {draft.excludedCourseIds.length} excluded · {eligible.length}{" "}
              eligible. Excluded courses cannot fulfill this requirement.
            </p>
            <div className="requirement-course-options">
              {matches.map((course) => (
                <div key={course.id}>
                  <span>
                    <strong>{course.courseCode}</strong> — {course.title} (
                    {course.credits} units)
                  </span>
                  <label>
                    <ValidatedInput
                      type="checkbox"
                      checked={draft.courseIds.includes(course.id)}
                      aria-label={`Include ${course.courseCode}`}
                      onChange={() => toggle("courseIds", course.id)}
                    />
                    Include
                  </label>
                  <label>
                    <ValidatedInput
                      type="checkbox"
                      checked={draft.excludedCourseIds.includes(course.id)}
                      aria-label={`Exclude ${course.courseCode}`}
                      onChange={() => toggle("excludedCourseIds", course.id)}
                    />
                    Exclude
                  </label>
                </div>
              ))}
            </div>
          </fieldset>
        ) : (
          <>
            <p>
              {draft.description ||
                "Choose an eligible course to fulfill this requirement."}
            </p>
            <h3>Included ({draft.courseIds.length})</h3>
            <ul>
              {catalog
                .filter((c) => draft.courseIds.includes(c.id))
                .map((c) => (
                  <li key={c.id}>
                    {c.courseCode} — {c.title} · {c.credits} credits
                  </li>
                ))}
            </ul>
            {draft.courseIds.some(
              (id) => !catalog.some((c) => c.id === id),
            ) && (
              <p role="status">
                Some included courses could not be loaded. Check the course
                catalog and deployed degree-program API.
              </p>
            )}
            <h3>Excluded</h3>
            <ul>
              {catalog
                .filter((c) => draft.excludedCourseIds.includes(c.id))
                .map((c) => (
                  <li key={c.id}>
                    {c.courseCode} — {c.title} · {c.credits} credits
                  </li>
                ))}
            </ul>
            {!draft.excludedCourseIds.length && <p>No specific exclusions.</p>}
          </>
        )}
        {error && (
          <p role="alert" className="course-form-error">
            {error}
          </p>
        )}
        {edit && (
          <button className="course-submit degree-primary" disabled={disabled}>
            Save requirement
          </button>
        )}
      </form>
    </dialog>
  );
}

function CourseRequisites({ rule }) {
  const info = courseRequisiteInfo(rule);
  return (
    <details className="builder-course-requisites">
      <summary>{info.label}</summary>
      <p>{info.details}</p>
      {rule?.sourceUrl && (
        <a href={rule.sourceUrl} target="_blank" rel="noreferrer">
          Catalog source
        </a>
      )}
    </details>
  );
}

function RequisiteDetails({ report }) {
  if (!report) return null;
  return (
    <div className="builder-requisite-details">
      {!!report.messages.length && (
        <>
          <h3>Prerequisite warnings</h3>
          <ul>
            {report.messages.map((message, i) => (
              <li key={i}>{message}</li>
            ))}
          </ul>
        </>
      )}
      {report.reviewNotes && (
        <details>
          <summary>Catalog conditions — advisor review</summary>
          <p>{report.reviewNotes}</p>
        </details>
      )}
      {report.sourceUrl && (
        <a href={report.sourceUrl} target="_blank" rel="noreferrer">
          Catalog source
        </a>
      )}
    </div>
  );
}

function CourseDetailsDialog({ course, onClose, requisiteWarning, rule }) {
  const dialog = useRef(null);
  useEffect(() => {
    dialog.current.showModal();
  }, []);
  return (
    <dialog
      ref={dialog}
      className="requirement-dialog"
      onCancel={onClose}
      onClose={onClose}
      aria-labelledby="course-details-title"
    >
      <div className="builder-section-heading">
        <div>
          <h2 id="course-details-title">
            {course.courseCode} — {course.title}
          </h2>
          <p>{course.credits} credits</p>
        </div>
        <button type="button" className="degree-secondary" onClick={onClose}>
          Close
        </button>
      </div>
      <CourseRequisites rule={rule} />
      <RequisiteDetails report={requisiteWarning} />
      <h3>Course information</h3>
      <p className="preview-course-description">
        {course.description || "No description is available for this course."}
      </p>
      {course.professor && (
        <p>
          <strong>Professor:</strong> {course.professor}
        </p>
      )}
      {course.meetingTime && (
        <p>
          <strong>Meeting time:</strong> {course.meetingTime}
        </p>
      )}
      {course.location && (
        <p>
          <strong>Location:</strong> {course.location}
        </p>
      )}
    </dialog>
  );
}

export default function ProgramBuilder({
  program,
  catalog,
  catalogStatus,
  onChange,
  disabled,
  readOnly = false,
  requisiteRules = null,
  requisiteStatus = "",
  requisiteSource = schoolRuntime
    ? `Rule sources: ${schoolRuntime.name} catalog records. Unverified conditions require advisor review; missing rules do not mean no prerequisites.`
    : "Rule source: Accounting 2026–2027. Other courses and catalog years need advisor review.",
}) {
  const [activeCourse, setActiveCourse] = useState(null);
  const [search, setSearch] = useState("");
  const [activeRequirement, setActiveRequirement] = useState(null);
  const [editing, setEditing] = useState(false);
  const [dragOver, setDragOver] = useState("");
  const [notice, setNotice] = useState("");
  const requirements = program.requirements || [];
  const placements = program.placements || [];
  const allCourses = [
    ...new Map([...catalog, ...program.courses].map((c) => [c.id, c])).values(),
  ];
  const items = [
    ...program.courses.map((c) => ({
      ...c,
      itemId: courseKey(c),
      name: c.courseCode,
      kind: "course",
    })),
    ...requirements.map((r) => ({ ...r, itemId: r.id, kind: "requirement" })),
  ];
  const requisiteWarnings = requisiteRules
    ? evaluateProgramRequisites(program, allCourses, requisiteRules)
    : [];
  const warningsById = new Map(requisiteWarnings.map((w) => [w.itemId, w]));
  const flagged = requisiteWarnings.filter((w) => w.messages.length);
  const itemMap = new Map(items.map((item) => [item.itemId, item]));
  const placed = new Set(placements.map((p) => p.itemId));
  const matches = (item) =>
    `${item.name} ${item.title || ""}`
      .toLowerCase()
      .includes(search.toLowerCase());
  function place(itemId, term) {
    if (disabled || readOnly) return;
    const course = allCourses.find((c) => courseKey(c) === itemId);
    if (!course && !requirements.some((r) => r.id === itemId)) return;
    const courses =
      course && !program.courses.some((c) => c.id === course.id)
        ? [...program.courses, course]
        : program.courses;
    onChange({
      ...program,
      courses,
      placements: [
        ...placements.filter((p) => p.itemId !== itemId),
        { itemId, ...term },
      ],
    });
    setNotice(
      `Moved ${course?.courseCode || requirements.find((r) => r.id === itemId).name} to Year ${term.yearNumber} ${term.semester}. Submit to save your changes.`,
    );
  }
  function drag(event, itemId) {
    event.dataTransfer.setData("application/x-flow-program-item", itemId);
    event.dataTransfer.effectAllowed = "move";
  }
  function renderItem(item, inTerm = false) {
    if (readOnly)
      return (
        <button
          type="button"
          key={item.itemId}
          className={`builder-item builder-item-${item.kind} builder-preview-card ${warningsById.get(item.itemId)?.messages.length ? "builder-item-warning" : ""}`}
          aria-label={`View details for ${item.name}`}
          onClick={() => {
            if (item.kind === "requirement") {
              setEditing(false);
              setActiveRequirement(item);
            } else setActiveCourse(item);
          }}
        >
          <span className="builder-item-kind">
            {item.kind === "requirement"
              ? `Requirement · ${formatCreditRange(itemCreditRange(item, allCourses))} planned credits`
              : `Course · ${item.credits} units`}
          </span>
          <strong>{item.name}</strong>
          {item.kind === "course" && (
            <span>
              {courseRequisiteInfo(requisiteRules?.[item.courseCode]).label}
            </span>
          )}
          {!!warningsById.get(item.itemId)?.messages.length && (
            <span className="builder-warning-label">
              {warningsById.get(item.itemId).messages[0]}
            </span>
          )}
          {item.title && <span>{item.title}</span>}
          <span className="builder-preview-hint">View details</span>
        </button>
      );
    return (
      <article
        className={`builder-item builder-item-${item.kind} ${warningsById.get(item.itemId)?.messages.length ? "builder-item-warning" : ""}`}
        key={item.itemId}
        draggable={!disabled}
        onDragStart={(e) => drag(e, item.itemId)}
      >
        <span className="builder-item-kind">
          {item.kind === "requirement"
            ? `Requirement · ${formatCreditRange(itemCreditRange(item, allCourses))} planned credits`
            : `Course · ${item.credits} units`}
        </span>
        {item.kind === "requirement" ? (
          <button
            className="requirement-details-link"
            onClick={() => {
              setEditing(true);
              setActiveRequirement(item);
            }}
          >
            {item.name}
          </button>
        ) : (
          <>
            <strong>{item.name}</strong>
            <CourseRequisites rule={requisiteRules?.[item.courseCode]} />
            {!!warningsById.get(item.itemId)?.messages.length && (
              <span className="builder-warning-label">
                {warningsById.get(item.itemId).messages[0]}
              </span>
            )}
            <span>{item.title}</span>
          </>
        )}
        {(inTerm ||
          item.kind === "requirement" ||
          program.courses.some((c) => courseKey(c) === item.itemId)) && (
          <div className="builder-item-actions">
            <button
              disabled={disabled}
              onClick={() =>
                onChange({
                  ...program,
                  courses:
                    item.kind === "course"
                      ? program.courses.filter(
                          (c) => courseKey(c) !== item.itemId,
                        )
                      : program.courses,
                  requirements: inTerm
                    ? requirements
                    : requirements.filter((r) => r.id !== item.itemId),
                  placements: placements.filter(
                    (p) => p.itemId !== item.itemId,
                  ),
                })
              }
            >
              Remove
            </button>
          </div>
        )}
      </article>
    );
  }
  return (
    <>
      <section
        className="builder-requisite-summary"
        aria-label="Prerequisite checks"
      >
        <h2>Prerequisite checks</h2>
        <p>
          Checks use planned semesters, not completed grades or enrollment
          approval. Warnings do not prevent saving a draft.
        </p>
        <p>{requisiteSource}</p>
        {requisiteStatus && <p role="status">{requisiteStatus}</p>}
        {requisiteRules && (
          <p role="status">
            {flagged.length
              ? `${flagged.length} course or requirement card(s) need prerequisite review.`
              : "No sequencing conflicts found among the reviewed rules."}
          </p>
        )}
        {!!requisiteWarnings.length && (
          <details>
            <summary>Review prerequisites and catalog conditions</summary>
            {requisiteWarnings.map((report) => (
              <section key={report.itemId}>
                <h3>{report.courseCode}</h3>
                <RequisiteDetails report={report} />
              </section>
            ))}
          </details>
        )}
      </section>
      <div className={`builder-workspace${readOnly ? " builder-preview" : ""}`}>
        <section
          className="courses-card degree-card program-builder"
          aria-labelledby="builder-heading"
        >
          <div className="builder-section-heading">
            <div>
              <h2 id="builder-heading">
                {readOnly
                  ? program.name || "Program flowsheet"
                  : "Four-year program flowsheet"}
              </h2>
              <p>
                {readOnly
                  ? "Preview of the current plan. Select a course or requirement to view its details."
                  : "Drag a course or requirement from the library into a semester. Drag placed cards to move them. Submit to save all changes."}
              </p>
            </div>
            <strong className="builder-total">
              {formatCreditRange(
                sumCreditRanges(
                  placements.map((p) => itemMap.get(p.itemId)).filter(Boolean),
                  allCourses,
                ),
              )}{" "}
              planned units
            </strong>
          </div>
          <div
            className="builder-flowsheet-scroll"
            tabIndex={0}
            aria-label="Scrollable semester flowsheet"
          >
            <div className="builder-years">
              {[1, 2, 3, 4].map((year) => (
                <section
                  className="builder-year"
                  key={year}
                  aria-label={`Year ${year}`}
                >
                  <h3>
                    {["First", "Second", "Third", "Fourth"][year - 1]} Year
                  </h3>
                  <div className="builder-semesters">
                    {terms
                      .filter((t) => t.yearNumber === year)
                      .map((term) => {
                        const entries = placements
                          .filter(
                            (p) =>
                              p.yearNumber === year &&
                              p.semester === term.semester,
                          )
                          .map((p) => itemMap.get(p.itemId))
                          .filter(Boolean);
                        return (
                          <section
                            key={termKey(term)}
                            aria-label={`Year ${year} ${term.semester}`}
                            className={`builder-semester ${dragOver === termKey(term) ? "builder-drag-over" : ""}`}
                            onDragOver={(e) => {
                              if (!disabled && !readOnly) {
                                e.preventDefault();
                                setDragOver(termKey(term));
                              }
                            }}
                            onDragLeave={() => setDragOver("")}
                            onDrop={(e) => {
                              e.preventDefault();
                              setDragOver("");
                              place(
                                e.dataTransfer.getData(
                                  "application/x-flow-program-item",
                                ),
                                term,
                              );
                            }}
                          >
                            <header>
                              <h4>{term.semester}</h4>
                              <span>
                                Units:{" "}
                                {formatCreditRange(
                                  sumCreditRanges(entries, allCourses),
                                )}
                              </span>
                            </header>
                            <div className="builder-drop-zone">
                              {entries.length ? (
                                entries.map((item) => renderItem(item, true))
                              ) : (
                                <p>
                                  {readOnly
                                    ? "No courses assigned."
                                    : "Drop courses or requirements here"}
                                </p>
                              )}
                            </div>
                          </section>
                        );
                      })}
                  </div>
                </section>
              ))}
            </div>
          </div>
          <p role="status" className="builder-status">
            {notice}
          </p>
        </section>
        {!readOnly && (
          <section
            className="courses-card degree-card builder-library"
            aria-labelledby="library-heading"
          >
            <div className="builder-section-heading">
              <div>
                <h2 id="library-heading">Courses & requirements</h2>
                <p>
                  Drag a square into a semester. Requirements group included and
                  excluded courses. Planned credits are estimates until a
                  specific course is chosen.
                </p>
              </div>
              <button
                className="course-submit degree-primary"
                disabled={disabled || !!catalogStatus}
                onClick={() => {
                  setEditing(true);
                  setActiveRequirement(emptyRequirement());
                }}
              >
                + Create requirement
              </button>
            </div>
            <label className="builder-search">
              Search library
              <ValidatedInput
                type="search"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search courses and requirements"
              />
            </label>
            <div
              className="builder-library-scroll"
              tabIndex={0}
              aria-label="Scrollable course and requirement library"
            >
              {catalogStatus && <p role="status">{catalogStatus}</p>}
              <h3>Requirements</h3>
              <div className="builder-library-grid">
                {items
                  .filter(
                    (i) =>
                      i.kind === "requirement" &&
                      !placed.has(i.itemId) &&
                      matches(i),
                  )
                  .map((i) => renderItem(i))}
              </div>
              {!requirements.length && (
                <p>
                  No requirements yet. Create one to group eligible courses into
                  a single flowsheet card.
                </p>
              )}
              <h3>Courses</h3>
              <div className="builder-library-grid">
                {allCourses
                  .filter(
                    (course) =>
                      !/^PLAN\s/i.test(course.courseCode) &&
                      !placed.has(courseKey(course)) &&
                      matches({ name: course.courseCode, title: course.title }),
                  )
                  .map((course) =>
                    renderItem({
                      ...course,
                      itemId: courseKey(course),
                      name: course.courseCode,
                      kind: "course",
                    }),
                  )}
              </div>
            </div>
          </section>
        )}
      </div>
      {activeCourse && (
        <CourseDetailsDialog
          course={activeCourse}
          rule={requisiteRules?.[activeCourse.courseCode]}
          requisiteWarning={warningsById.get(activeCourse.itemId)}
          onClose={() => setActiveCourse(null)}
        />
      )}
      {activeRequirement && (
        <RequirementDialog
          key={activeRequirement.id}
          requirement={activeRequirement}
          requisiteWarning={warningsById.get(activeRequirement.itemId)}
          catalog={allCourses}
          disabled={disabled}
          onClose={() => setActiveRequirement(null)}
          onSave={
            editing
              ? (requirement) => {
                  onChange({
                    ...program,
                    requirements: [
                      ...requirements.filter((r) => r.id !== requirement.id),
                      requirement,
                    ],
                  });
                  setActiveRequirement(null);
                }
              : undefined
          }
        />
      )}
    </>
  );
}
