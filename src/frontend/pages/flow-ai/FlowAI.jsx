import React from "react";
import StudentHeader from "../../components/StudentHeader.jsx";
import FlowAiChat from "./FlowAiChat.jsx";

export default function FlowAI() {
  return (
    <>
      <StudentHeader active="flow-ai" />
      <main id="main-content" tabIndex={-1} className="flow-ai">
        <header className="flow-ai-intro">
          <p className="flow-ai-eyebrow">Plan with help</p>
          <h1>Flow AI</h1>
          <p>
            Ask questions about your courses and degree plan and get guidance on
            what to take next.
          </p>
        </header>
        <FlowAiChat />
      </main>
    </>
  );
}
