import React from "react";
import "./availability-summary.css";
export { summaryDate } from "./summaryData.js";
export default function AvailabilitySummary({
  title = "Availability summary",
  range,
  items,
  note,
  collapsible = false,
}) {
  const Container = collapsible ? "details" : "section";
  return (
    <Container className="availability-overview" aria-label={title}>
      {collapsible ? (
        <summary className="availability-summary-toggle">
          <h2>{title}</h2>
          <span className="availability-summary-chevron" aria-hidden="true">
            ⌄
          </span>
        </summary>
      ) : (
        <h2>{title}</h2>
      )}
      <p>For {range} · Eastern Time</p>
      <div className="availability-overview-tiles">
        {items.map(({ label, count, onSelect }, i) => {
          const Tile = onSelect ? "button" : "div";
          return (
            <Tile
              type={onSelect ? "button" : undefined}
              onClick={onSelect}
              aria-label={
                onSelect ? `${label}: ${count}. View meetings` : undefined
              }
              className={`availability-overview-tile tone-${i % 3}`}
              key={label}
            >
              <span className="availability-overview-icon" aria-hidden="true">
                <svg
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  strokeWidth="1.8"
                  width="32"
                  height="32"
                >
                  {i === 0 ? (
                    <>
                      <rect x="3" y="5" width="18" height="16" rx="2" />
                      <path d="M7 3v5m10-5v5M3 11h18" />
                    </>
                  ) : i === 1 ? (
                    <>
                      <rect x="5" y="3" width="14" height="13" rx="1" />
                      <path d="M2 21h20l-3-5H5z" />
                    </>
                  ) : (
                    <>
                      <path d="M12 22s8-8 8-13a8 8 0 0 0-16 0c0 5 8 13 8 13Z" />
                      <circle cx="12" cy="9" r="3" />
                    </>
                  )}
                </svg>
              </span>
              <div>
                <span>{label}</span>
                <strong>{count}</strong>
              </div>
            </Tile>
          );
        })}
      </div>
      {note && <p className="availability-overview-note">{note}</p>}
    </Container>
  );
}
