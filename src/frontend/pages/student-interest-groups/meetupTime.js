const timeZone = "America/New_York";
export function formatMeetupTime(startsAt, endsAt) {
  const start = new Date(startsAt),
    end = new Date(endsAt);
  if (!Number.isFinite(start.getTime()) || !Number.isFinite(end.getTime()))
    return "Schedule unavailable";
  const date = new Intl.DateTimeFormat("en-US", {
    timeZone,
    weekday: "short",
    month: "short",
    day: "numeric",
    year: "numeric",
  });
  const seconds = start.getUTCSeconds() !== 0 || end.getUTCSeconds() !== 0;
  const clock = new Intl.DateTimeFormat("en-US", {
    timeZone,
    hour: "numeric",
    minute: "2-digit",
    ...(seconds ? { second: "2-digit" } : {}),
    hour12: true,
    timeZoneName: "short",
  });
  const parts = (value) =>
    Object.fromEntries(
      clock.formatToParts(value).map((p) => [p.type, p.value]),
    );
  const a = parts(start),
    b = parts(end);
  const time = (p, period = true) =>
    `${p.hour}:${p.minute}${seconds ? `:${p.second}` : ""}${period ? ` ${p.dayPeriod}` : ""}`;
  if (date.format(start) === date.format(end))
    return `${date.format(start)} ${time(a, a.dayPeriod !== b.dayPeriod || a.timeZoneName !== b.timeZoneName)}${a.timeZoneName !== b.timeZoneName ? ` ${a.timeZoneName}` : ""} - ${time(b)} ${b.timeZoneName}`;
  return `${date.format(start)} ${time(a)} ${a.timeZoneName} - ${date.format(end)} ${time(b)} ${b.timeZoneName}`;
}

// datetime-local has no timezone. Match the entered wall time against both ET
// offsets, rejecting the missing or repeated hour at DST transitions.
export function easternLocalToUtc(value) {
  const match = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?$/.exec(
    value,
  );
  if (!match) return null;
  const [, year, month, day, hour, minute] = match.map(Number);
  const second = match[6] ? Number(match[6]) : 0;
  const wall = Date.UTC(year, month - 1, day, hour, minute, second);
  if (
    new Date(wall).toISOString().slice(0, value.length) !== value ||
    year < 100
  )
    return null;
  const formatter = new Intl.DateTimeFormat("en-CA", {
    timeZone,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
    hour: "2-digit",
    minute: "2-digit",
    second: "2-digit",
    hourCycle: "h23",
  });
  const matches = [4, 5]
    .map((offset) => new Date(wall + offset * 60 * 60 * 1000))
    .filter((candidate) => {
      const parts = Object.fromEntries(
        formatter
          .formatToParts(candidate)
          .map(({ type, value: part }) => [type, part]),
      );
      return (
        `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}` ===
        (match[6] ? value : `${value}:00`)
      );
    });
  return matches.length === 1
    ? matches[0].toISOString().replace(".000Z", "Z")
    : null;
}

export function validateProposedSlot(start, end) {
  if (!start || !end) return { error: "Enter both start and end times in ET." };
  const startsAt = easternLocalToUtc(start);
  const endsAt = easternLocalToUtc(end);
  if (!startsAt || !endsAt)
    return {
      error:
        "Choose valid Eastern times outside the daylight saving time changeover hour.",
    };
  if (Date.parse(endsAt) <= Date.parse(startsAt))
    return { error: "End time must be after start time." };
  if (Date.parse(startsAt) <= Date.now())
    return { error: "Proposed slots must start in the future." };
  return { startsAt, endsAt, error: "" };
}

export function utcToEasternInput(value) {
  const parts = Object.fromEntries(
    new Intl.DateTimeFormat("en-CA", {
      timeZone,
      year: "numeric",
      month: "2-digit",
      day: "2-digit",
      hour: "2-digit",
      minute: "2-digit",
      second: "2-digit",
      hourCycle: "h23",
    })
      .formatToParts(new Date(value))
      .map(({ type, value }) => [type, value]),
  );
  return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}`;
}
