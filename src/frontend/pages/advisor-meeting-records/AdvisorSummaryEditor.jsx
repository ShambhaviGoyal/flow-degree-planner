import { ValidatedTextarea } from "../../components/ValidatedField.jsx";
import React from "react";
export default function AdvisorSummaryEditor({
  record,
  body,
  actions,
  saving,
  dirty,
  onSave,
  onBodyChange,
  onActionsChange,
}) {
  return (
    <form
      onSubmit={(e) => {
        e.preventDefault();
        onSave(
          e.nativeEvent.submitter?.value === "publish" ? "publish" : "draft",
        );
      }}
    >
      <fieldset disabled={saving}>
        <legend>Advisor workspace</legend>
        <p className="meeting-help">
          Drafts stay private. Publishing shares this summary and next steps
          with the student.
        </p>
        <label htmlFor="meeting-summary-body">
          Summary
          <ValidatedTextarea
            id="meeting-summary-body"
            value={body}
            maxLength={10000}
            onChange={(e) => onBodyChange(e.target.value)}
            placeholder="What did you discuss? Capture the key decisions."
          />
        </label>
        <label htmlFor="meeting-actions">
          Next steps
          <ValidatedTextarea
            id="meeting-actions"
            value={actions}
            maxLength={5000}
            onChange={(e) => onActionsChange(e.target.value)}
            placeholder="List the actions agreed during the meeting."
          />
        </label>
        <div className="meeting-save-actions">
          <span>{dirty ? "Unsaved changes" : "Draft up to date"}</span>
          <button className="meeting-outline" type="submit" disabled={!dirty}>
            Save draft
          </button>
          <button
            className="meeting-solid"
            type="submit"
            name="intent"
            value="publish"
            disabled={!body.trim()}
          >
            {saving
              ? "Saving…"
              : record.summary.publishedAt
                ? "Publish updated summary"
                : "Publish summary"}
          </button>
        </div>
      </fieldset>
    </form>
  );
}
