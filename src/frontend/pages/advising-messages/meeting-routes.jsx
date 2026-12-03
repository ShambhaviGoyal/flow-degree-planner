import React from "react";
import AdvisingMessages from "./AdvisingMessages.jsx";
import css from "./advising-messages.css?inline";
const StudentMessages = () => <AdvisingMessages role="student" />;
const AdvisorMessages = () => <AdvisingMessages role="advisor" />;
export default {
  "student-messages": {
    Component: StudentMessages,
    css,
    title: "Advisor messages",
  },
  "advisor-messages": {
    Component: AdvisorMessages,
    css,
    title: "Student messages",
  },
};
