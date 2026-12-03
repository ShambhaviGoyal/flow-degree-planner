import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React, { useEffect, useState } from "react";
import AdvisorHeader from "../../components/AdvisorHeader.jsx";
import { requestApi } from "../../lib/api.js";
import { gradeOptions } from "../degree-plan/PlanFields.jsx";

const endpoint = "controllers/advisor-grades/grades.php";

export default function AdvisorGrades() {
  const [students, setStudents] = useState(null);
  const [token, setToken] = useState("");
  const [student, setStudent] = useState("");
  const [entries, setEntries] = useState(null);
  const [semester, setSemester] = useState("");
  const [grades, setGrades] = useState({});
  const [confirmed, setConfirmed] = useState(false);
  const [saving, setSaving] = useState(false);
  const [message, setMessage] = useState("");
  const [error, setError] = useState("");

  useEffect(() => {
    const controller = new AbortController();
    requestApi(endpoint, { signal: controller.signal })
      .then((data) => {
        setStudents(data.students);
        setToken(data.csrfToken);
      })
      .catch((err) => {
        if (!controller.signal.aborted) setError(err.message);
      });
    return () => controller.abort();
  }, []);

  const semesters = new Map();
  for (const entry of entries ?? []) {
    const key = `${entry.term} ${entry.year}`;
    if (!semesters.has(key)) semesters.set(key, []);
    semesters.get(key).push(entry);
  }
  const courses = semesters.get(semester) ?? [];

  async function selectStudent(value) {
    setStudent(value);
    setSemester("");
    setEntries(null);
    setGrades({});
    setConfirmed(false);
    setError("");
    setMessage("");
    if (!value) return;
    try {
      const data = await requestApi(
        `${endpoint}?studentId=${encodeURIComponent(value)}`,
      );
      setEntries(data.entries);
    } catch (err) {
      setError(err.message);
    }
  }

  async function save(event) {
    event.preventDefault();
    if (saving || !confirmed || !Object.keys(grades).length) return;
    setSaving(true);
    setError("");
    setMessage("");
    try {
      await requestApi(endpoint, {
        method: "POST",
        headers: { "X-CSRF-Token": token },
        json: {
          studentId: student,
          term: courses[0].term,
          year: courses[0].year,
          grades: Object.entries(grades).map(([courseId, grade]) => ({
            courseId,
            grade,
          })),
        },
      });
      setEntries((previous) =>
        previous.map((entry) =>
          grades[entry.id]
            ? {
                ...entry,
                status: "completed",
                grade: grades[entry.id],
                gradeLocked: true,
              }
            : entry,
        ),
      );
      setGrades({});
      setConfirmed(false);
      setMessage("Final grades saved.");
    } catch (err) {
      setError(err.message);
    } finally {
      setSaving(false);
    }
  }

  return (
    <>
      <AdvisorHeader active="#/advisor-grades" />
      <main
        id="main-content"
        tabIndex={-1}
        className="dashboard gpa-calculator"
      >
        <header className="welcome">
          <h1>Student Grades</h1>
          <p>Record final grades for an assigned student’s semester.</p>
        </header>
        {error && <p role="alert">{error}</p>}
        {message && <p role="status">{message}</p>}
        {!students && !error && <p role="status">Loading assigned students…</p>}
        {students?.length === 0 && (
          <p>No students are assigned to you for grade entry.</p>
        )}
        {students?.length > 0 && (
          <section className="card gpa-card">
            <label>
              Student{" "}
              <select
                className="flow-select"
                value={student}
                disabled={saving || Boolean(student && !entries && !error)}
                onChange={(event) => selectStudent(event.target.value)}
              >
                <option value="">Choose a student</option>
                {students.map(({ id, name }) => (
                  <option value={id} key={id}>
                    {name}
                  </option>
                ))}
              </select>
            </label>
            {student && !entries && !error && (
              <p role="status">Loading courses…</p>
            )}
            {student && error && (
              <button
                type="button"
                disabled={saving}
                onClick={() => selectStudent(student)}
              >
                Reload courses
              </button>
            )}
            {entries && !semesters.size && (
              <p>
                This student has no in-progress or completed courses in Degree
                Plan.
              </p>
            )}
            {semesters.size > 0 && (
              <p>
                <label>
                  Semester{" "}
                  <select
                    className="flow-select"
                    value={semester}
                    disabled={saving}
                    onChange={(event) => {
                      setSemester(event.target.value);
                      setGrades({});
                      setConfirmed(false);
                      setMessage("");
                    }}
                  >
                    <option value="">Choose a semester</option>
                    {[...semesters.keys()].map((term) => (
                      <option key={term}>{term}</option>
                    ))}
                  </select>
                </label>
              </p>
            )}
            {courses.length > 0 && (
              <form onSubmit={save}>
                <div className="gpa-table-scroll">
                  <table aria-label={`Grades for ${semester}`}>
                    <thead>
                      <tr>
                        <th scope="col">Course</th>
                        <th scope="col">Credits</th>
                        <th scope="col">Reported grade</th>
                        <th scope="col">Final grade</th>
                      </tr>
                    </thead>
                    <tbody>
                      {courses.map((entry) => (
                        <tr key={entry.id}>
                          <th scope="row">
                            {entry.courseCode} · {entry.title}
                          </th>
                          <td>{entry.credits}</td>
                          <td>
                            {entry.gradeLocked ? "—" : (entry.grade ?? "—")}
                          </td>
                          <td>
                            {entry.gradeLocked ? (
                              `${entry.grade} · Locked`
                            ) : (
                              <select
                                className="flow-select"
                                aria-label={`Final grade for ${entry.courseCode}`}
                                disabled={saving}
                                value={grades[entry.id] ?? ""}
                                onChange={(event) => {
                                  const grade = event.target.value;
                                  setGrades((previous) => {
                                    const next = { ...previous };
                                    if (grade) next[entry.id] = grade;
                                    else delete next[entry.id];
                                    return next;
                                  });
                                  setConfirmed(false);
                                }}
                              >
                                <option value="">Select grade</option>
                                {gradeOptions.map((grade) => (
                                  <option key={grade}>{grade}</option>
                                ))}
                              </select>
                            )}
                          </td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
                {courses.some((entry) => !entry.gradeLocked) && (
                  <>
                    <p>
                      <label>
                        <ValidatedInput
                          type="checkbox"
                          checked={confirmed}
                          disabled={saving || !Object.keys(grades).length}
                          onChange={(event) =>
                            setConfirmed(event.target.checked)
                          }
                        />{" "}
                        I confirm the selected grades are final and will be
                        locked.
                      </label>
                    </p>
                    <button
                      className="flow-primary-button"
                      disabled={
                        saving || !confirmed || !Object.keys(grades).length
                      }
                    >
                      {saving ? "Saving…" : "Save final grades"}
                    </button>
                  </>
                )}
              </form>
            )}
          </section>
        )}
      </main>
    </>
  );
}
