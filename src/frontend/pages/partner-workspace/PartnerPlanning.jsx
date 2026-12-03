import React, { useState } from "react";
import PlanTabs from "../degree-plan/PlanTabs.jsx";
import "../degree-plan/degree-plan.css";
import "../student-courses/student-catalog.css";
import "../student-flowsheet/student-flowsheet.css";

const years = ["First Year", "Second Year", "Third Year", "Fourth Year"];
const semesters = ["Fall", "Spring"];

export default function PartnerPlanning({ view, school, program, courses, layout, completed, audit, browseHref, children }) {
  const [activeTab, setActiveTab] = useState("required");
  const terms = years.flatMap((year, index) => semesters.map((semester) => ({
    year, semester, courses: courses.filter(({ courseCode }) => {
      const placement = layout.get(courseCode);
      return placement?.yearNumber === index + 1 && placement.semester === semester;
    }),
  })));
  const credits = (rows) => rows.reduce((total, course) => total + course.credits, 0);
  const planned = terms.flatMap((term) => term.courses);
  const courseList = (rows) => <ul>{rows.map((course) =>
    <li key={course.courseCode}>{course.courseCode} · {course.title} · {course.credits} credits</li>)}</ul>;

  if (view === "Degree Plan") return (
    <div className="student-catalog degree-plan">
      <header className="catalog-intro">
        <p className="catalog-eyebrow">Your path forward · {school}</p>
        <div className="plan-heading-row">
          <h1>Degree Plan</h1>
          <a className="plan-browse-button" href={browseHref}>Browse courses →</a>
        </div>
        <p className="plan-description">Review your school’s requirements and see your courses by semester.</p>
        <div className="plan-summary" aria-label="Degree plan totals">
          <span><strong>{planned.length}</strong> courses planned</span>
          <span><strong>{credits(courses.filter((course) => completed.includes(course.courseCode)))}</strong> completed credits</span>
        </div>
      </header>
      <PlanTabs activeTab={activeTab} onChange={setActiveTab}
        requiredCourses={audit.length ? <ul>{audit.map((group, index) =>
          <li key={index}>{group.name}{typeof group.met === "boolean" && (group.met ? " · Met" : " · Not yet met")}</li>)}</ul>
          : <p className="plan-empty">Your school has not published audit requirements yet.</p>}
        yourDegree={planned.length ? terms.filter((term) => term.courses.length).map((term) =>
          <section className="plan-semester" key={term.year + term.semester}>
            <h2>{term.year} · {term.semester} <small>· {credits(term.courses)} credits</small></h2>
            {courseList(term.courses)}
          </section>) : <p className="plan-empty">No courses have been placed yet.</p>}
      />
    </div>
  );

  return (
    <div className="flow-visual-page">
      <header className="flow-visual-page-header">
        <div>
          <p className="flow-visual-eyebrow">FLOW · DEGREE PLANNING</p>
          <h1>Student Flowsheet</h1>
          <p>{school}{program && " · " + program.program_name + " " + program.degree_type}</p>
        </div>
      </header>
      {children}
      <div className="flow-visual-scroll" role="region" tabIndex={0} aria-label="Four-year flowsheet">
        <div className="flow-visual-grid">
          {years.map((year) => <div key={year} className="flow-visual-year-heading">{year}</div>)}
          {terms.map((term) => <div key={term.year + term.semester} className="flow-visual-semester-heading">{term.semester}</div>)}
          {terms.map((term) => <div key={term.year + term.semester} className="flow-visual-units-heading">Mapped: {credits(term.courses)} cr</div>)}
          {terms.map((term) => <section key={term.year + term.semester} className="flow-visual-term" aria-label={term.year + " " + term.semester}>
            {term.courses.length ? courseList(term.courses) : <div className="flow-visual-empty">No mapped courses yet</div>}
          </section>)}
        </div>
      </div>
    </div>
  );
}
