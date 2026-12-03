import { requirementCourseIds, requirementSlot } from "./requirementSlots.js";
import CalendarEstimateNotice from "../../components/CalendarEstimateNotice.jsx";
import { ValidatedInput } from "../../components/ValidatedField.jsx";
import { creditProgress } from "./creditProgress.js";
import FlowsheetColorKey from "./FlowsheetColorKey.jsx";
import { schoolRuntime } from "../../lib/schoolRuntime.js";
import React, {
  useCallback,
  useEffect,
  useMemo,
  useRef,
  useState,
} from "react";
import Curriculum from "../curriculum/Curriculum.jsx";
import StudentHeader from "../../components/StudentHeader.jsx";
import { requestApi } from "../../lib/api.js";
import { GRADE_POINTS } from "../../lib/gradePoints.js";
import { loadDegreePlan, changeDegreePlan } from "../degree-plan/planApi.js";
import {
  evaluateStudentPlanRequisites,
  studentRequirementCalendarYear,
} from "./studentRequisiteChecks.js";
import "./student-flowsheet.css";
import "./flowsheet-status.css";
import { STATUS_LABELS, statusOf, gradeOf } from "./statusPresentation.js";
import { termKeyForPlan, outsidePlanTerms } from "./semesterPlacement.js";

const YEARS = ["First Year", "Second Year", "Third Year", "Fourth Year"];
const FALL_TERM_DEFINITIONS = YEARS.flatMap((yearLabel, yearIndex) =>
  ["Fall", "Spring"].map((semester) => ({
    key: `year-${yearIndex + 1}-${semester.toLowerCase()}`,
    yearLabel,
    yearNumber: yearIndex + 1,
    semester,
  })),
);

function finiteNonNegative(value) {
  if (value === null || value === undefined || value === "") return null;
  const number = Number(value);
  return Number.isFinite(number) && number >= 0 ? number : null;
}

function codeOf(item) {
  return String(item?.courseCode || item?.code || "").trim();
}

function creditsOf(item) {
  return finiteNonNegative(item?.credits);
}

function isRequirement(item) {
  return Boolean(
    item &&
    (item.kind === "requirement" ||
      item.type === "requirement" ||
      item.requirementId ||
      item.requirementName ||
      (Array.isArray(item.eligibleCourses) && !codeOf(item))),
  );
}

function itemHeading(item) {
  return isRequirement(item)
    ? item.requirementName || item.label || item.title || "Degree requirement"
    : codeOf(item) || item?.title || "Course";
}

function eligibleOptions(item) {
  const list = item?.eligibleCourses ?? item?.allowedCourses ?? item?.options;
  if (Array.isArray(list))
    return list.filter((option) => option && typeof option === "object");
  return codeOf(item) ? [item] : [];
}

function formatCredits(credits) {
  if (credits === null) return "—";
  return Number.isInteger(credits) ? String(credits) : credits.toFixed(1);
}

function gradePointAverage(items) {
  let points = 0;
  let credits = 0;
  const seen = new Set();
  for (const item of items) {
    const grade = gradeOf(item);
    const courseCredits = creditsOf(item);
    const unique = codeOf(item) || String(item?.id || "");
    if (
      !grade ||
      !Object.prototype.hasOwnProperty.call(GRADE_POINTS, grade) ||
      !courseCredits ||
      seen.has(unique)
    )
      continue;
    seen.add(unique);
    points += GRADE_POINTS[grade] * courseCredits;
    credits += courseCredits;
  }
  return credits ? (points / credits).toFixed(2) : null;
}

function mappedCredits(items) {
  return items.reduce((sum, item) => sum + (creditsOf(item) || 0), 0);
}

function getTermKey(group) {
  if (typeof group.termKey === "string" && group.termKey) return group.termKey;
  const year = Number(group.yearNumber);
  const semester = String(group.semester || "")
    .trim()
    .toLowerCase();
  if (year >= 1 && year <= 4 && ["fall", "spring"].includes(semester)) {
    return `year-${year}-${semester}`;
  }
  return null;
}

function normalizeElectiveGroups(result) {
  const groups = result?.electiveGroups ?? result?.requirementGroups ?? [];
  if (!Array.isArray(groups)) return [];
  return groups
    .filter((group) => group && Array.isArray(group.eligibleCourses))
    .map((group, index) => ({
      ...group,
      id: group.id ?? group.requirementId ?? `group-${index}`,
      kind: "requirement",
      requirementName:
        group.requirementName ||
        group.name ||
        group.title ||
        "Elective requirement",
      credits: group.credits ?? group.creditsRequired,
      termKey: getTermKey(group),
      status: group.status || "required",
    }));
}

function CourseTile({
  item,
  selected,
  onSelect,
  onDragStart,
  draggable = false,
}) {
  const requirement = isRequirement(item);
  const status = statusOf(item);
  const displayed = item.chosenCourse || item;
  const credits = creditsOf(displayed);
  const grade = gradeOf(item);
  return (
    <button
      type="button"
      draggable={draggable}
      onDragStart={(event) => onDragStart?.(event, item)}
      title={
        draggable
          ? "Drag to another semester, then click Save Changes"
          : undefined
      }
      className={`flow-visual-tile flow-visual-tile--${status}${selected ? " flow-visual-tile--selected" : ""}`}
      onClick={() => onSelect(item)}
      aria-pressed={selected}
      aria-label={`View ${requirement ? "requirement" : "course"} ${itemHeading(item)}`}
    >
      <span className="flow-visual-tile-heading">
        <strong>
          {requirement && !item.chosenCourse
            ? "ELECTIVE / REQUIREMENT"
            : codeOf(displayed) || "COURSE"}
        </strong>
        <span className="flow-visual-status-symbol" aria-hidden="true">
          {status === "completed"
            ? "✓"
            : status === "in-progress" || status === "enrolled"
              ? "◷"
              : status === "missing" || status === "failed"
                ? "!"
                : status === "planned"
                  ? "●"
                  : "○"}
        </span>
      </span>
      <span className="flow-visual-tile-title">
        {requirement && !item.chosenCourse
          ? itemHeading(item)
          : displayed.title || "Course title unavailable"}
      </span>
      {requirement && item.chosenCourse ? (
        <span className="flow-v3-selected-course">{itemHeading(item)}</span>
      ) : null}
      <span className="flow-visual-tile-bottom">
        {(!requirement || item.chosenCourse) && (
          <span>
            {credits === null ? "Credits TBD" : `${formatCredits(credits)} cr`}
          </span>
        )}
        <span>
          {STATUS_LABELS[status]}
          {grade
            ? ` · Grade ${grade}${item.gradeLocked ? " · Final" : ""}`
            : ""}
        </span>
      </span>
      {item.demo ? (
        <span className="flow-v3-tile-demo">SAMPLE DATA</span>
      ) : null}
    </button>
  );
}

