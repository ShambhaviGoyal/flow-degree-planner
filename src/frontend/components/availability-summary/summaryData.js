const dateFormatter = new Intl.DateTimeFormat("en-CA", {
  timeZone: "America/New_York",
  year: "numeric",
  month: "2-digit",
  day: "2-digit",
});
const timeFormatter = new Intl.DateTimeFormat("en-GB", {
  timeZone: "America/New_York",
  hour: "2-digit",
  minute: "2-digit",
  hourCycle: "h23",
});
export function summaryDate(value) {
  return dateFormatter.format(new Date(value));
}
export function meetingsInRange(meetings, start, end, field = "startsAt") {
  return meetings.filter((meeting) => {
    const timestamp =
      field === "starts_at"
        ? meeting[field].replace(" ", "T") + "Z"
        : meeting[field];
    const date = summaryDate(timestamp);
    return date >= start && date <= (end || start);
  });
}
export function countOpenBlocks(published, requests, start, end) {
  const reservations = requests
    .filter((r) => ["Requested", "Scheduled"].includes(r.status))
    .map((r) => {
      const from = new Date(r.starts_at.replace(" ", "T") + "Z");
      const to = new Date(r.ends_at.replace(" ", "T") + "Z");
      return {
        date: summaryDate(from),
        start: timeFormatter.format(from),
        end: timeFormatter.format(to),
      };
    });
  return [...published].filter((key) => {
    const [date, row] = key.split(":");
    if (date < start || date > (end || start)) return false;
    const time = `${String(7 + Math.floor(Number(row) / 2)).padStart(2, "0")}:${Number(row) % 2 ? "30" : "00"}`;
    return !reservations.some(
      (r) => r.date === date && r.start <= time && r.end > time,
    );
  }).length;
}

export function advisorSlotsInRange(slots, advisorId, start, end) {
  return meetingsInRange(slots, start, end).filter(
    (slot) => slot.advisorId === Number(advisorId),
  );
}
