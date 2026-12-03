// Forecast requirement credits; these are not completed/earned credits.
export function itemCreditRange(item, catalog) {
  if (item.kind === "course")
    return { min: Number(item.credits), max: Number(item.credits) };
  if (item.creditMinimum != null && item.creditMaximum != null)
    return { min: Number(item.creditMinimum), max: Number(item.creditMaximum) };
  const choices = catalog.filter(
    (c) =>
      item.courseIds.includes(c.id) && !item.excludedCourseIds.includes(c.id),
  );
  const credits = choices
    .map((c) => Number(c.credits))
    .filter((n) => Number.isFinite(n) && n > 0);
  return credits.length
    ? {
        min: Math.min(...credits),
        max: Math.max(...credits),
        variable: choices.some((c) => Number(c.credits) <= 0),
      }
    : { min: 0, max: 0, variable: true };
}
export function sumCreditRanges(items, catalog) {
  return items.reduce(
    (sum, item) => {
      const r = itemCreditRange(item, catalog);
      return {
        min: sum.min + r.min,
        max: sum.max + r.max,
        variable: sum.variable || r.variable,
      };
    },
    { min: 0, max: 0, variable: false },
  );
}
export function formatCreditRange(range) {
  const label =
    range.min === range.max
      ? `${range.min}`
      : range.max - range.min === 1 && Number.isInteger(range.min)
        ? `${range.min} or ${range.max}`
        : `${range.min}–${range.max}`;
  return label;
}
