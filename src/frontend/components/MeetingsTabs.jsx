import React from "react";
import "./meetings-tabs.css";

// The meeting views, shared by every meeting page so they read as one place.
export const meetingTabs = {
  student: [
    { id: "messages", label: "Messages", href: "#/student-messages" },
    { id: "schedule", label: "Schedule", href: "#/student-appointments" },
    {
      id: "meetings",
      label: "My meetings",
      href: "#/student-appointments?view=meetings",
    },
    { id: "summary", label: "Summaries", href: "#/student-meeting-summary" },
    { id: "notes", label: "Private notes", href: "#/student-meeting-notes" },
  ],
  advisor: [
    { id: "messages", label: "Messages", href: "#/advisor-messages" },
    { id: "schedule", label: "Availability", href: "#/advisor-profile" },
    {
      id: "meetings",
      label: "My meetings",
      href: "#/advisor-profile?view=meetings",
    },
    { id: "summary", label: "Summaries", href: "#/advisor-meeting-summary" },
    { id: "notes", label: "Private notes", href: "#/advisor-meeting-notes" },
  ],
};

// Tabs for the page that is open stay on the page (onSelect); the others are links.
// meetingId keeps the chosen meeting when switching between Summaries and Private notes.
export default function MeetingsTabs({
  role,
  current,
  onSelect,
  counts = {},
  meetingId,
}) {
  return (
    <nav className="meetings-tabs" aria-label="Meetings">
      {meetingTabs[role].map((tab) => {
        const inPage =
          onSelect && (tab.id === "schedule" || tab.id === "meetings");
        const href =
          meetingId && (tab.id === "summary" || tab.id === "notes")
            ? `${tab.href}?id=${encodeURIComponent(meetingId)}`
            : tab.href;
        return (
          <a
            key={tab.id}
            href={href}
            aria-current={tab.id === current ? "page" : undefined}
            onClick={
              inPage
                ? (e) => {
                    e.preventDefault();
                    onSelect(tab.id);
                    window.history.replaceState(null, "", tab.href);
                  }
                : undefined
            }
          >
            {tab.label}
            {counts[tab.id] !== undefined && <span>{counts[tab.id]}</span>}
          </a>
        );
      })}
    </nav>
  );
}
