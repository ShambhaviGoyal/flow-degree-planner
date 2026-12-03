import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import React, { useState } from "react";

export default function PartnerAudit({ data, role, save, pending }) {
  const [completed, setCompleted] = useState(data.completed ?? []);
  const [rules, setRules] = useState(
    JSON.stringify(data.program?.definition?.auditGroups ?? [], null, 2),
  );
  const [error, setError] = useState("");

  if (!data.program) return <p>Publish a degree before using its audit.</p>;
  return (
    <>
      <h2>Degree audit</h2>
      <p>
        This planning audit uses self-reported coursework and the requirements
        entered by your school advisor. Check graduation eligibility with your
        school.
      </p>
      {role === "advisor" ? (
        <form
          className="partner-form"
          onSubmit={(event) => {
            event.preventDefault();
            try {
              const groups = JSON.parse(rules);
              const payload = { action: "save-audit-rules", groups };
              if (
                new TextEncoder().encode(JSON.stringify(payload)).length > 32768
              ) {
                setError(
                  "The audit request must be 32 KiB or smaller. Your input has not been shortened.",
                );
                return;
              }
              setError("");
              save(payload);
            } catch {
              setError("Enter valid JSON for the requirement groups.");
            }
          }}
        >
          <p>
            Each requirement needs one satisfied option. List every required
            course in an option, or add a minimum credit total for an elective
            option. Use course codes already published for your school.
          </p>
          <pre>
            {
              '[{"name":"Example requirement","options":[{"courses":["ABC 101"]}]}]'
            }
          </pre>
          {error && <p role="alert">{error}</p>}
          <label>
            Requirement groups{" "}
            <ValidatedTextarea
              limit={32768}
              rows={12}
              value={rules}
              onChange={(event) => setRules(event.target.value)}
            />
          </label>
          <button className="degree-primary" disabled={pending}>
            Save requirements
          </button>
        </form>
      ) : (
        <>
          {data.audit?.length ? (
            <ul>
              {data.audit.map((group, index) => (
                <li key={index}>
                  {group.name} · {group.met ? "Met" : "Not yet met"}
                </li>
              ))}
            </ul>
          ) : (
            <p>Your school advisor has not entered audit requirements yet.</p>
          )}
          <form
            className="partner-form"
            onSubmit={(event) => {
              event.preventDefault();
              save({ action: "save-audit-progress", completed });
            }}
          >
            <fieldset disabled={pending}>
              <legend>Completed courses</legend>
              {data.courses.map((course) => (
                <label key={course.course_code}>
                  <ValidatedInput
                    type="checkbox"
                    checked={completed.includes(course.course_code)}
                    onChange={(event) =>
                      setCompleted(
                        event.target.checked
                          ? [...completed, course.course_code]
                          : completed.filter(
                              (code) => code !== course.course_code,
                            ),
                      )
                    }
                  />
                  {course.course_code} · {course.title}
                </label>
              ))}
            </fieldset>
            <button className="degree-primary" disabled={pending}>
              Save completed courses
            </button>
          </form>
        </>
      )}
    </>
  );
}