function CourseDetailsDialog({ course, onClose }) {
  const closeButton = useRef(null);
  useEffect(() => {
    if (!course) return undefined;
    const previousFocus = document.activeElement;
    closeButton.current?.focus();
    function onKeyDown(event) {
      if (event.key === "Escape") onClose();
      if (event.key === "Tab") {
        event.preventDefault();
        closeButton.current?.focus();
      }
    }
    document.addEventListener("keydown", onKeyDown);
    return () => {
      document.removeEventListener("keydown", onKeyDown);
      previousFocus?.focus?.();
    };
  }, [course, onClose]);
  if (!course) return null;
  return (
    <div
      className="flow-visual-dialog-backdrop"
      onMouseDown={(event) => {
        if (event.target === event.currentTarget) onClose();
      }}
    >
      <section
        role="dialog"
        aria-modal="true"
        aria-labelledby="flow-course-dialog-title"
        className="flow-visual-dialog"
      >
        <div className="flow-visual-dialog-topbar">
          <h2 id="flow-course-dialog-title">Course Information</h2>
          <button
            type="button"
            ref={closeButton}
            onClick={onClose}
            aria-label="Close course details"
          >
            ×
          </button>
        </div>
        <div className="flow-visual-dialog-body">
          <h3>
            {codeOf(course)}
            {course.title ? ` · ${course.title}` : ""}
          </h3>
          <dl className="flow-visual-course-facts">
            <div>
              <dt>Credits</dt>
              <dd>{formatCredits(creditsOf(course))}</dd>
            </div>
            <div>
              <dt>Planning status</dt>
              <dd>{STATUS_LABELS[statusOf(course)]}</dd>
            </div>
            {gradeOf(course) ? (
              <div>
                <dt>Grade</dt>
                <dd>
                  {gradeOf(course)}
                  {course.demo ? " (sample only)" : ""}
                  {course.gradeLocked ? " · Finalized by your advisor" : ""}
                </dd>
              </div>
            ) : null}
            {course.termLabel && course.academicYear ? (
              <div>
                <dt>Your plan</dt>
                <dd>
                  {course.termLabel} {course.academicYear}
                </dd>
              </div>
            ) : null}
            {course.comments ? (
              <div>
                <dt>Student comments</dt>
                <dd className="flow-v3-student-comments">{course.comments}</dd>
              </div>
            ) : null}
            {course.prerequisites ? (
              <div>
                <dt>Prerequisites</dt>
                <dd>{course.prerequisites}</dd>
              </div>
            ) : null}
            {course.rule ? (
              <div>
                <dt>Catalog rule</dt>
                <dd>
                  {(course.rule.allOf || []).map((g, i) => (
                    <p key={i}>
                      {(g.anyOf || []).join(" or ")} · {g.timing}
                    </p>
                  ))}
                  {course.rule.minimumCredits > 0 ? (
                    <p>Minimum prior credits: {course.rule.minimumCredits}</p>
                  ) : null}
                  {course.rule.reviewNotes ? (
                    <p>{course.rule.reviewNotes}</p>
                  ) : null}
                  <small>
                    Planning guidance only; grades, standing, and exceptions
                    require advisor verification.
                  </small>
                </dd>
              </div>
            ) : null}
            {course.offered ? (
              <div>
                <dt>Typically offered</dt>
                <dd>{course.offered}</dd>
              </div>
            ) : null}
            {course.professor ? (
              <div>
                <dt>Professor</dt>
                <dd>{course.professor}</dd>
              </div>
            ) : null}
            {course.meetingTime ? (
              <div>
                <dt>Meeting time</dt>
                <dd>{course.meetingTime}</dd>
              </div>
            ) : null}
            {course.location ? (
              <div>
                <dt>Location</dt>
                <dd>{course.location}</dd>
              </div>
            ) : null}
          </dl>
          <h4 className="flow-v4-description-heading">Course description</h4>
          {typeof course.description === "string" &&
          course.description.trim() ? (
            <p className="flow-visual-course-description">
              {course.description}
            </p>
          ) : (
            <p className="flow-visual-muted">
              No description is currently available for this course in the
              shared Flow Course Catalog or its uploaded program.
            </p>
          )}
          <p className="flow-visual-muted">
            Course details come from Flow's shared Course Catalog and, when
            available, advisor-uploaded program information. They are not live{" "}
            {schoolRuntime
              ? "university registration records"
              : "UB HUB records"}
            .
          </p>
        </div>
      </section>
    </div>
  );
}

