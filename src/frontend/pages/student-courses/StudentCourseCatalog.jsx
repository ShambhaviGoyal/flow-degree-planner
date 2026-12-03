import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React, { useEffect, useRef, useState } from "react";
import StudentHeader from "../../components/StudentHeader.jsx";
import { requestApi } from "../../lib/api.js";

import { loadDegreePlan } from "../degree-plan/planApi.js";
import AddToPlan from "../degree-plan/AddToPlan.jsx";

function CourseCard({
  course,
  onFavorite,
  pending,
  favoriteError,
  plan,
  advisorEdit,
}) {
  const [expanded, setExpanded] = useState(false);
  const open = expanded;
  const detailsId = `course-details-${course.id}`;
  const description = course.description?.trim() || "No description added.";

  return (
    <article
      className={"card catalog-course-card" + (open ? " is-open" : "")}
      aria-labelledby={`course-title-${course.id}`}
    >
      <div className="catalog-card-top">
        <div className="catalog-card-heading">
          <span className="catalog-course-code">{course.courseCode}</span>
          <h2 id={`course-title-${course.id}`}>{course.title}</h2>
        </div>
        {!advisorEdit && (
          <button
            className={
              "catalog-favorite" + (course.isFavorite ? " is-favorite" : "")
            }
            type="button"
            aria-label={
              course.isFavorite
                ? `Remove ${course.courseCode} from favorites`
                : `Favorite ${course.courseCode}`
            }
            aria-pressed={course.isFavorite}
            disabled={pending}
            onClick={() => onFavorite(course)}
          >
            <svg viewBox="0 0 24 24" aria-hidden="true">
              <path d="M20.8 4.9a5.3 5.3 0 0 0-7.5 0L12 6.2l-1.3-1.3a5.3 5.3 0 0 0-7.5 7.5L12 21l8.8-8.6a5.3 5.3 0 0 0 0-7.5Z" />
            </svg>
            <span>
              {pending ? "Saving…" : course.isFavorite ? "Saved" : "Save"}
            </span>
          </button>
        )}
      </div>

      <div className="catalog-card-summary">
        <span className="catalog-credit-badge">
          {course.credits} {course.credits === 1 ? "credit" : "credits"}
        </span>
        <span className="catalog-course-hint">Course details</span>
      </div>

      {advisorEdit ? (
        advisorEdit(course)
      ) : (
        <AddToPlan course={course} {...plan} />
      )}

      <button
        className="catalog-details-toggle"
        type="button"
        aria-controls={detailsId}
        aria-expanded={open}
        onClick={() => setExpanded((current) => !current)}
      >
        {expanded ? "Hide details" : "View details"}
        <svg viewBox="0 0 20 20" aria-hidden="true">
          <path d="m4 7 6 6 6-6" />
        </svg>
      </button>

      <div
        id={detailsId}
        className="catalog-course-details"
        aria-hidden={!open}
      >
        <div className="catalog-course-details-inner">
          <dl className="catalog-course-facts">
            <div>
              <dt>Professor</dt>
              <dd>{course.professor || "Not scheduled"}</dd>
            </div>
            <div>
              <dt>Meeting time</dt>
              <dd>{course.meetingTime || "Not scheduled"}</dd>
            </div>
            <div>
              <dt>Location</dt>
              <dd>{course.location || "Not scheduled"}</dd>
            </div>
          </dl>
          <div className="catalog-description">
            <h3>Description</h3>
            <p>{description}</p>
          </div>
        </div>
      </div>

      {favoriteError && (
        <p className="catalog-favorite-error" role="alert">
          {favoriteError}
        </p>
      )}
    </article>
  );
}

