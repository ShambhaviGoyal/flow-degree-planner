import { itemCreditRange } from "./creditRanges.js";
export function courseRequisiteInfo(rule) {
  if (rule?.status === "custom")
    return { label: "Custom planning course", details: rule.reviewNotes };
  if (!rule)
    return {
      label: "Prerequisites not verified",
      details: "Advisor verification is required.",
    };
  if (rule.status === "placeholder")
    return {
      label: "Placeholder — choose a real course",
      details: rule.reviewNotes,
    };
  if (rule.status === "unverified")
    return { label: "Prerequisites not verified", details: rule.reviewNotes };
  const hasCourses = (rule.allOf || []).length > 0;
  const hasCredits = Number(rule.minimumCredits || 0) > 0;
  if (
    !hasCourses &&
    !hasCredits &&
    !rule.reviewNotes &&
    !rule.minimumGrade &&
    rule.sourceUrl
  )
    return {
      label: "No prerequisites listed",
      details: "No prerequisites are listed in the reviewed UB catalog entry.",
    };
  const timing = {
    before: "before this course",
    same: "in the same semester",
    before_or_same: "before or alongside this course",
  };
  const details = (rule.allOf || [])
    .map(
      (g) =>
        `(${g.anyOf.join(" or ")}) ${timing[g.timing]}${g.minimumGrade ? `, minimum grade ${g.minimumGrade}` : ""}`,
    )
    .join("; AND ");
  return {
    label:
      hasCourses || hasCredits
        ? "Prerequisites required"
        : "Enrollment conditions apply",
    details: [
      details,
      hasCredits ? `${rule.minimumCredits} prior credits` : "",
      rule.minimumGrade
        ? `Minimum grade ${rule.minimumGrade} for degree credit`
        : "",
      rule.reviewNotes,
    ]
      .filter(Boolean)
      .join(". "),
  };
}

const termOf = (p) =>
  (p.yearNumber - 1) * 2 + (p.semester === "Spring" ? 1 : 0);
export function evaluateProgramRequisites(program, catalog, rules) {
  const courses = new Map(
    [...catalog, ...program.courses].map((c) => [c.id, c]),
  );
  const scheduled = new Map();
  const credits = [];
  for (const p of program.placements || []) {
    if (!p.itemId.startsWith("course-")) {
      const requirement = (program.requirements || []).find(
        (r) => r.id === p.itemId,
      );
      if (requirement)
        credits.push({
          term: termOf(p),
          credits: itemCreditRange({ ...requirement, kind: "requirement" }, [
            ...courses.values(),
          ]).min,
        });
      continue;
    }
    const course = courses.get(Number(p.itemId.slice(7)));
    if (!course) continue;
    scheduled.set(course.courseCode, termOf(p));
    credits.push({ term: termOf(p), credits: Number(course.credits) });
  }
  const check = (course, term) => {
    const rule = rules[course.courseCode];
    if (!rule)
      return {
        messages: ["Prerequisites have not been reviewed for this course."],
        reviewNotes: "",
        sourceUrl: "",
      };
    const messages = [];
    if (["unverified", "placeholder"].includes(rule.status))
      messages.push(
        rule.reviewNotes ||
          "Prerequisites have not been reviewed for this course.",
      );
    const timings = {
      before: "in an earlier semester",
      same: "in the same semester",
      before_or_same: "in the same or an earlier semester",
    };
    for (const group of rule.allOf) {
      const satisfied = group.anyOf.some(
        (code) =>
          scheduled.has(code) &&
          (group.timing === "before"
            ? scheduled.get(code) < term
            : group.timing === "same"
              ? scheduled.get(code) === term
              : group.timing === "before_or_same" &&
                scheduled.get(code) <= term),
      );
      if (!satisfied)
        messages.push(
          `Requires ${group.anyOf.join(" or ")} ${timings[group.timing]}.`,
        );
    }
    if (rule.minimumGrade)
      messages.push(
        `Course requires at least ${rule.minimumGrade}; verify the final grade for degree credit.`,
      );
    for (const group of rule.allOf)
      if (group.minimumGrade)
        messages.push(
          `${group.anyOf.join(" or ")} requires at least ${group.minimumGrade}; verify recorded grades.`,
        );
    const prior = credits.reduce(
      (sum, c) => sum + (c.term < term ? c.credits : 0),
      0,
    );
    if (prior < (rule.minimumCredits || 0))
      messages.push(
        `Requires ${rule.minimumCredits} prior credits; this plan has ${prior} minimum earlier planned credits, including requirement minimums. Transfer credit needs advisor review.`,
      );
    return {
      messages,
      reviewNotes: rule.reviewNotes || "",
      sourceUrl: rule.sourceUrl || "",
    };
  };
  const requirements = new Map(
    (program.requirements || []).map((r) => [r.id, r]),
  );
  const result = [];
  for (const p of program.placements || []) {
    if (p.itemId.startsWith("course-")) {
      const course = courses.get(Number(p.itemId.slice(7)));
      if (!course) continue;
      const entry = check(course, termOf(p));
      if (entry.messages.length || entry.reviewNotes)
        result.push({
          itemId: p.itemId,
          courseCode: course.courseCode,
          ...entry,
        });
    } else if (requirements.has(p.itemId)) {
      const r = requirements.get(p.itemId);
      const messages = []; // Validate actual placed courses, not every eligible option.
      result.push({
        itemId: p.itemId,
        courseCode: r.name,
        messages,
        reviewNotes:
          "Requirement minimum credits count toward planned credit thresholds, but an unfilled requirement does not satisfy a specific course prerequisite. Review the selected course and its grade/major restrictions before enrollment.",
        sourceUrl: "",
      });
    }
  }
  return result;
}