function RequirementInspector({
  item,
  selectedElectives,
  existingCodes,
  onChoose,
  onRemove,
  onInspectCourse,
  onClear,
  onSave,
  saving,
  hasUnsavedChanges,
}) {
  const [search, setSearch] = useState("");
  const [showRules, setShowRules] = useState(false);
  const [showMore, setShowMore] = useState(false);
  const requirement = isRequirement(item);
  const options = eligibleOptions(item);
  const groupKey = requirement
    ? String(item.id ?? item.requirementId ?? itemHeading(item))
    : "";
  const chosen = requirement ? selectedElectives[groupKey] : null;
  useEffect(() => {
    setSearch("");
    setShowRules(false);
    setShowMore(false);
  }, [groupKey]);
  const filteredOptions = options.filter((option) =>
    `${codeOf(option)} ${option.title || ""}`
      .toLowerCase()
      .includes(search.trim().toLowerCase()),
  );
  const visibleOptions = filteredOptions.slice(
    0,
    showMore ? filteredOptions.length : 12,
  );
  return (
    <aside
      className="flow-visual-inspector"
      aria-label="Selected requirement or course details"
    >
      {!item ? (
        <div className="flow-visual-inspector-empty">
          <span className="flow-visual-inspector-icon" aria-hidden="true">
            ◈
          </span>
          <h2>Explore requirements</h2>
          <p>
            Select a course to see its details, or choose an elective
            requirement to try an option.
          </p>
          <p className="flow-v3-inspector-tip">
            Elective picks are temporary planning drafts. They are not
            registration or verified degree credits.
          </p>
        </div>
      ) : (
        <>
          <div className="flow-visual-inspector-heading">
            <div>
              <small>
                {requirement ? "ELECTIVE / REQUIREMENT" : "COURSE DETAILS"}
              </small>
              <h2>{itemHeading(item)}</h2>
              <p>{item.description || (!requirement ? item.title : "")}</p>
            </div>
            <button
              type="button"
              aria-label="Clear selection"
              onClick={onClear}
            >
              ×
            </button>
          </div>
          <div className="flow-visual-inspector-body">
            <div className="flow-v3-inspector-status">
              <span
                className={`flow-v3-status-dot flow-v3-status-dot--${statusOf(item)}`}
              />
              {STATUS_LABELS[statusOf(item)]}
              {gradeOf(item) ? ` · Grade ${gradeOf(item)}` : ""}
            </div>
            {!requirement && (
              <button
                type="button"
                className="flow-secondary-button"
                onClick={() => onInspectCourse(item)}
              >
                View full course details
              </button>
            )}
            {!requirement && item.comments ? (
              <p className="flow-v3-student-comments">{item.comments}</p>
            ) : null}
            {requirement ? (
              <>
                {item.includedSpecificCourses && (
                  <div className="flow-v51-rules">
                    <button
                      type="button"
                      className="flow-v51-rules-toggle"
                      aria-expanded={showRules}
                      onClick={() => setShowRules((value) => !value)}
                    >
                      {showRules ? "Hide" : "View"} included / excluded courses
                      ({item.includedSpecificCourses.length} included)
                    </button>
                    {showRules ? (
                      <>
                        <h3>Included</h3>
                        <h4>Specific courses</h4>
                        <ul>
                          {(item.includedSpecificCourses || []).map(
                            (course) => (
                              <li key={course.id}>
                                {codeOf(course)} — {course.title}
                              </li>
                            ),
                          )}
                        </ul>
                        <h3>Excluded</h3>
                        {item.excludedCourses?.length ? (
                          <ul>
                            {item.excludedCourses.map((course) => (
                              <li key={course.id}>
                                {codeOf(course)} — {course.title}
                              </li>
                            ))}
                          </ul>
                        ) : (
                          <p>No specific exclusions.</p>
                        )}
                      </>
                    ) : null}
                  </div>
                )}
                <h3>Choose an elective</h3>
                <p className="flow-visual-muted">
                  Only options explicitly supplied for this requirement are
                  shown. Choose a course and click Save Changes to save your
                  selection to your personal plan.
                </p>
                {chosen ? (
                  <div className="flow-v3-current-choice">
                    <strong>
                      Selected: {codeOf(chosen)} — {chosen.title}
                    </strong>
                    <button type="button" onClick={() => onRemove(groupKey)}>
                      Remove
                    </button>
                  </div>
                ) : null}
                <div className="flow-v51-save-row">
                  <button
                    type="button"
                    className="flow-v3-choose-btn flow-v51-save"
                    onClick={onSave}
                    disabled={saving || !hasUnsavedChanges}
                  >
                    {saving
                      ? "Saving…"
                      : hasUnsavedChanges
                        ? "Save Changes"
                        : "All changes saved"}
                  </button>
                  {hasUnsavedChanges ? (
                    <span role="status">
                      Unsaved selection — save before refreshing
                    </span>
                  ) : null}
                </div>
              </>
            ) : (
              <h3>Course information</h3>
            )}
            {options.length ? (
              <>
                <label className="flow-v5-search-label">
                  Search eligible courses
                  <ValidatedInput
                    type="search"
                    value={search}
                    onChange={(event) => {
                      setSearch(event.target.value);
                      setShowMore(false);
                    }}
                    placeholder="Course code or title"
                  />
                </label>
                <div
                  className="flow-v5-choice-scroll"
                  role="region"
                  tabIndex={0}
                  aria-label="Eligible courses; scroll to see more options"
                >
                  <ul className="flow-v3-choice-list">
                    {visibleOptions.map((option, index) => {
                      const code = codeOf(option);
                      const picked = chosen && codeOf(chosen) === code;
                      const duplicate = Boolean(
                        code && existingCodes.has(code) && !picked,
                      );
                      return (
                        <li
                          key={
                            option.id ?? option.courseId ?? `${code}-${index}`
                          }
                        >
                          <div>
                            <strong>{code || "Course option"}</strong>
                            <small>
                              {option.title || "No description supplied"}
                            </small>
                            <small>
                              {formatCredits(creditsOf(option))} credits
                            </small>
                          </div>
                          <div className="flow-v3-choice-actions">
                            <button
                              type="button"
                              onClick={() =>
                                onInspectCourse(
                                  item.demo
                                    ? { ...option, demo: true }
                                    : option,
                                )
                              }
                            >
                              Details
                            </button>
                            {requirement ? (
                              <button
                                type="button"
                                className="flow-v3-choose-btn"
                                disabled={duplicate || Boolean(picked)}
                                onClick={() =>
                                  onChoose(
                                    groupKey,
                                    item.demo
                                      ? { ...option, demo: true }
                                      : option,
                                  )
                                }
                              >
                                {picked
                                  ? "Selected"
                                  : duplicate
                                    ? "In plan"
                                    : "Choose"}
                              </button>
                            ) : null}
                          </div>
                        </li>
                      );
                    })}
                  </ul>
                </div>
                <p className="flow-v5-choice-hint">
                  Showing {visibleOptions.length} of {filteredOptions.length}{" "}
                  eligible courses.
                </p>
                {filteredOptions.length > visibleOptions.length ? (
                  <button
                    type="button"
                    className="flow-v51-more"
                    onClick={() => setShowMore(true)}
                  >
                    Show all {filteredOptions.length} matching courses
                  </button>
                ) : null}
              </>
            ) : (
              <p className="flow-visual-muted">
                No eligible course list has been supplied for this requirement.
              </p>
            )}
            {item.demo ? (
              <p className="flow-v3-demo-disclaimer">
                Sample elective choices are illustrations only; they are not
                confirmed {schoolRuntime ? "school" : "UB"} program
                requirements.
              </p>
            ) : null}
            {!requirement ? (
              <p className="flow-visual-helper">
                To add actual alternatives, the backend must supply a verified
                requirement group and eligibleCourses.
              </p>
            ) : null}
          </div>
        </>
      )}
    </aside>
  );
}