export default function StudentCourseCatalog({ school } = {}) {
  const [planEntries, setPlanEntries] = useState([]);
  const [planToken, setPlanToken] = useState("");
  const [planError, setPlanError] = useState("");
  const [courses, setCourses] = useState([]);
  const [csrfToken, setCsrfToken] = useState("");
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState("");
  const [reload, setReload] = useState(0);
  const [view, setView] = useState("all");
  const [search, setSearch] = useState("");
  const [pendingIds, setPendingIds] = useState(new Set());
  const [favoriteErrors, setFavoriteErrors] = useState({});
  const pendingRef = useRef(new Set());

  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setLoadError("");
    setPlanToken("");
    setPlanError("");
    if (!school?.advisorEdit)
      (school?.load ?? loadDegreePlan)(controller.signal)
        .then((data) => {
          setPlanEntries(data.entries);
          setPlanToken(data.csrfToken);
        })
        .catch((error) => {
          if (error.name !== "AbortError") setPlanError(error.message);
        });
    (school
      ? school.load(controller.signal)
      : requestApi("controllers/courses/student-catalog.php", {
          signal: controller.signal,
        })
    )
      .then((data) => {
        if (
          !Array.isArray(data.courses) ||
          typeof data.csrfToken !== "string"
        ) {
          throw new Error("The course catalog response is incomplete.");
        }
        setCourses(data.courses);
        setCsrfToken(data.csrfToken);
      })
      .catch((error) => {
        if (error.name !== "AbortError") setLoadError(error.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [reload, school?.load, school?.advisorEdit]);

  async function toggleFavorite(course) {
    if (pendingRef.current.has(course.id)) return;
    pendingRef.current.add(course.id);
    setPendingIds(new Set(pendingRef.current));
    setFavoriteErrors((current) => ({ ...current, [course.id]: "" }));
    try {
      const result = school
        ? await school.favorite(course, csrfToken)
        : await requestApi("controllers/courses/student-favorites.php", {
            method: "POST",
            fields: {
              action: course.isFavorite ? "remove" : "add",
              courseId: String(course.id),
            },
            headers: { "X-CSRF-Token": csrfToken },
          });
      if (typeof result.isFavorite !== "boolean") {
        throw new Error("The favorite response is incomplete.");
      }
      setCourses((current) =>
        current.map((item) =>
          item.id === course.id
            ? { ...item, isFavorite: result.isFavorite }
            : item,
        ),
      );
    } catch (error) {
      setFavoriteErrors((current) => ({
        ...current,
        [course.id]: error.message,
      }));
    } finally {
      pendingRef.current.delete(course.id);
      setPendingIds(new Set(pendingRef.current));
    }
  }

  const query = search.trim().toLocaleLowerCase();
  const visibleCourses = courses.filter((course) => {
    if (view === "favorites" && !course.isFavorite) return false;
    if (!query) return true;
    return (
      course.courseCode.toLocaleLowerCase().includes(query) ||
      course.title.toLocaleLowerCase().includes(query)
    );
  });

  let emptyMessage = "No courses are available yet.";
  if (query) {
    emptyMessage = "No courses match your search.";
  } else if (view === "favorites") {
    emptyMessage = "No favorited courses yet.";
  }

  return (
    <>
      {school?.header ?? <StudentHeader active="courses" />}
      <main id="main-content" tabIndex={-1} className="student-catalog">
        <header className="catalog-intro">
          <p className="catalog-eyebrow">Explore your options</p>
          <h1>Course Catalog</h1>
          <p>
            Browse available courses, view details, and save favorites for easy
            access.
          </p>
          {!school && (
            <a className="catalog-curricula-link" href="#/curriculum">
              View curricula
            </a>
          )}
        </header>

        {planError && (
          <p role="alert">
            Degree plan: {planError}{" "}
            <button onClick={() => setReload((value) => value + 1)}>
              Try again
            </button>
          </p>
        )}
        <section className="catalog-content" aria-label="Courses">
          <div className="catalog-controls">
            <div className="catalog-tabs" role="group" aria-label="Course view">
              <button
                type="button"
                aria-pressed={view === "all"}
                onClick={() => setView("all")}
              >
                All Courses
              </button>
              {!school?.advisorEdit && (
                <button
                  type="button"
                  aria-pressed={view === "favorites"}
                  onClick={() => setView("favorites")}
                >
                  Favorites
                </button>
              )}
            </div>
            <label className="catalog-search">
              <span>Search courses</span>
              <ValidatedInput
                type="search"
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Search by code or title"
              />
            </label>
          </div>

          {!loading && !loadError && (
            <p className="catalog-results" aria-live="polite">
              Showing {visibleCourses.length} of {courses.length} courses
            </p>
          )}

          {loading ? (
            <div className="card catalog-message" role="status">
              Loading courses…
            </div>
          ) : loadError ? (
            <div className="card catalog-message" role="alert">
              <p>{loadError}</p>
              <div className="catalog-message-actions">
                <button
                  type="button"
                  onClick={() => setReload((value) => value + 1)}
                >
                  Try again
                </button>
                <a href={school ? "#/school-login" : "#/login"}>Log in</a>
              </div>
            </div>
          ) : visibleCourses.length === 0 ? (
            <div className="card catalog-message" role="status">
              <p>{emptyMessage}</p>
              {query && (
                <button type="button" onClick={() => setSearch("")}>
                  Clear search
                </button>
              )}
            </div>
          ) : (
            <div className="catalog-course-grid">
              {visibleCourses.map((course) => (
                <CourseCard
                  key={course.id}
                  course={course}
                  plan={{
                    schoolKey: school?.key,
                    entry: planEntries.find((entry) => entry.id === course.id),
                    onAdded: setPlanEntries,
                    available: !!planToken,
                    token: planToken,
                    change: school?.change,
                    planHref: school?.planHref,
                  }}
                  advisorEdit={
                    school?.advisorEdit &&
                    ((item) => school.advisorEdit(item, csrfToken, setCourses))
                  }
                  onFavorite={toggleFavorite}
                  pending={pendingIds.has(course.id)}
                  favoriteError={favoriteErrors[course.id]}
                />
              ))}
            </div>
          )}
        </section>
      </main>
    </>
  );
}
