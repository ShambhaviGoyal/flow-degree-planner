import calendar from "../../backend/config/academic-calendar.json";

export const textLength = (value) => [...String(value ?? "")].length;
export function textError(
  value,
  limit,
  label = "This field",
  byteLimit = false,
) {
  const length = byteLimit
    ? new TextEncoder().encode(value).length
    : textLength(value);
  return length > limit
    ? `${label} must be ${limit} ${byteLimit ? "bytes" : "characters"} or fewer. Your input has not been shortened.`
    : "";
}
// Explicit school/year rows replace estimates for that exact term. Missing rows
// repeat the latest verified month/day, retaining its calendar/academic-year offset.
export function calculateCurrentTerm(config, school, now = new Date()) {
  const rows = config.schools[school]?.terms ?? [];
  const today = new Intl.DateTimeFormat("en-CA", {
    timeZone: config.timezone,
    year: "numeric",
    month: "2-digit",
    day: "2-digit",
  }).format(now);
  const calendarYear = Number(today.slice(0, 4));
  const candidates = [];
  for (const term of ["Winter", "Spring", "Summer", "Fall"]) {
    const verified = rows
      .filter((row) => row.term === term)
      .sort((a, b) => a.year - b.year);
    const seed = verified.at(-1);
    if (!seed)
      throw new Error(
        "The institutional calendar configuration is unavailable.",
      );
    for (let year = calendarYear - 1; year <= calendarYear + 1; year++) {
      const exact = verified.find((row) => row.year === year);
      const [seedYear, month, day] = seed.startsOn.split("-").map(Number);
      const startYear = year + seedYear - seed.year;
      // Clamp a February 29 seed to February 28 in non-leap estimate years.
      const lastDay = new Date(Date.UTC(startYear, month, 0)).getUTCDate();
      const startsOn =
        exact?.startsOn ??
        `${String(startYear).padStart(4, "0")}-${String(month).padStart(2, "0")}-${String(Math.min(day, lastDay)).padStart(2, "0")}`;
      candidates.push({
        term,
        year,
        startsOn,
        estimated: !exact,
        basisYear: exact ? year : seed.year,
      });
    }
  }
  candidates.sort((a, b) => a.startsOn.localeCompare(b.startsOn));
  const index = candidates.findLastIndex((row) => row.startsOn <= today);
  if (index < 0 || !candidates[index + 1])
    throw new Error("The institutional calendar configuration is unavailable.");
  const current = candidates[index],
    nextTransition = candidates[index + 1];
  return {
    ...current,
    usesEstimates: current.estimated || nextTransition.estimated,
    nextTransition,
  };
}
export function currentTerm(school = "ub", now = new Date()) {
  return calculateCurrentTerm(calendar, school, now);
}
export function requiresCurrentTerm(
  term,
  year,
  status = "planned",
  saved = null,
) {
  return (
    status !== "completed" &&
    !(
      saved &&
      saved.term === term &&
      String(saved.year) === String(year) &&
      (saved.status ?? status) === status
    )
  );
}
export function termError(
  term,
  year,
  status = "planned",
  saved = null,
  school = "ub",
  now = new Date(),
) {
  const sameDate =
    saved && saved.term === term && String(saved.year) === String(year);
  const same =
    saved &&
    saved.term === term &&
    String(saved.year) === String(year) &&
    (saved.status ?? status) === status;
  if (!/^\d{4}$/.test(String(year))) return "Enter a four-digit year.";
  if (Number(year) < 2016 && !sameDate) return "Year must be 2016 or later.";
  if (same || status === "completed") return "";
  const order = { Winter: 0, Spring: 1, Summer: 2, Fall: 3 };
  if (!(term in order)) return "Select a valid academic term.";
  try {
    const current = currentTerm(school, now);
    return Number(year) * 4 + order[term] <
      current.year * 4 + order[current.term]
      ? "Choose the current institutional term or a later term. Historical courses must be Completed."
      : "";
  } catch (error) {
    return error.message;
  }
}

export function listError(values, limit = 100, count = 50, label = "Items") {
  if (values.length > count)
    return `${label}: use no more than ${count} items.`;
  return values.some((v) => textLength(v.trim()) > limit)
    ? `${label}: each item must be ${limit} characters or fewer.`
    : "";
}