function Metrics({ program, result, allItems, planEntries, demoMode }) {
  const progress =
    result?.academicProgress ??
    result?.degreeProgress ??
    result?.progress ??
    {};
  const apiTarget = finiteNonNegative(
    progress.requiredCredits ??
      program.graduationCreditsRequired ??
      program.requiredCredits ??
      result?.graduationCreditsRequired,
  );
  const target = demoMode ? 120 : apiTarget;
  const demoCompleted = allItems.filter(
    (item) => !isRequirement(item) && statusOf(item) === "completed",
  );
  const actualCompleted = allItems.filter(
    (item) => !isRequirement(item) && statusOf(item) === "completed",
  );
  const seen = new Set();
  const mappedCompleted = actualCompleted.reduce((sum, item) => {
    const key = codeOf(item) || String(item.id);
    if (seen.has(key)) return sum;
    seen.add(key);
    return sum + (creditsOf(item) || 0);
  }, 0);
  // For the illustration: 28 additional, unmapped sample credits (not a transcript).
  const completed = demoMode
    ? mappedCompleted + 28
    : (finiteNonNegative(
        progress.earnedCredits ??
          progress.completedCredits ??
          result?.completedCredits,
      ) ?? (actualCompleted.length ? mappedCompleted : null));
  const gpa = gradePointAverage(
    demoMode ? demoCompleted : planEntries.filter((entry) => entry.gradeLocked),
  );
  const { percent: earnedPercent, remaining } = creditProgress(
    target,
    completed,
  );
  return (
    <section className="flow-v3-overview" aria-label="Degree progress overview">
      <div className="flow-v3-overview-top">
        <div>
          <p className="flow-v3-small-caps">DEGREE PROGRESS</p>
          <h2>{demoMode ? "Junior sample progress" : "Your Flow progress"}</h2>
          <p>
            {demoMode
              ? "Illustrative 120-credit goal · 28 additional sample credits are not shown on the 10-course layout."
              : `Only credits and grades recorded by Flow can be shown here. This is not an official ${schoolRuntime ? "university" : "UB"} degree audit.`}
          </p>
        </div>
        <span className="flow-v3-overview-tag">
          {demoMode ? "SAMPLE — NOT YOUR TRANSCRIPT" : "FLOW DATA"}
        </span>
      </div>
      <div
        className="flow-v3-progress-track"
        role="progressbar"
        aria-label="Completed credits toward graduation"
        aria-valuemin={0}
        aria-valuemax={target ?? 100}
        aria-valuenow={
          completed !== null && target !== null
            ? Math.min(completed, target)
            : undefined
        }
      >
        {earnedPercent !== null ? (
          <div style={{ width: `${earnedPercent}%` }} />
        ) : null}
      </div>
      <div className="flow-v3-progress-legend">
        {earnedPercent === null
          ? "Credit progress unavailable until curriculum credit requirements and completed credits are available"
          : `${Math.round(earnedPercent)}% of ${demoMode ? "sample credit target" : "required credits completed"}`}
      </div>
      <div className="flow-v3-stat-grid">
        <div>
          <small>Credits required</small>
          <strong>{formatCredits(target)}</strong>
          <span>
            {demoMode
              ? "Demo target"
              : target === null
                ? "Requirement credits incomplete"
                : "Courses + automatic requirement minimums"}
          </span>
        </div>
        <div>
          <small>Credits completed</small>
          <strong>{formatCredits(completed)}</strong>
          <span>
            {demoMode
              ? "Sample: mapped + 28 extra"
              : completed === null
                ? "No completed-credit data"
                : "Flow-recorded"}
          </span>
        </div>
        <div>
          <small>Credits remaining</small>
          <strong>{formatCredits(remaining)}</strong>
          <span>
            {demoMode ? "Example only" : "Estimate from Flow credits"}
          </span>
        </div>
        <div>
          <small>Recorded GPA</small>
          <strong>{gpa ?? "—"}</strong>
          <span>
            {demoMode
              ? "Sample grades only"
              : gpa
                ? "Advisor-finalized grades"
                : "No finalized GPA grades"}
          </span>
        </div>
      </div>
    </section>
  );
}

