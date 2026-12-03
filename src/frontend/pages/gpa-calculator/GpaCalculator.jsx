import React, { useEffect, useState } from "react";
import StudentHeader from "../../components/StudentHeader.jsx";
import {
  coursePoints,
  finalGrade,
  groupGpaCourses,
  totals,
} from "./gpaMath.js";
import { loadDegreePlan } from "../degree-plan/planApi.js";

const projectionGrades = [
  "A",
  "A-",
  "B+",
  "B",
  "B-",
  "C+",
  "C",
  "C-",
  "D+",
  "D",
  "F",
  "S",
  "U",
  "R",
];
const standingTarget = 2;

function GpaTable({ rows, headingId, live }) {
  return (
    <div className="gpa-table-scroll" aria-live={live ? "polite" : undefined}>
      <table aria-labelledby={headingId}>
        <thead>
          <tr>
            <th scope="col">GPA type</th>
            <th scope="col">Quality points</th>
            <th scope="col">GPA credits</th>
            <th scope="col">GPA</th>
          </tr>
        </thead>
        <tbody>
          {rows.map(([label, { points, credits }]) => (
            <tr key={label}>
              <th scope="row">{label}</th>
              <td>{points.toFixed(2)}</td>
              <td>{credits}</td>
              <td>{credits ? (points / credits).toFixed(3) : "—"}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function Deficit({ headingId, totals: { credits, points } }) {
  const deficit = standingTarget * credits - points;
  return (
    <table aria-labelledby={headingId}>
      <thead>
        <tr>
          <th scope="col">Target GPA</th>
          <th scope="col">Deficit</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td>{standingTarget.toFixed(1)}</td>
          <td>{credits ? deficit.toFixed(2) : "—"}</td>
        </tr>
      </tbody>
    </table>
  );
}

function SemesterProjection({ term, courses, baseline, recorded }) {
  const [grades, setGrades] = useState({});
  const selected = totals(courses, (course) => grades[course.id]);
  const semester = {
    credits: recorded.credits + selected.credits,
    points: recorded.points + selected.points,
  };
  const projected = {
    credits: baseline.credits + selected.credits,
    points: baseline.points + selected.points,
  };
  const id = term.toLowerCase().replace(" ", "-");

  return (
    <section className="card gpa-card" aria-labelledby={id}>
      <h2 id={id}>{term}</h2>
      <div className="gpa-table-scroll">
        <table aria-labelledby={id}>
          <thead>
            <tr>
              <th scope="col">Course</th>
              <th scope="col">Credits</th>
              <th scope="col">Grade</th>
              <th scope="col">Quality points</th>
            </tr>
          </thead>
          <tbody>
            {courses.map((course) => {
              const grade = grades[course.id] ?? "";
              return (
                <tr key={course.id}>
                  <th scope="row">{course.courseCode}</th>
                  <td>{course.credits}</td>
                  <td>
                    <select
                      aria-label={`Projected grade for ${course.courseCode}`}
                      value={grade}
                      onChange={(event) => {
                        const value = event.target.value;
                        setGrades((previous) => ({
                          ...previous,
                          [course.id]: value,
                        }));
                      }}
                    >
                      <option value="">Select grade</option>
                      {projectionGrades.map((option) => (
                        <option key={option}>{option}</option>
                      ))}
                    </select>
                  </td>
                  <td>
                    {coursePoints(course, grade)?.points.toFixed(2) ?? "—"}
                  </td>
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
      <h3 id={`${id}-projected`}>Projected GPAs</h3>
      <GpaTable
        headingId={`${id}-projected`}
        rows={[
          ["Cumulative", projected],
          ["Semester", semester],
        ]}
        live
      />
      <h3 id={`${id}-deficit`}>Projected quality point deficit</h3>
      <Deficit headingId={`${id}-deficit`} totals={projected} />
    </section>
  );
}

function CalculatorResults({ entries }) {
  const { finalized, terms, baseline } = groupGpaCourses(entries);

  return (
    <>
      <section className="card gpa-card" aria-labelledby="current-gpa">
        <h2 id="current-gpa">Current GPA</h2>
        <GpaTable headingId="current-gpa" rows={[["Cumulative", baseline]]} />
        {baseline.credits === 0 && (
          <p>
            Your cumulative GPA appears after your advisor finalizes grades that
            count toward GPA.
          </p>
        )}
        <h3 id="current-deficit">Current quality point deficit</h3>
        <Deficit headingId="current-deficit" totals={baseline} />
      </section>
      {finalized.size > 0 && (
        <section className="card gpa-card" aria-labelledby="past-gpas">
          <h2 id="past-gpas">Recorded semester GPAs</h2>
          <GpaTable
            headingId="past-gpas"
            rows={[...finalized].map(([term, courses]) => [
              term,
              totals(courses, finalGrade),
            ])}
          />
        </section>
      )}
      {[...terms].map(([term, courses]) => (
        <SemesterProjection
          key={term}
          term={term}
          courses={courses}
          baseline={baseline}
          recorded={totals(finalized.get(term) ?? [], finalGrade)}
        />
      ))}
      {terms.size === 0 && (
        <section className="card gpa-card">
          <h2>No in-progress courses</h2>
          <p>
            Mark courses as in progress in{" "}
            <a href="#/degree-plan">Degree Plan</a> to try possible grades.
          </p>
        </section>
      )}
    </>
  );
}

export default function GpaCalculator() {
  const [entries, setEntries] = useState(null);
  const [error, setError] = useState("");
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    loadDegreePlan(controller.signal)
      .then((data) => {
        if (!controller.signal.aborted) setEntries(data.entries);
      })
      .catch((err) => {
        if (!controller.signal.aborted)
          setError(err.message || "Unable to load your degree plan.");
      });
    return () => controller.abort();
  }, [attempt]);

  return (
    <>
      <StudentHeader active="gpa-calculator" />
      <main
        id="main-content"
        tabIndex={-1}
        className="dashboard gpa-calculator"
      >
        <header className="welcome">
          <h1>GPA Calculator</h1>
          <p>
            Choose possible grades for your in-progress courses to see your GPA
            projections update.
          </p>
        </header>
        <details className="card gpa-card">
          <summary>How these estimates work</summary>
          <dl>
            <dt>Cumulative GPA</dt>
            <dd>
              Uses grades finalized by your advisor in Flow. Projections add the
              grades you select for that semester.
            </dd>
            <dt>Semester GPA</dt>
            <dd>
              Uses finalized grades and any grades you select for that semester.
              Blank, S, U, and R grades contribute zero GPA credits.
            </dd>
            <dt>Quality point deficit</dt>
            <dd>
              Subtracts your quality points from the points needed for a 2.0
              GPA. A negative value means your estimate is above 2.0.
            </dd>
          </dl>
          <p>
            Flow GPA figures are unofficial. Your transcript and repeat
            adjustments can affect your official GPA.
          </p>
        </details>
        {error ? (
          <section className="card gpa-card">
            <p role="alert">{error}</p>
            <button
              type="button"
              onClick={() => {
                setError("");
                setAttempt((previous) => previous + 1);
              }}
            >
              Try again
            </button>
          </section>
        ) : entries === null ? (
          <p role="status">Loading your degree plan…</p>
        ) : (
          <CalculatorResults entries={entries} />
        )}
      </main>
    </>
  );
}
