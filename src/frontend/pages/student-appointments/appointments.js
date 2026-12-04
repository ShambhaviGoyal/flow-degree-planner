export const zone = "America/New_York";
export const dateKey = (value) =>
  new Intl.DateTimeFormat("en-CA", {
    timeZone: zone,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(new Date(value));
export const timeLabel = (value) =>
  new Intl.DateTimeFormat("en-US", {
    timeZone: zone,
    hour: "numeric",
    minute: "2-digit",
  }).format(new Date(value));
export const dayLabel = (date) =>
  new Intl.DateTimeFormat("en-US", {
    timeZone: "UTC",
    weekday: "long",
    month: "long",
    day: "numeric",
  }).format(new Date(`${date}T12:00:00Z`));
export function weekDates(start) {
  return Array.from({ length: 7 }, (_, i) => {
    const d = new Date(`${start}T12:00:00Z`);
    d.setUTCDate(d.getUTCDate() + i);
    return d.toISOString().slice(0, 10);
  });
}
export function moveWeek(start, direction) {
  const d = new Date(`${start}T12:00:00Z`);
  d.setUTCDate(d.getUTCDate() + 7 * direction);
  return d.toISOString().slice(0, 10);
}
// Sample data is explicitly isolated from server requests and persisted only in the browser session.
export function previewAppointments() {
  const start = dateKey(new Date());
  const days = weekDates(start);
  const offset = new Intl.DateTimeFormat("en-US", {
    timeZone: zone,
    timeZoneName: "longOffset",
  })
    .formatToParts(new Date(`${start}T12:00:00Z`))
    .find((p) => p.type === "timeZoneName")
    .value.replace("GMT", "");
  return {
    advisors: [
      { id: 1, name: "Jordan Lee", email: "jordan@example.com" },
      { id: 2, name: "Taylor Morgan", email: "taylor@example.com" },
    ],
    slots: days.slice(1, 6).flatMap((date, index) =>
      [9, 10, 13, 14].map((hour, i) => ({
        id: index * 4 + i + 1,
        advisorId: (index % 2) + 1,
        startsAt: new Date(
          `${date}T${String(hour).padStart(2, "0")}:00:00${offset}`,
        ).toISOString(),
        endsAt: new Date(
          `${date}T${String(hour).padStart(2, "0")}:30:00${offset}`,
        ).toISOString(),
      })),
    ),
    appointments: [],
    csrfToken: null,
  };
}
