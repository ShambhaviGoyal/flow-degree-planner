import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React from "react";
export const quarterHourTimes = Array.from(
  { length: 96 },
  (_, i) =>
    `${String(Math.floor(i / 4)).padStart(2, "0")}:${String((i % 4) * 15).padStart(2, "0")}`,
);
export function wallClockLabel(value) {
  const [hour, minute, second] = value.split(":");
  return `${Number(hour) % 12 || 12}:${minute}${second && second !== "00" ? `:${second}` : ""} ${Number(hour) < 12 ? "AM" : "PM"}`;
}
export default function EventDateTimeFields({
  id,
  label,
  value,
  onChange,
  disabled,
  savedDate = null,
}) {
  const [date = "", time = ""] = value.split("T");
  // Only remove an explicit seconds field; HH:00 still contains its minutes.
  const selectedTime = time.replace(/^(\d{2}:\d{2}):00$/, "$1");
  const choices =
    quarterHourTimes.includes(selectedTime) || !selectedTime
      ? quarterHourTimes
      : [...quarterHourTimes, selectedTime].sort();
  return (
    <div className="event-date-time-pair">
      <div>
        <label htmlFor={`${id}-date`}>{label} date (ET)</label>
        <ValidatedInput
          id={`${id}-date`}
          type="date"
          min={
            savedDate && date === savedDate
              ? savedDate
              : new Intl.DateTimeFormat("en-CA", {
                  timeZone: "America/New_York",
                  year: "numeric",
                  month: "2-digit",
                  day: "2-digit",
                }).format(new Date())
          }
          required
          value={date}
          disabled={disabled}
          onChange={(e) => onChange(`${e.target.value}T${time}`)}
        />
      </div>
      <div>
        <label htmlFor={`${id}-time`}>{label} time (ET)</label>
        <select
          id={`${id}-time`}
          required
          value={selectedTime}
          disabled={disabled}
          onChange={(e) => onChange(`${date}T${e.target.value}`)}
        >
          <option value="">Select time</option>
          {choices.map((t) => (
            <option key={t} value={t}>
              {wallClockLabel(t)}
              {!quarterHourTimes.includes(t) ? " (saved time)" : ""}
            </option>
          ))}
        </select>
      </div>
    </div>
  );
}
