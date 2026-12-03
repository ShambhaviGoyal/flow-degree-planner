import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React, { useEffect, useMemo, useRef, useState } from "react";
import AppNavbar from "../../components/AppNavbar.jsx";
import { requestApi } from "../../lib/api.js";
import { graphView, graphConnections, timingLabel } from "./graph.js";
import { requisiteReviewMessage } from "./requisiteStatus.js";

const endpoint = "controllers/curriculum/view.php";
const membershipLabel = {
  required: "Program course",
  option: "Elective option",
  prerequisite: "Outside program",
};

export default function Curriculum({
  embedded = false,
  programId: boundProgramId,
  courseCode = "",
  expanded = false,
}) {
  const [programs, setPrograms] = useState(null);
  const [programId, setProgramId] = useState(() =>
    boundProgramId ? String(boundProgramId) : "",
  );
  const [graph, setGraph] = useState(null);
  const [selected, setSelected] = useState("");
  const [search, setSearch] = useState("");
  const [overview, setOverview] = useState(false);
  const [role, setRole] = useState("student");
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);
  const [retry, setRetry] = useState(0);
  const selectedNode = useRef(null);
  useEffect(() => {
    if (embedded) return;
    const controller = new AbortController();
    requestApi("controllers/auth/session.php", { signal: controller.signal })
      .then((data) =>
        setRole(data.user.role === "student" ? "student" : "advisor"),
      )
      .catch(() => {});
    return () => controller.abort();
  }, [embedded]);
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError("");
    setGraph(null);
    setSelected("");
    setSearch("");
    setOverview(false);
    requestApi(
      programId
        ? `${endpoint}?programId=${encodeURIComponent(programId)}`
        : endpoint,
      { signal: controller.signal },
    )
      .then((data) => {
        if (controller.signal.aborted) return;
        if (!programId) {
          setPrograms(data.programs);
          setProgramId(data.programs[0] ? String(data.programs[0].id) : "");
        } else {
          setGraph(data);
          setSelected(
            data.nodes.find((node) => node.membership === "required")?.code ||
              data.nodes[0]?.code ||
              "",
          );
        }
      })
      .catch((err) => {
        if (!controller.signal.aborted) setError(err.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [programId, retry]);
  useEffect(() => {
    if (boundProgramId) setProgramId(String(boundProgramId));
  }, [boundProgramId]);
  useEffect(() => {
    if (graph && courseCode) {
      setSelected(courseCode);
      setOverview(false);
    }
  }, [graph, courseCode]);
  const Content = embedded ? "section" : "main";
  const view = useMemo(
    () => (graph ? graphView(graph, selected, overview) : null),
    [graph, selected, overview],
  );
  const routes = useMemo(() => (view ? graphConnections(view) : null), [view]);
  const [inspectedCode, setInspectedCode] = useState(null);
  const highlightedCode = inspectedCode || selected;
  const current = graph?.nodes.find((node) => node.code === selected);
  const reviewMessage = requisiteReviewMessage(current);
  const matches =
    graph?.nodes.filter((node) =>
      `${node.code} ${node.course?.title || ""}`
        .toLowerCase()
        .includes(search.trim().toLowerCase()),
    ) || [];
  useEffect(() => {
    const node = selectedNode.current;
    const container = node?.closest(".curriculum-graph-scroll");
    if (container)
      container.scrollTo({
        left: Math.max(
          0,
          node.offsetLeft - (container.clientWidth - node.offsetWidth) / 2,
        ),
        top: Math.max(
          0,
          node.offsetTop - (container.clientHeight - node.offsetHeight) / 2,
        ),
      });
  }, [selected, overview]);
  function focusCourse(code) {
    setSelected(code);
    setOverview(false);
  }
  return (
    <div
      className={`curriculum-page ${embedded ? "curriculum-embedded" : ""} ${expanded ? "is-expanded" : ""}`}
    >
      {!embedded && <AppNavbar role={role} active="curriculum" />}
      <Content
        id={embedded ? undefined : "main-content"}
        tabIndex={-1}
        className="curriculum-main"
      >
        {!embedded && (
          <header className="curriculum-heading">
            <span className="curriculum-eyebrow">THE BIG PICTURE</span>
            <h1>Explore your curriculum</h1>
            <p>
              Choose a degree program. Follow what comes before a course—and
              what it opens up next.
            </p>
          </header>
        )}
        <section
          className="curriculum-toolbar"
          aria-label="Curriculum controls"
        >
          {!embedded && (
            <label>
              Degree program & catalog year
              <select
                value={programId}
                disabled={!programs?.length}
                onChange={(event) => setProgramId(event.target.value)}
              >
                <option value="" disabled>
                  Select a degree program
                </option>
                {programs?.map((program) => (
                  <option key={program.id} value={program.id}>
                    {program.name} · {program.degreeType} · {program.year}
                  </option>
                ))}
              </select>
            </label>
          )}
          <label>
            Find a course
            <ValidatedInput
              type="search"
              value={search}
              onChange={(event) => setSearch(event.target.value)}
              placeholder="Course code or title"
              disabled={!graph}
            />
          </label>
        </section>
        {embedded && (
          <p className="curriculum-muted">
            Connections use the current published curriculum. Your saved
            flowsheet may reflect an earlier program version.
          </p>
        )}
        {!loading &&
          graph &&
          courseCode &&
          !graph.nodes.some((node) => node.code === courseCode) && (
            <p role="status">
              {courseCode} is not present in the current published curriculum.
              Select another course or view the entire curriculum.
            </p>
          )}
        {loading && <p role="status">Loading curriculum…</p>}
        {error && (
          <div role="alert" className="curriculum-notice">
            {error}{" "}
            <button onClick={() => setRetry((value) => value + 1)}>
              Retry
            </button>
          </div>
        )}
        {!loading && !error && programs?.length === 0 && (
          <p>No published degree programs are available yet.</p>
        )}
        {!loading && graph?.nodes.length === 0 && (
          <p>This degree program has no courses or elective choices yet.</p>
        )}
        {!loading && !error && graph?.nodes.length > 0 && (
          <>
            <div className="curriculum-workspace">
              <aside
                className="curriculum-course-list"
                aria-label="Select a course"
              >
                <h2>
                  Courses <span>{matches.length}</span>
                </h2>
                <p>Includes eligible electives and outside prerequisites.</p>
                <ul>
                  {matches.map((node) => (
                    <li key={node.code}>
                      <button
                        aria-pressed={node.code === selected}
                        onClick={() => focusCourse(node.code)}
                      >
                        <strong>{node.code}</strong>
                        <span>
                          {node.course?.title ||
                            "Catalog reference unavailable"}
                        </span>
                        <small>{membershipLabel[node.membership]}</small>
                      </button>
                    </li>
                  ))}
                </ul>
                {!matches.length && <p>No courses match your search.</p>}
              </aside>
              <section
                className="curriculum-visual"
                aria-label="Course relationship graph"
              >
                <div className="curriculum-graph-heading">
                  <div>
                    <h2>{overview ? "Entire curriculum" : selected}</h2>
                    <p aria-live="polite">
                      {overview
                        ? `${view.nodes.length} courses`
                        : `${view.ancestors.size} prerequisite ancestors · ${view.descendants.size} dependent descendants`}
                    </p>
                  </div>
                  <button
                    aria-pressed={overview}
                    onClick={() => setOverview((value) => !value)}
                  >
                    {overview
                      ? "Focus selected course"
                      : "View entire curriculum"}
                  </button>
                </div>
                <p className="curriculum-legend">
                  <span className="curriculum-key-line" /> Selected course
                  connections
                  <span className="curriculum-key-line is-muted" /> Rest of the
                  chain
                  <span className="curriculum-key-line is-dashed" /> OR
                  alternatives
                  <span>
                    Arrows lead to dependent courses. Timing, AND groups and
                    grades are listed below. Hover or focus a course to trace
                    its connections.
                  </span>
                </p>
                {view.cyclic && (
                  <p role="status" className="curriculum-notice">
                    This view contains a circular requisite relationship. All
                    courses remain visible; ask an advisor to review the catalog
                    rules.
                  </p>
                )}
                {current && reviewMessage && (
                  <p role="status" className="curriculum-notice">
                    {reviewMessage}
                  </p>
                )}
                <div
                  className="curriculum-graph-scroll"
                  tabIndex={0}
                  role="region"
                  aria-label="Scrollable course graph; use course buttons to explore"
                >
                  <div
                    className="curriculum-canvas"
                    style={{ width: view.width, height: routes.height }}
                  >
                    <svg
                      width={view.width}
                      height={routes.height}
                      aria-hidden="true"
                    >
                      <defs>
                        <marker
                          id="curriculum-arrow"
                          markerWidth="8"
                          markerHeight="8"
                          refX="7"
                          refY="4"
                          orient="auto"
                        >
                          <path d="M0 0 L8 4 L0 8 Z" fill="#8794ad" />
                        </marker>
                        <marker
                          id="curriculum-arrow-active"
                          markerWidth="7"
                          markerHeight="7"
                          refX="6"
                          refY="3.5"
                          orient="auto"
                        >
                          <path d="M0 0 L7 3.5 L0 7 Z" fill="#5969ce" />
                        </marker>
                      </defs>
                      {routes.connections.map((edge, index) => {
                        const highlighted =
                          edge.from === highlightedCode ||
                          edge.to === highlightedCode;
                        return (
                          <path
                            key={index}
                            className={`curriculum-edge ${highlighted ? "is-highlighted" : ""}`}
                            d={edge.path}
                            fill="none"
                            stroke={highlighted ? "#5969ce" : "#a7b4c9"}
                            strokeWidth={highlighted ? 1.8 : 1.2}
                            strokeDasharray={
                              edge.alternative ? "5 5" : undefined
                            }
                            markerEnd={
                              highlighted
                                ? "url(#curriculum-arrow-active)"
                                : "url(#curriculum-arrow)"
                            }
                          >
                            <title>
                              {edge.from} → {edge.to}:{" "}
                              {edge.alternative ? "OR alternative · " : ""}
                              {timingLabel(edge.timing)}
                              {edge.minimumGrade
                                ? ` · minimum ${edge.minimumGrade}`
                                : ""}
                            </title>
                          </path>
                        );
                      })}
                    </svg>
                    {view.nodes.map((node) => {
                      const position = view.positions.get(node.code);
                      return (
                        <button
                          ref={node.code === selected ? selectedNode : null}
                          key={node.code}
                          className={`curriculum-node ${node.code === selected ? "is-selected" : ""} ${!node.course ? "is-missing" : ""}`}
                          style={{ left: position.x, top: position.y }}
                          aria-pressed={node.code === selected}
                          onClick={() => {
                            setInspectedCode(null);
                            focusCourse(node.code);
                          }}
                          onMouseEnter={() => setInspectedCode(node.code)}
                          onMouseLeave={() => setInspectedCode(null)}
                          onFocus={() => setInspectedCode(node.code)}
                          onBlur={() => setInspectedCode(null)}
                        >
                          <small>
                            {node.code === selected
                              ? "SELECTED COURSE"
                              : membershipLabel[node.membership]}
                          </small>
                          <strong>{node.code}</strong>
                          <span>
                            {node.course?.title ||
                              "Catalog reference unavailable"}
                          </span>
                        </button>
                      );
                    })}
                  </div>
                </div>
                {!overview &&
                  !view.ancestors.size &&
                  !view.descendants.size && (
                    <p>
                      {reviewMessage
                        ? "No mapped course connections are available for this selection."
                        : "No recorded connections for this course in this curriculum."}
                    </p>
                  )}
              </section>
            </div>
            {current && (
              <section
                className="curriculum-details"
                aria-labelledby="curriculum-detail-title"
              >
                <div>
                  <span className="curriculum-eyebrow">COURSE DETAILS</span>
                  <h2 id="curriculum-detail-title">
                    {current.code} {current.course?.title}
                  </h2>
                  <p>
                    {current.course
                      ? `${current.course.credits} credits · ${membershipLabel[current.membership]}`
                      : "This reference has no matching catalog entry."}
                  </p>
                  <p>
                    {current.course?.description ||
                      "No catalog description available."}
                  </p>
                  {current.rule?.sourceUrl && (
                    <a
                      href={current.rule.sourceUrl}
                      target="_blank"
                      rel="noreferrer"
                    >
                      Catalog source
                    </a>
                  )}
                  {current.rule?.catalogYear && (
                    <p>Rule catalog year: {current.rule.catalogYear}</p>
                  )}
                </div>
                <div>
                  <h3>Requirements</h3>
                  {!current.ruleKnown ? (
                    <p>
                      Prerequisite information has not been recorded. This does
                      not confirm there are no prerequisites.
                    </p>
                  ) : (
                    <>
                      {current.rule.allOf?.length ? (
                        <ol>
                          {current.rule.allOf.map((group, index) => (
                            <li key={index}>
                              <span>
                                {index > 0 ? "AND " : ""}
                                {timingLabel(group.timing)}:{" "}
                              </span>
                              {group.anyOf.map((code, i) => (
                                <React.Fragment key={code}>
                                  {i > 0 && <strong> OR </strong>}
                                  <button
                                    className="curriculum-inline-course"
                                    onClick={() => focusCourse(code)}
                                  >
                                    {code}
                                  </button>
                                </React.Fragment>
                              ))}
                              {group.minimumGrade && (
                                <span>
                                  {" "}
                                  · minimum grade {group.minimumGrade}
                                </span>
                              )}
                            </li>
                          ))}
                        </ol>
                      ) : (
                        <p>
                          {reviewMessage ||
                            "No course prerequisites recorded in the curated rule."}
                        </p>
                      )}
                      {current.rule.minimumCredits > 0 && (
                        <p>
                          Minimum prior credits: {current.rule.minimumCredits}
                        </p>
                      )}
                      {current.rule.minimumGrade && (
                        <p>
                          Minimum course grade for degree credit:{" "}
                          {current.rule.minimumGrade}
                        </p>
                      )}
                      {current.rule.reviewNotes && (
                        <p>{current.rule.reviewNotes}</p>
                      )}
                    </>
                  )}
                  <p className="curriculum-muted">
                    Elective alternatives and corequisites are possible paths,
                    not a guarantee of eligibility. Confirm requirements with
                    your advisor.
                  </p>
                </div>
              </section>
            )}
          </>
        )}
      </Content>
    </div>
  );
}
