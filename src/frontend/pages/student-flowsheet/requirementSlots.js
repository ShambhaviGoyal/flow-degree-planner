/** A chosen course is rendered through its requirement, never as a second tile. */
export function requirementCourseIds(selected, saved = {}) {
  return new Set(
    [...Object.values(selected), ...Object.values(saved)]
      .map((course) => Number(course?.id))
      .filter((id) => id > 0),
  );
}

export function requirementSlot(group, chosen, planById) {
  if (!chosen) return { ...group, chosenCourse: null };
  const personal = planById.get(Number(chosen.id));
  return {
    ...group,
    credits: chosen.credits,
    status: personal?.status || "planned",
    grade: personal?.grade || null,
    gradeLocked: personal?.gradeLocked || false,
    chosenCourse: { ...chosen, ...personal },
  };
}
