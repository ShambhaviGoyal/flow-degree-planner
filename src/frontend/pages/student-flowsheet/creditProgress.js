/** Missing data is not zero. Extra earned credits never produce negative remaining credits. */
export function creditProgress(required, completed) {
  const valid = (n) => typeof n === "number" && Number.isFinite(n) && n >= 0;
  if (!valid(required) || !valid(completed)) return { remaining: null, percent: null };
  return {
    remaining: Math.max(0, required - completed),
    percent: required > 0 ? Math.min(100, (completed / required) * 100) : null,
  };
}