export default function StudentFlowsheet() {
  const [result, setResult] = useState(null);
  const [planEntries, setPlanEntries] = useState([]);
  const [planToken, setPlanToken] = useState("");
  // A valid default is available immediately; students may change the cohort later.
  // Saved to student_flowsheet_preferences when Save Changes succeeds.
  const [startYear, setStartYear] = useState(() =>
    String(new Date().getFullYear()),
  );
  const [admissionTerm, setAdmissionTerm] = useState("Fall");
  const [cohortTouched, setCohortTouched] = useState(false);
  const [savingMove, setSavingMove] = useState(false);
  // A drop is only a local preview. The Save button commits ALL moves together.
  const [pendingMoves, setPendingMoves] = useState({});
  const [savedCohort, setSavedCohort] = useState(null);
  const [moveMessage, setMoveMessage] = useState("");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);

  const [selectedElectives, setSelectedElectives] = useState({});
  const [savedElectives, setSavedElectives] = useState({});
  const [requisiteRules, setRequisiteRules] = useState({});
  const [requisitesAvailable, setRequisitesAvailable] = useState(false);
  const [selectionKey, setSelectionKey] = useState(null);
  const [dialogCourse, setDialogCourse] = useState(null);
  const [curriculumExpanded, setCurriculumExpanded] = useState(false);
  const [curriculumOpen, setCurriculumOpen] = useState(true);
  const curriculumPanel = useRef(null);
  useEffect(() => {
    if (selectionKey)
      curriculumPanel.current?.scrollIntoView({ block: "nearest" });
  }, [selectionKey]);
  const closeDialog = useCallback(() => setDialogCourse(null), []);

  useEffect(() => {
    const controller = new AbortController();
    async function load() {
      try {
        setError("");
        setLoading(true);
        const data = await requestApi(
          "controllers/student-flowsheet/student-flowsheet.php",
          {
            signal: controller.signal,
          },
        );
        const plan = await loadDegreePlan(controller.signal);
        const settings = await requestApi(
          "controllers/student-flowsheet/save.php",
          {
            signal: controller.signal,
          },
        );
        if (!controller.signal.aborted) {
          setResult(data);
          setRequisiteRules(data.requisiteRules || {});
          setRequisitesAvailable(Boolean(data.requisiteRulesAvailable));
          const initial = {};
          for (const group of data.requirementGroups || []) {
            const selectedId = data.selectedRequirements?.[String(group.id)];
            const option = group.eligibleCourses?.find(
              (c) => Number(c.id) === Number(selectedId),
            );
            if (option) initial[String(group.id)] = option;
          }
          setSelectedElectives(initial);
          setSavedElectives(initial);
          setPlanEntries(plan.entries);
          setPlanToken(plan.csrfToken);
          if (settings.admissionTerm && settings.admissionYear) {
            setAdmissionTerm(settings.admissionTerm);
            setStartYear(String(settings.admissionYear));
            setSavedCohort({
              term: settings.admissionTerm,
              year: Number(settings.admissionYear),
            });
            setCohortTouched(true);
          }
        }
      } catch (err) {
        if (!controller.signal.aborted)
          setError(err?.message || "Unable to load your flowsheet.");
      } finally {
        if (!controller.signal.aborted) setLoading(false);
      }
    }
    load();
    return () => controller.abort();
  }, []);

  // Admission year is not the program catalog year. Dragging is never gated on typing it.
  // Infer a usable initial year from an existing personal plan, when available.
  const validStartYear =
    /^\d{4}$/.test(startYear) &&
    (Number(startYear) >= 2016 || savedCohort?.year === Number(startYear)) &&
    Number(startYear) <= 2196;
  useEffect(() => {
    if (cohortTouched || !planEntries.length) return;
    const dated = planEntries.filter(
      (entry) =>
        ["Fall", "Spring"].includes(entry.term) &&
        Number.isInteger(Number(entry.year)),
    );
    if (!dated.length) return;
    const earliest = dated.reduce((a, b) =>
      Number(a.year) < Number(b.year) ||
      (Number(a.year) === Number(b.year) && a.term === "Spring")
        ? a
        : b,
    );
    setStartYear(String(earliest.year));
    setAdmissionTerm(earliest.term);
  }, [planEntries, cohortTouched]);
  const cohortDirty = savedCohort
    ? savedCohort.term !== admissionTerm ||
      savedCohort.year !== Number(startYear)
    : cohortTouched;
  const electiveChanges = useMemo(() => {
    const changes = {};
    for (const key of new Set([
      ...Object.keys(selectedElectives),
      ...Object.keys(savedElectives),
    ])) {
      const before = savedElectives[key]?.id ?? null;
      const after = selectedElectives[key]?.id ?? null;
      if (before !== after) changes[key] = after;
    }
    return changes;
  }, [selectedElectives, savedElectives]);
  const hasUnsavedChanges =
    Object.keys(pendingMoves).length > 0 ||
    cohortDirty ||
    Object.keys(electiveChanges).length > 0;
  const canSave =
    !savingMove &&
    validStartYear &&
    Boolean(planToken) &&
    (hasUnsavedChanges || !savedCohort);
  useEffect(() => {
    if (!hasUnsavedChanges) return undefined;
    function warnBeforeUnload(event) {
      event.preventDefault();
      event.returnValue = "";
    }
    window.addEventListener("beforeunload", warnBeforeUnload);
    return () => window.removeEventListener("beforeunload", warnBeforeUnload);
  }, [hasUnsavedChanges]);

  const termDefinitions = useMemo(
    () =>
      admissionTerm === "Fall"
        ? FALL_TERM_DEFINITIONS
        : YEARS.flatMap((yearLabel, yearIndex) =>
            ["Spring", "Fall"].map((semester) => ({
              key: `year-${yearIndex + 1}-${semester.toLowerCase()}`,
              yearLabel,
              yearNumber: yearIndex + 1,
              semester,
            })),
          ),
    [admissionTerm],
  );
  const planById = useMemo(
    () => new Map(planEntries.map((entry) => [Number(entry.id), entry])),
    [planEntries],
  );
  const displayedPlanById = useMemo(() => {
    const entries = new Map(planById);
    if (!validStartYear) return entries;
    for (const move of Object.values(pendingMoves)) {
      const previous = entries.get(move.id);
      const calendarYear =
        Number(startYear) +
        move.yearNumber -
        (admissionTerm === "Fall" ? (move.semester === "Fall" ? 1 : 0) : 1);
      entries.set(move.id, {
        ...(previous || {}),
        id: move.id,
        term: move.semester,
        year: calendarYear,
        status: previous?.status || "planned",
        grade: previous?.grade || "",
        comments: previous?.comments || "",
      });
    }
    return entries;
  }, [planById, pendingMoves, startYear, admissionTerm, validStartYear]);
  const apiTerms = result?.terms || [];
  const electiveGroups = useMemo(
    () => normalizeElectiveGroups(result),
    [result],
  );
  const slottedCourseIds = useMemo(
    () => requirementCourseIds(selectedElectives, savedElectives),
    [selectedElectives, savedElectives],
  );
  const preparedTerms = useMemo(() => {
    const lookup = new Map(apiTerms.map((term) => [term.key, term]));
    const combined = termDefinitions.map((definition) => ({
      ...definition,
      courses: (lookup.get(definition.key)?.courses || [])
        .filter((course) => {
          if (slottedCourseIds.has(Number(course.id))) return false;
          const personal = displayedPlanById.get(Number(course.id));
          if (!personal || !validStartYear) return true;
          const plannedKey = termKeyForPlan(
            personal,
            Number(startYear),
            admissionTerm,
          );
          return plannedKey === definition.key;
        })
        .map((course) => {
          const code = codeOf(course).toUpperCase();
          const personal = displayedPlanById.get(Number(course.id));
          return personal
            ? {
                ...course,
                status: personal.status,
                grade: personal.grade,
                gradeLocked: personal.gradeLocked,
                credits: personal.credits,
                comments: personal.comments,
                scheduled: true,
                termLabel: personal.term,
                academicYear: personal.year,
              }
            : course;
        }),
    }));
    const byKey = new Map(combined.map((term) => [term.key, term]));
    if (validStartYear) {
      for (const entry of displayedPlanById.values()) {
        if (slottedCourseIds.has(Number(entry.id))) continue;
        const key = termKeyForPlan(entry, Number(startYear), admissionTerm);
        if (!byKey.has(key)) continue;
        const target = byKey.get(key);
        if (
          !target.courses.some(
            (course) => Number(course.id) === Number(entry.id),
          )
        ) {
          const original = apiTerms
            .flatMap((term) => term.courses || [])
            .find((course) => Number(course.id) === Number(entry.id));
          target.courses.push({
            ...original,
            ...entry,
            description: entry.description || original?.description || "",
            courseCode: entry.courseCode || original?.courseCode,
            status: entry.status,
            scheduled: true,
          });
        }
      }
    }
    electiveGroups.forEach((group) => {
      const groupKey = String(
        group.id ?? group.requirementId ?? itemHeading(group),
      );
      const chosen = selectedElectives[groupKey];
      const personal = chosen && displayedPlanById.get(Number(chosen.id));
      const key =
        personal && validStartYear
          ? termKeyForPlan(personal, Number(startYear), admissionTerm)
          : getTermKey(group);
      if (!byKey.has(key)) return;
      byKey
        .get(key)
        .courses.push(requirementSlot(group, chosen, displayedPlanById));
    });
    return combined;
  }, [
    apiTerms,
    slottedCourseIds,
    electiveGroups,
    selectedElectives,
    displayedPlanById,
    startYear,
    validStartYear,
    admissionTerm,
    termDefinitions,
  ]);

  // Forecast required courses even before the student has saved their initial cohort.
  // The selected degree-plan entries take precedence over the advisor snapshot.
  const prerequisiteWarnings = useMemo(() => {
    if (!validStartYear || !requisitesAvailable) return [];
    const byId = new Map(
      [...displayedPlanById.values()].map((course) => [
        Number(course.id),
        course,
      ]),
    );
    for (const term of apiTerms) {
      for (const course of term.courses || []) {
        if (isRequirement(course) || byId.has(Number(course.id))) continue;
        const year = studentRequirementCalendarYear(
          Number(startYear),
          admissionTerm,
          term.yearNumber,
          term.semester,
        );
        if (year !== null)
          byId.set(Number(course.id), {
            ...course,
            year,
            term: term.semester,
            status: "planned",
          });
      }
    }
    return evaluateStudentPlanRequisites(
      [...byId.values()],
      requisiteRules,
      electiveGroups,
      selectedElectives,
      Number(startYear),
      admissionTerm,
    );
  }, [
    displayedPlanById,
    apiTerms,
    requisiteRules,
    electiveGroups,
    selectedElectives,
    startYear,
    admissionTerm,
    validStartYear,
    requisitesAvailable,
  ]);

  // Scheduled courses use calendar dates, even when outside the four-year grid.
  const extraTerms = useMemo(() => {
    const unscheduled = apiTerms
      .filter(
        (term) => !termDefinitions.some((defined) => defined.key === term.key),
      )
      .map((term) => ({
        ...term,
        courses: (term.courses || []).filter(
          (course) => !displayedPlanById.has(Number(course.id)),
        ),
      }))
      .filter((term) => term.courses.length > 0);
    if (!validStartYear) return unscheduled;
    return [
      ...unscheduled,
      ...outsidePlanTerms(
        apiTerms,
        displayedPlanById,
        Number(startYear),
        admissionTerm,
      ),
    ];
  }, [
    apiTerms,
    displayedPlanById,
    startYear,
    validStartYear,
    admissionTerm,
    termDefinitions,
  ]);
  const unplacedElectives = useMemo(
    () =>
      electiveGroups
        .filter((group) => {
          const groupKey = String(
            group.id ?? group.requirementId ?? itemHeading(group),
          );
          const chosen = selectedElectives[groupKey];
          const personal = chosen && displayedPlanById.get(Number(chosen.id));
          const key =
            personal && validStartYear
              ? termKeyForPlan(personal, Number(startYear), admissionTerm)
              : getTermKey(group);
          return !termDefinitions.some((term) => term.key === key);
        })
        .map((group) => {
          const key = String(
            group.id ?? group.requirementId ?? itemHeading(group),
          );
          const chosen = selectedElectives[key];
          return requirementSlot(group, chosen, displayedPlanById);
        }),
    [
      electiveGroups,
      selectedElectives,
      displayedPlanById,
      validStartYear,
      startYear,
      admissionTerm,
      termDefinitions,
    ],
  );
  const allMappedItems = useMemo(
    () => [
      ...preparedTerms.flatMap((term) => term.courses),
      ...extraTerms.flatMap((term) => term.courses || []),
      ...unplacedElectives,
    ],
    [preparedTerms, extraTerms, unplacedElectives],
  );
  const activeSelection = useMemo(
    () =>
      allMappedItems.find(
        (item) =>
          String(item.id ?? item.requirementId ?? itemHeading(item)) ===
          selectionKey,
      ) || null,
    [allMappedItems, selectionKey],
  );
  const existingCodes = useMemo(() => {
    const codes = new Set();
    Object.values(selectedElectives).forEach((option) => {
      if (codeOf(option)) codes.add(codeOf(option));
    });
    return codes;
  }, [selectedElectives]);

  function selectItem(item) {
    setSelectionKey(String(item.id ?? item.requirementId ?? itemHeading(item)));
    if (!isRequirement(item)) setCurriculumOpen(true);
  }

  function chooseElective(groupKey, option) {
    setSelectedElectives((previous) => ({ ...previous, [groupKey]: option }));
  }

  function removeElective(groupKey) {
    setSelectedElectives((previous) => {
      const next = { ...previous };
      delete next[groupKey];
      return next;
    });
  }

  function beginDrag(event, item) {
    if (
      item.gradeLocked ||
      isRequirement(item) ||
      !Number.isSafeInteger(Number(item.id)) ||
      Number(item.id) <= 0
    ) {
      event.preventDefault();
      return;
    }
    event.dataTransfer.effectAllowed = "move";
    event.dataTransfer.setData("text/plain", String(item.id));
  }

  function dropCourse(event, destination) {
    event.preventDefault();
    if (savingMove) return;
    if (!validStartYear) {
      setMoveMessage(
        "Choose a valid admission year before saving your changes.",
      );
      return;
    }
    const id = Number(event.dataTransfer.getData("text/plain"));
    if (!Number.isSafeInteger(id) || id <= 0) return;
    const original = planById.get(id);
    const visible = apiTerms
      .flatMap((term) => term.courses || [])
      .find((course) => Number(course.id) === id);
    if (
      (!original && !visible) ||
      original?.gradeLocked ||
      visible?.gradeLocked
    )
      return;
    const move = {
      id,
      yearNumber: destination.yearNumber,
      semester: destination.semester,
    };
    setPendingMoves((previous) => ({ ...previous, [id]: move }));
    setMoveMessage(
      "Unsaved changes. Click Save Changes to keep this course placement after refreshing.",
    );
  }

  async function saveChanges() {
    if (!canSave) return;
    setSavingMove(true);
    setMoveMessage("");
    try {
      // The backend validates identity/CSRF and writes both the cohort settings
      // and all moves in a single MySQL transaction. Grades/notes stay untouched.
      const response = await requestApi(
        "controllers/student-flowsheet/save.php",
        {
          method: "POST",
          headers: { "X-CSRF-Token": planToken },
          fields: {
            admissionTerm,
            admissionYear: String(startYear),
            moves: JSON.stringify(Object.values(pendingMoves)),
            choices: JSON.stringify(electiveChanges),
          },
        },
      );
      if (
        !response.success ||
        !Array.isArray(response.entries) ||
        typeof response.csrfToken !== "string"
      ) {
        throw new Error("The server did not confirm your changes were saved.");
      }
      setPlanEntries(response.entries);
      setPlanToken(response.csrfToken);
      setSavedCohort({ term: admissionTerm, year: Number(startYear) });
      setCohortTouched(true);
      setPendingMoves({});
      if (Object.keys(electiveChanges).length) {
        if (
          !response.selectedRequirements ||
          typeof response.selectedRequirements !== "object"
        ) {
          throw new Error(
            "Server did not return saved pathway selections. Backend V5 may not be deployed.",
          );
        }
        for (const [key, id] of Object.entries(electiveChanges)) {
          const actual = response.selectedRequirements[key] ?? null;
          if (
            (actual === null ? null : Number(actual)) !==
            (id === null ? null : Number(id))
          ) {
            throw new Error(
              `Server did not confirm pathway ${key}. Check backend deployment and database migration 024.`,
            );
          }
        }
      }
      setSavedElectives({ ...selectedElectives });
      setMoveMessage(
        "Saved! Your semester moves and requirement choices are stored in Flow.",
      );
      // Reload the frozen published template after the first cohort save so a
      // newly selected Spring intake immediately shows Spring requirements.
      try {
        const fresh = await requestApi(
          "controllers/student-flowsheet/student-flowsheet.php",
        );
        setResult(fresh);
        setRequisiteRules(fresh.requisiteRules || {});
        setRequisitesAvailable(Boolean(fresh.requisiteRulesAvailable));
        const next = {};
        for (const group of fresh.requirementGroups || []) {
          const chosenId = fresh.selectedRequirements?.[String(group.id)];
          const course = group.eligibleCourses?.find(
            (c) => Number(c.id) === Number(chosenId),
          );
          if (course) next[String(group.id)] = course;
        }
        setSelectedElectives(next);
        setSavedElectives(next);
      } catch {
        setMoveMessage(
          "Saved successfully. Refresh the page to display your admission requirements.",
        );
      }
    } catch (error) {
      setMoveMessage(
        `Save failed: ${error?.message || "Unknown error"}. Your unsaved moves are still shown here; do not refresh.`,
      );
    } finally {
      setSavingMove(false);
    }
  }

  function discardChanges() {
    if (savingMove) return;
    setPendingMoves({});
    setSelectedElectives({ ...savedElectives });
    if (savedCohort) {
      setStartYear(String(savedCohort.year));
      setAdmissionTerm(savedCohort.term);
      setCohortTouched(true);
    } else {
      const dated = planEntries.filter(
        (entry) =>
          ["Fall", "Spring"].includes(entry.term) &&
          Number.isInteger(Number(entry.year)),
      );
      if (dated.length) {
        const earliest = dated.reduce((a, b) =>
          Number(a.year) < Number(b.year) ||
          (Number(a.year) === Number(b.year) && a.term === "Spring")
            ? a
            : b,
        );
        setStartYear(String(earliest.year));
        setAdmissionTerm(earliest.term);
      } else {
        setStartYear(String(new Date().getFullYear()));
        setAdmissionTerm("Fall");
      }
      setCohortTouched(false);
    }
    setMoveMessage("Unsaved course moves discarded.");
  }

  const program = result?.program;
  return (
    <>
      <StudentHeader active="flowsheet" />
      <main id="main-content" className="flow-visual-page" tabIndex={-1}>
        {loading ? <p role="status">Loading your flowsheet…</p> : null}
        {error ? (
          <div role="alert" className="flow-visual-alert">
            {error}
          </div>
        ) : null}
        {!loading && !error && !program ? (
          <div className="flow-visual-alert">
            <h1>Your Flowsheet</h1>
            <p>
              No matching degree program was found for your registered major and
              catalog year.
            </p>
            <p>
              Please ask an advisor to verify your Flow degree-program mapping.
            </p>
          </div>
        ) : null}
        {!loading && !error && program ? (
          <>
            <header className="flow-visual-page-header">
              <div>
                <p className="flow-visual-eyebrow">FLOW · DEGREE PLANNING</p>
                <h1>
                  {program.name} <span>{program.degreeType}</span>
                </h1>
                <p>
                  Catalog {program.catalogYear} · First Year through Fourth Year
                  ·{" "}
                  {program.source === "uploaded"
                    ? "Uploaded catalog in MySQL"
                    : "Advisor-managed program"}
                </p>
              </div>
              <div className="flow-visual-metrics">
                <div>
                  <strong>{result.requirementCount ?? "—"}</strong>
                  <small>Mapped courses</small>
                </div>
                <div>
                  <strong>
                    {formatCredits(finiteNonNegative(program.totalCredits))}
                  </strong>
                  <small>Mapped credits (not degree minimum)</small>
                </div>
              </div>
            </header>

            <div className="flow-student-drag-controls">
              <CalendarEstimateNotice active={hasUnsavedChanges} />
              <h2>Admission Details</h2>
              <div className="flow-admission-fields">
                <div className="flow-admission-field">
                  <label htmlFor="flow-admission-term">
                    Admission semester
                  </label>
                  <select
                    id="flow-admission-term"
                    value={admissionTerm}
                    onChange={(event) => {
                      setAdmissionTerm(event.target.value);
                      setCohortTouched(true);
                    }}
                  >
                    <option value="Fall">Fall</option>
                    <option value="Spring">Spring</option>
                  </select>
                </div>
                <div className="flow-admission-field">
                  <label htmlFor="flow-admission-year">Admission year</label>
                  <ValidatedInput
                    legacyValue={savedCohort?.year}
                    id="flow-admission-year"
                    type="number"
                    calendarYear
                    min={
                      savedCohort?.year === Number(startYear) &&
                      Number(startYear) < 2016
                        ? startYear
                        : 2016
                    }
                    max="2196"
                    value={startYear}
                    onChange={(event) => {
                      setStartYear(event.target.value);
                      setCohortTouched(true);
                    }}
                  />
                </div>
              </div>
              <p className="flow-v4-instructions">
                The degree curriculum is frozen when you first save an admission
                term. If you need to switch the curriculum from Fall to Spring
                later, contact your advisor.
              </p>
              <p className="flow-v4-instructions">
                Drag a course card to preview a different Fall or Spring
                semester. Then click <strong>Save Changes</strong>. Admission
                semester/year are saved in Flow planning preferences (the
                current Student Profile has no admission fields); moved courses
                are saved to your Degree Plan. Grades and comments remain
                unchanged. Courses uploaded without a matching Course Catalog ID
                cannot yet be moved.
              </p>
              <div className="flow-v4-save-row">
                <button
                  type="button"
                  className="flow-v4-save-button"
                  disabled={!canSave}
                  onClick={saveChanges}
                >
                  {savingMove ? "Saving…" : "Save Changes"}
                </button>
                <button
                  type="button"
                  className="flow-v4-discard-button"
                  disabled={savingMove || !hasUnsavedChanges}
                  onClick={discardChanges}
                >
                  Discard Changes
                </button>
                <strong
                  className={
                    hasUnsavedChanges ? "flow-v4-unsaved" : "flow-v4-saved"
                  }
                  role="status"
                >
                  {savingMove
                    ? "Saving to Flow…"
                    : hasUnsavedChanges
                      ? `${Object.keys(pendingMoves).length} course move(s), ${Object.keys(electiveChanges).length} requirement choice(s) pending · Unsaved changes`
                      : savedCohort
                        ? "All changes saved"
                        : "Admission details have not been saved"}
                </strong>
              </div>
              <a href="#/degree-plan">
                View grades and comments in Degree Plan
              </a>
              {moveMessage ? (
                <p className="flow-v4-save-message" role="status">
                  {moveMessage}
                </p>
              ) : null}
            </div>

            <Metrics
              program={program}
              result={result}
              allItems={allMappedItems}
              planEntries={planEntries}
              demoMode={false}
            />

            <div className="flow-visual-demo-note" role="note">
              <strong>
                Partial degree catalog — not an official{" "}
                {schoolRuntime ? "university" : "UB"} audit.
              </strong>{" "}
              Requirements come from your program; course grades and notes come
              from your personal Flow Degree Plan.
            </div>

            <div className="flow-visual-layout">
              <div className="flow-visual-main-column">
                <div
                  className="flow-visual-scroll"
                  role="region"
                  tabIndex={0}
                  aria-label="Four-year eight-semester flowsheet; scroll horizontally to see all semesters"
                >
                  <div className="flow-visual-grid">
                    {YEARS.map((year) => (
                      <div key={year} className="flow-visual-year-heading">
                        {year}
                      </div>
                    ))}
                    {preparedTerms.map((term) => (
                      <div
                        key={`${term.key}-semester`}
                        className="flow-visual-semester-heading"
                      >
                        {term.semester}
                      </div>
                    ))}
                    {preparedTerms.map((term) => (
                      <div
                        key={`${term.key}-units`}
                        className="flow-visual-units-heading"
                      >
                        Mapped: {formatCredits(mappedCredits(term.courses))} cr
                      </div>
                    ))}
                    {preparedTerms.map((term) => (
                      <section
                        key={term.key}
                        className="flow-visual-term"
                        aria-label={`${term.yearLabel} ${term.semester}`}
                        onDragOver={(event) => {
                          event.preventDefault();
                        }}
                        onDrop={(event) => dropCourse(event, term)}
                      >
                        {term.courses.length ? (
                          term.courses.map((item, index) => (
                            <CourseTile
                              key={`${term.key}-${item.id ?? index}`}
                              item={item}
                              selected={activeSelection === item}
                              onSelect={selectItem}
                              draggable={
                                !savingMove &&
                                !item.gradeLocked &&
                                !isRequirement(item) &&
                                Number.isSafeInteger(Number(item.id)) &&
                                Number(item.id) > 0
                              }
                              onDragStart={beginDrag}
                            />
                          ))
                        ) : (
                          <div className="flow-visual-empty">
                            No mapped courses yet
                          </div>
                        )}
                      </section>
                    ))}
                  </div>
                </div>
                {unplacedElectives.length ? (
                  <section
                    className="flow-visual-extra"
                    aria-label="Unplaced elective requirements"
                  >
                    <h2>Other elective requirements</h2>
                    <div className="flow-visual-extra-cards">
                      {unplacedElectives.map((item, index) => (
                        <CourseTile
                          key={item.id ?? index}
                          item={item}
                          selected={activeSelection === item}
                          onSelect={selectItem}
                        />
                      ))}
                    </div>
                  </section>
                ) : null}
                {extraTerms.map((term) => (
                  <section key={term.key} className="flow-visual-extra">
                    <h2>{term.label}</h2>
                    <div className="flow-visual-extra-cards">
                      {(term.courses || [])
                        .filter(
                          (item) => !slottedCourseIds.has(Number(item.id)),
                        )
                        .map((item, index) => (
                          <CourseTile
                            key={`${term.key}-${item.id ?? index}`}
                            item={item}
                            selected={activeSelection === item}
                            onSelect={selectItem}
                          />
                        ))}
                    </div>
                  </section>
                ))}
                <FlowsheetColorKey />
              </div>
              <RequirementInspector
                item={activeSelection}
                selectedElectives={selectedElectives}
                existingCodes={existingCodes}
                onChoose={chooseElective}
                onRemove={removeElective}
                onInspectCourse={setDialogCourse}
                onClear={() => setSelectionKey(null)}
                onSave={saveChanges}
                saving={savingMove}
                hasUnsavedChanges={hasUnsavedChanges}
              />
            </div>
            {activeSelection && !isRequirement(activeSelection) && (
              <section
                ref={curriculumPanel}
                className="flow-curriculum-panel"
                aria-labelledby="flow-curriculum-heading"
              >
                <div className="flow-curriculum-panel-heading">
                  <div>
                    <h2 id="flow-curriculum-heading">
                      Course connections · {codeOf(activeSelection)}
                    </h2>
                    <p>
                      {program.name} · Catalog {program.catalogYear}
                    </p>
                  </div>
                  <div>
                    <button
                      type="button"
                      aria-expanded={curriculumExpanded}
                      onClick={() => {
                        setCurriculumOpen(true);
                        setCurriculumExpanded((value) => !value);
                      }}
                    >
                      {curriculumExpanded
                        ? "Compact view"
                        : "Expand curriculum view"}
                    </button>
                    <button
                      type="button"
                      aria-expanded={curriculumOpen}
                      aria-controls="flow-curriculum-content"
                      onClick={() => setCurriculumOpen((value) => !value)}
                    >
                      {curriculumOpen ? "Hide connections" : "Show connections"}
                    </button>
                  </div>
                </div>
                {curriculumOpen && (
                  <div id="flow-curriculum-content">
                    {program.id ? (
                      <Curriculum
                        embedded
                        programId={program.id}
                        courseCode={codeOf(activeSelection)}
                        expanded={curriculumExpanded}
                      />
                    ) : (
                      <p role="status">
                        This flowsheet has no shared degree-program mapping. Ask
                        your advisor to link it before exploring connections.
                      </p>
                    )}
                  </div>
                )}
              </section>
            )}
            <details
              className="flow-v5-requisites"
              aria-label="Prerequisite planning review"
            >
              <summary className="flow-v5-requisites-summary">
                <span className="flow-v5-requisites-title">
                  Prerequisite &amp; grade check
                </span>
                <span className="flow-v5-requisites-count">
                  {!requisitesAvailable
                    ? "Catalog rules unavailable"
                    : prerequisiteWarnings.length
                      ? `${prerequisiteWarnings.length} course(s) to review`
                      : "No flagged conflicts"}
                </span>
              </summary>
              <div className="flow-v5-requisites-content">
                <p>
                  Based on Flow catalog rules and your reported plan. Planned
                  courses are not confirmed prerequisites. Advisor approval,
                  transfer credit, standing, and exceptions are not verified.
                </p>
                {!requisitesAvailable ? (
                  <p role="status">
                    Catalog requisite rules are not available on this database.
                    Migration 021 may be missing.
                  </p>
                ) : prerequisiteWarnings.length ? (
                  <>
                    <ul>
                      {prerequisiteWarnings
                        .slice(0, 30)
                        .map((warning, index) => (
                          <li key={`${warning.id}-${index}`}>
                            <strong>{warning.courseCode}</strong>
                            <ul>
                              {warning.messages.map((message, i) => (
                                <li key={i}>{message}</li>
                              ))}
                            </ul>
                            {warning.sourceUrl.startsWith("https://") ? (
                              <a
                                href={warning.sourceUrl}
                                target="_blank"
                                rel="noopener noreferrer"
                              >
                                Reviewed catalog source
                              </a>
                            ) : null}
                          </li>
                        ))}
                    </ul>
                    {prerequisiteWarnings.length > 30 ? (
                      <p>Showing the first 30 warnings.</p>
                    ) : null}
                  </>
                ) : (
                  <p>
                    No conflicts detected in the currently loaded structured
                    rules. This does not guarantee eligibility.
                  </p>
                )}
              </div>
            </details>
          </>
        ) : null}
      </main>
      <CourseDetailsDialog course={dialogCourse} onClose={closeDialog} />
    </>
  );
}
