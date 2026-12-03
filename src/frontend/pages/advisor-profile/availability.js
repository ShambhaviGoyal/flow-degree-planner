export const availabilityTimeZone = "America/New_York";
export const weekDays = [
  "Monday",
  "Tuesday",
  "Wednesday",
  "Thursday",
  "Friday",
  "Saturday",
  "Sunday",
];
export const startHour = 7;
export const endHour = 21;
export const rows = Array.from(
  { length: (endHour - startHour) * 2 },
  (_, index) => index,
);
export const cellKey = (day, row) => `${day}:${row}`;
export const timeAt = (row) =>
  `${String(startHour + Math.floor(row / 2)).padStart(2, "0")}:${row % 2 ? "30" : "00"}`;
export function formatAvailabilityTime(time) {
  const [hour, minute] = time.split(":").map(Number);
  return `${hour % 12 || 12}:${String(minute).padStart(2, "0")} ${hour < 12 ? "AM" : "PM"}`;
}
export function applySelection(
  selected,
  value,
  days = weekDays.map((_, index) => index),
  excluded = new Set(),
) {
  const next = new Set(selected);
  for (
    let day = Math.min(value.day, value.endDay);
    day <= Math.max(value.day, value.endDay);
    day++
  ) {
    for (
      let row = Math.min(value.row, value.endRow);
      row <= Math.max(value.row, value.endRow);
      row++
    ) {
      const key = cellKey(days[day], row);
      if (excluded.has(days[day])) continue;
      if (value.add) next.add(key);
      else next.delete(key);
    }
  }
  return next;
}
export function selectionRanges(
  selected,
  days = weekDays.map((day, index) => ({ key: index, label: day })),
) {
  return days.map(({ key, label }) => {
    const ranges = [];
    for (let row = 0; row < rows.length; row++) {
      if (!selected.has(cellKey(key, row))) continue;
      const first = row;
      while (row + 1 < rows.length && selected.has(cellKey(key, row + 1)))
        row++;
      ranges.push(
        `${formatAvailabilityTime(timeAt(first))}–${formatAvailabilityTime(timeAt(row + 1))}`,
      );
    }
    return { day: label, ranges };
  });
}

export function campusToday() {
  const parts = new Intl.DateTimeFormat("en-US", {
    timeZone: availabilityTimeZone,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).formatToParts(new Date());
  const part = (type) => parts.find((value) => value.type === type).value;
  return `${part("year")}-${part("month")}-${part("day")}`;
}
export function addDays(date, count) {
  const value = new Date(`${date}T12:00:00Z`);
  value.setUTCDate(value.getUTCDate() + count);
  return value.toISOString().slice(0, 10);
}
export function dateRange(start, end) {
  const valid = (date) =>
    /^\d{4}-\d{2}-\d{2}$/.test(date) &&
    Number.isFinite(new Date(`${date}T12:00:00Z`).getTime()) &&
    new Date(`${date}T12:00:00Z`).toISOString().slice(0, 10) === date;
  if (!valid(start) || !valid(end) || end < start)
    throw new Error("Choose valid dates with the end on or after the start.");
  const count =
    Math.round(
      (new Date(`${end}T12:00:00Z`) - new Date(`${start}T12:00:00Z`)) /
        86400000,
    ) + 1;
  if (count > 90) throw new Error("Choose a date range of 90 days or fewer.");
  return Array.from({ length: count }, (_, index) => {
    const key = addDays(start, index);
    return {
      key,
      label: new Intl.DateTimeFormat("en-US", {
        weekday: "short",
        month: "short",
        day: "numeric",
        year: "numeric",
        timeZone: "UTC",
      }).format(new Date(`${key}T12:00:00Z`)),
      weekday: new Intl.DateTimeFormat("en-US", {
        weekday: "short",
        timeZone: "UTC",
      }).format(new Date(`${key}T12:00:00Z`)),
      shortDate: new Intl.DateTimeFormat("en-US", {
        month: "short",
        day: "numeric",
        timeZone: "UTC",
      }).format(new Date(`${key}T12:00:00Z`)),
    };
  });
}
