import React, { useEffect, useState } from "react";
import StudentHeader from "../../components/StudentHeader.jsx";
import { requestApi } from "../../lib/api.js";
import { coursePoints } from "../gpa-calculator/gpaMath.js";

const formatUnits = (value) => (value == null ? "—" : value.toFixed(3));
const summaryFields = ["attempted", "earned", "gpaUnits", "points"];
const emptyTotals = { attempted: 0, earned: 0, gpaUnits: 0, points: 0 };

function courseRecord(course) {
  const attempted = course.credits == null ? null : Number(course.credits);
  const inProgress = course.status === "in-progress";
  const score = inProgress ? null : coursePoints(course, course.grade);
  const passed = score?.points > 0 || ["P", "S"].includes(course.grade);
  return {
    ...course,
    attempted,
    earned: inProgress || attempted == null ? null : passed ? attempted : 0,
    gpaUnits: score?.credits ?? null,
    points: score?.points ?? null,
  };
}

function summarizeTerms(terms) {
  let cumulative = emptyTotals;
  return terms.map((term) => {
    const courses = term.courses.map(courseRecord);
    const finalized = courses.filter((course) => course.status === "completed");
    const totals = { ...emptyTotals };
    for (const course of finalized) {
      for (const field of summaryFields) totals[field] += course[field] ?? 0;
    }
    cumulative = Object.fromEntries(
      summaryFields.map((field) => [field, cumulative[field] + totals[field]]),
    );
    return {
      ...term,
      courses,
      totals,
      cumulative,
      hasFinalGrades: finalized.length > 0,
    };
  });
}

function TermSummary({ totals, cumulative, label }) {
  return (
    <table
      className="transcript-summary"
      aria-label={label + " GPA and credit totals"}
    >
      <thead>
        <tr>
          <th scope="col">GPA</th>
          <th scope="col">Totals</th>
          <th scope="col">Attempted</th>
          <th scope="col">Earned</th>
          <th scope="col">GPA Units</th>
          <th scope="col">Points</th>
        </tr>
      </thead>
      <tbody>
        {[
          ["Term", totals],
          ["Cum", cumulative],
        ].map(([period, values]) => (
          <tr key={period}>
            <td>
              {period} GPA{" "}
              {formatUnits(
                values.gpaUnits ? values.points / values.gpaUnits : null,
              )}
            </td>
            <th scope="row">{period} Totals</th>
            {summaryFields.map((field) => (
              <td key={field}>{formatUnits(values[field])}</td>
            ))}
          </tr>
        ))}
      </tbody>
    </table>
  );
}

function TranscriptTerm({
  term,
  year,
  courses,
  totals,
  cumulative,
  hasFinalGrades,
}) {
  const label = term + " " + year;
  return (
    <section className="transcript-semester">
      <table className="transcript-term">
        <caption>{label}</caption>
        <thead>
          <tr>
            <th scope="col">Course</th>
            <th scope="col">Description</th>
            <th scope="col">Attempted</th>
            <th scope="col">Earned</th>
            <th scope="col">Grade</th>
            <th scope="col">Points</th>
          </tr>
        </thead>
        <tbody>
          {courses.map((course) => (
            <tr key={course.id}>
              <th scope="row">{course.courseCode}</th>
              <td>{course.title}</td>
              <td>{formatUnits(course.attempted)}</td>
              <td>{formatUnits(course.earned)}</td>
              <td>
                {course.status === "in-progress" ? "In Progress" : course.grade}
              </td>
              <td>{formatUnits(course.points)}</td>
            </tr>
          ))}
        </tbody>
      </table>
      {hasFinalGrades && (
        <TermSummary totals={totals} cumulative={cumulative} label={label} />
      )}
    </section>
  );
}

export default function StudentTranscript() {
  const [transcript, setTranscript] = useState(null);
  const [error, setError] = useState("");
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    const controller = new AbortController();
    requestApi("controllers/student-transcript/transcript.php", {
      signal: controller.signal,
    })
      .then(({ transcript }) => setTranscript(transcript))
      .catch((error) => {
        if (!controller.signal.aborted) setError(error.message);
      });
    return () => controller.abort();
  }, [attempt]);

  return (
    <>
      <div className="transcript-navigation">
        <StudentHeader active="student-transcript" />
      </div>
      <main className="student-transcript">
        {transcript?.terms.length > 0 && (
          <div className="transcript-actions">
            <button type="button" onClick={() => window.print()}>
              Print Transcript
            </button>
          </div>
        )}
        <header className="transcript-heading">
          <h1>
            {transcript?.schoolName
              ? "UNOFFICIAL " + transcript.schoolName + " Transcript"
              : "Unofficial Transcript"}
          </h1>
          {transcript && (
            <dl className="transcript-identity">
              <dt>Name:</dt>
              <dd>{transcript.studentName}</dd>
              {transcript.studentUniversityId && (
                <>
                  <dt>Student ID:</dt>
                  <dd>{transcript.studentUniversityId}</dd>
                </>
              )}
              <dt className="transcript-date">Date Issued:</dt>
              <dd className="transcript-date">
                {new Date().toLocaleDateString("en-US", {
                  month: "2-digit",
                  day: "2-digit",
                  year: "numeric",
                })}
              </dd>
            </dl>
          )}
        </header>
        {error ? (
          <div role="alert">
            <p>{error}</p>
            <button
              type="button"
              onClick={() => {
                setError("");
                setAttempt((previous) => previous + 1);
              }}
            >
              Try again
            </button>
          </div>
        ) : !transcript ? (
          <p role="status">Loading your transcript…</p>
        ) : transcript.terms.length === 0 ? (
          <p>
            No advisor-finalized grades or in-progress courses are available.
          </p>
        ) : (
          <div className="transcript-record">
            <h2>Beginning of Academic Record</h2>
            {summarizeTerms(transcript.terms).map((term) => (
              <TranscriptTerm key={term.year + "-" + term.term} {...term} />
            ))}
            <p className="transcript-end">End of Academic Record</p>
          </div>
        )}
      </main>
    </>
  );
}
