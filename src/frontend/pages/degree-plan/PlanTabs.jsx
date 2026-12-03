import React from "react";

export default function PlanTabs({
  activeTab,
  onChange,
  requiredCourses,
  yourDegree,
}) {
  function handleKeyDown(event) {
    if (!["ArrowLeft", "ArrowRight", "Home", "End"].includes(event.key)) return;
    event.preventDefault();
    const next =
      event.key === "Home"
        ? "required"
        : event.key === "End"
          ? "degree"
          : activeTab === "required"
            ? "degree"
            : "required";
    onChange(next);
    document.getElementById(`plan-tab-${next}`)?.focus();
  }

  return (
    <>
      <div
        className="plan-tabs"
        role="tablist"
        aria-label="Degree plan views"
        onKeyDown={handleKeyDown}
      >
        <button
          id="plan-tab-required"
          type="button"
          role="tab"
          aria-selected={activeTab === "required"}
          aria-controls="plan-panel-required"
          tabIndex={activeTab === "required" ? 0 : -1}
          onClick={() => onChange("required")}
        >
          Required Courses
        </button>
        <button
          id="plan-tab-degree"
          type="button"
          role="tab"
          aria-selected={activeTab === "degree"}
          aria-controls="plan-panel-degree"
          tabIndex={activeTab === "degree" ? 0 : -1}
          onClick={() => onChange("degree")}
        >
          Your Degree
        </button>
      </div>
      <div
        id="plan-panel-required"
        role="tabpanel"
        aria-labelledby="plan-tab-required"
        tabIndex={0}
        hidden={activeTab !== "required"}
      >
        {requiredCourses}
      </div>
      <div
        id="plan-panel-degree"
        role="tabpanel"
        aria-labelledby="plan-tab-degree"
        tabIndex={0}
        hidden={activeTab !== "degree"}
      >
        {yourDegree}
      </div>
    </>
  );
}
