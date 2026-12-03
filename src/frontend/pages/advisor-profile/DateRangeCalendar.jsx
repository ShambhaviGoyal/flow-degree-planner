import React, { useState } from "react";
import { campusToday } from "./availability.js";
const formatMonth = (value) =>
  new Intl.DateTimeFormat("en-US", {
    month: "long",
    year: "numeric",
    timeZone: "UTC",
  }).format(value);
export default function DateRangeCalendar({ startDate, endDate, onChange }) {
  const [month, setMonth] = useState(() => new Date(`${startDate}T12:00:00Z`));
  const [choosingEnd, setChoosingEnd] = useState(false);
  const [hovered, setHovered] = useState(null);
  const first = new Date(
    Date.UTC(month.getUTCFullYear(), month.getUTCMonth(), 1, 12),
  );
  const count = new Date(
    Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + 1, 0, 12),
  ).getUTCDate();
  const cells = Array.from({ length: first.getUTCDay() }, () => null).concat(
    Array.from(
      { length: count },
      (_, i) =>
        `${first.getUTCFullYear()}-${String(first.getUTCMonth() + 1).padStart(2, "0")}-${String(i + 1).padStart(2, "0")}`,
    ),
  );
  const previewEnd =
    choosingEnd && hovered && hovered >= startDate ? hovered : endDate;
  function select(date) {
    if (!choosingEnd || date < startDate) {
      onChange(date, "");
      setChoosingEnd(true);
    } else {
      onChange(startDate, date);
      setChoosingEnd(false);
      setHovered(null);
    }
  }
  function changeMonth(amount) {
    setMonth(
      (current) =>
        new Date(
          Date.UTC(
            current.getUTCFullYear(),
            current.getUTCMonth() + amount,
            1,
            12,
          ),
        ),
    );
  }
  return (
    <section
      className="courses-card date-picker-card"
      aria-label="Choose availability dates"
    >
      <div className="date-picker-heading">
        <div>
          <h2>Choose your dates</h2>
          <p>
            {choosingEnd
              ? "Now click the last date in your range."
              : "Click the first date, then the last date you want to include."}
          </p>
        </div>
        <span className="date-range-selection">
          {startDate && endDate
            ? `${startDate} → ${endDate}`
            : startDate
              ? `Start: ${startDate}`
              : "No dates selected"}
        </span>
      </div>
      <div className="month-calendar">
        <div className="month-calendar-heading">
          <button
            type="button"
            className="availability-secondary"
            aria-label="Previous month"
            onClick={() => changeMonth(-1)}
          >
            ‹
          </button>
          <h3 aria-live="polite">{formatMonth(first)}</h3>
          <button
            type="button"
            className="availability-secondary"
            aria-label="Next month"
            onClick={() => changeMonth(1)}
          >
            ›
          </button>
        </div>
        <div
          className="month-calendar-grid"
          role="group"
          aria-label={formatMonth(first)}
        >
          {["Sun", "Mon", "Tue", "Wed", "Thu", "Fri", "Sat"].map((day) => (
            <span className="month-weekday" key={day}>
              {day}
            </span>
          ))}
          {cells.map((date, index) =>
            date ? (
              <button
                key={date}
                type="button"
                disabled={date < campusToday()}
                className={`month-day ${date === startDate || date === endDate ? "range-edge" : ""} ${date >= startDate && date <= previewEnd ? "in-range" : ""} ${date === campusToday() ? "today" : ""}`}
                aria-label={new Intl.DateTimeFormat("en-US", {
                  weekday: "long",
                  month: "long",
                  day: "numeric",
                  year: "numeric",
                  timeZone: "UTC",
                }).format(new Date(`${date}T12:00:00Z`))}
                aria-pressed={
                  !!(
                    startDate &&
                    endDate &&
                    date >= startDate &&
                    date <= endDate
                  )
                }
                onClick={() => select(date)}
                onMouseEnter={() => setHovered(date)}
                onMouseLeave={() => setHovered(null)}
              >
                {Number(date.slice(-2))}
              </button>
            ) : (
              <span key={`blank-${index}`} />
            ),
          )}
        </div>
        <p className="date-calendar-help">
          Blue dates are included. Select the same date twice for a single day.
          Drag over selected blocks in the time chart to clear them.
        </p>
      </div>
    </section>
  );
}
