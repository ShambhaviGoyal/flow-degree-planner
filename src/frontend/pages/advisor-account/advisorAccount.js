export function monthLabel(value) {
  if (!/^[0-9]{4}-(0[1-9]|1[0-2])$/.test(value)) return "";
  return new Date(value + "-02T12:00:00").toLocaleDateString(undefined, {
    month: "short",
    year: "numeric",
  });
}
export function profileDateLabel(value) {
  if (!value) return "";
  const date = new Date(
    value.replace(" ", "T") + (value.includes("Z") ? "" : "Z"),
  );
  return Number.isNaN(date.getTime())
    ? ""
    : date.toLocaleDateString(undefined, {
        month: "short",
        day: "numeric",
        year: "numeric",
      });
}
