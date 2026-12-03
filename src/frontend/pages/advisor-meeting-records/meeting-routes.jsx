import React from "react";
import MeetingRecords from "../meeting-records/MeetingRecords.jsx";
import sharedCss from "../manage-courses/manage-courses.css?inline";
import meetingCss from "../meeting-records/meeting-records.css?inline";
function AdvisorSummary() {
  return <MeetingRecords role="advisor" />;
}
function AdvisorNotes() {
  return <MeetingRecords role="advisor" view="notes" />;
}
export default {
  "advisor-meeting-summary": {
    Component: AdvisorSummary,
    css: sharedCss + meetingCss,
    title: "Meeting summary",
  },
  "advisor-meeting-notes": {
    Component: AdvisorNotes,
    css: sharedCss + meetingCss,
    title: "My private meeting notes",
  },
};
