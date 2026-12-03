import React from "react";
import "./flowsheet-status.css";
import "./flowsheet-color-key.css";

const entries = [
  ["completed", "✓", "Completed", "green"],
  ["in-progress", "◷", "In progress / Enrolled", "yellow"],
  ["planned", "●", "Planned in Flow (not registered)", "blue"],
  ["missing", "!", "Unmet requirement / No credit earned", "red"],
  ["required", "○", "Not verified", "gray"],
];

export default function FlowsheetColorKey() {
  return (
    <section className="flow-color-key" aria-labelledby="flow-color-key-title">
      <h2 id="flow-color-key-title">Color Key</h2>
      <ul>
        {entries.map(([status, symbol, label, color]) => (
          <li key={status}>
            <span
              className={`flow-visual-key flow-visual-key--${status}`}
              aria-hidden="true"
            >
              {symbol}
            </span>
            <span>
              {label} <span className="flow-color-key-color">— {color}</span>
            </span>
          </li>
        ))}
      </ul>
    </section>
  );
}
