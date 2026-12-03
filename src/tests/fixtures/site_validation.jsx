import React, { useState } from "react";
import { createRoot } from "react-dom/client";
import {
  ValidatedInput,
  ValidatedTextarea,
  rejectInvalidForm,
} from "../../frontend/components/ValidatedField.jsx";
import PartnerAudit from "../../frontend/pages/partner-workspace/PartnerAudit.jsx";
import AdvisorSummaryEditor from "../../frontend/pages/advisor-meeting-records/AdvisorSummaryEditor.jsx";
import PlanFields from "../../frontend/pages/degree-plan/PlanFields.jsx";
import "../../frontend/validation.css";
function Field({ name, initial = "", ...props }) {
  const [value, setValue] = useState(initial),
    [saved, setSaved] = useState("");
  return (
    <form
      noValidate
      onSubmit={(e) => {
        e.preventDefault();
        setSaved(value);
      }}
    >
      <label>
        {name}
        <ValidatedInput
          aria-label={name}
          {...props}
          value={value}
          onChange={(e) => setValue(e.target.value)}
        />
      </label>
      <button>Save {name}</button>
      <output aria-label={`${name} saved`}>{saved}</output>
    </form>
  );
}
function ReviewedComponents() {
  const [value, setValue] = useState(""),
    [saved, setSaved] = useState(""),
    [result, setResult] = useState(""),
    [body, setBody] = useState("");
  return (
    <section aria-label="Reviewed application components">
      <button
        onClick={() => {
          setValue("2015");
          setSaved("2015");
        }}
      >
        Load legacy year
      </button>
      <form
        onSubmit={(e) => {
          e.preventDefault();
          setResult(value);
        }}
      >
        <label>
          Loaded legacy year
          <ValidatedInput
            calendarYear
            value={value}
            legacyValue={saved}
            onChange={(e) => setValue(e.target.value)}
          />
        </label>
        <ValidatedInput readOnly value={"x".repeat(300)} limit={5} />
        <button>Save loaded year</button>
      </form>
      <output aria-label="Loaded year result">{result}</output>
      <PartnerAudit
        data={{
          program: { definition: { auditGroups: [] } },
          courses: [{ course_code: "ABC 101", credits: 3 }],
        }}
        role="advisor"
        pending={false}
        save={() => setResult("audit-saved")}
      />
      <AdvisorSummaryEditor
        record={{ summary: {} }}
        body={body}
        actions=""
        dirty
        saving={false}
        onSave={(action) => setResult(action)}
        onBodyChange={setBody}
        onActionsChange={() => {}}
      />
    </section>
  );
}
function Fixture() {
  const [body, setBody] = useState(""),
    [plan, setPlan] = useState({
      term: "Fall",
      year: "2026",
      status: "planned",
      grade: "",
      comments: "",
    }),
    [saved, setSaved] = useState("");
  return (
    <div
      onSubmitCapture={rejectInvalidForm}
      style={{ maxWidth: 600, padding: 20 }}
    >
      <h1>Local validation fixture</h1>
      <ReviewedComponents />
      <Field name="Name" limit={100} />
      <Field name="Search" type="search" />
      <Field name="Password" type="password" limit={72} />
      <Field name="New date" type="date" />
      <Field name="Legacy date" type="date" initial="2015-12-31" />
      <Field name="New year" type="number" calendarYear />
      <Field name="Schedule" type="datetime-local" />
      <form
        noValidate
        onSubmit={(e) => {
          e.preventDefault();
          setSaved("body:" + body.length);
        }}
      >
        <label>
          Body
          <ValidatedTextarea
            value={body}
            limit={2000}
            onChange={(e) => setBody(e.target.value)}
          />
        </label>
        <button>Save body</button>
      </form>
      <form
        noValidate
        onSubmit={(e) => {
          e.preventDefault();
          setSaved("plan:" + plan.year);
        }}
      >
        <PlanFields value={plan} onChange={setPlan} />
        <button>Save plan</button>
      </form>
      <output aria-label="Result">{saved}</output>
    </div>
  );
}
createRoot(document.getElementById("root")).render(<Fixture />);
