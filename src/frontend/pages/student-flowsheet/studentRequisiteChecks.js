/**
 * Student-side planning hints using the SAME curated allOf/anyOf/timing rule format
 * as advisor requisiteChecks.js. No parsed free-text prerequisites are auto-passed.
 * These are forecasts, not HUB enrollment eligibility or an official degree audit.
 */
import { courseRequisiteInfo } from "../degree-programs/requisiteChecks.js";

const TERM_INDEX = { Winter: 0, Spring: 1, Summer: 2, Fall: 3 };
const NOT_PASSED = new Set(["F", "U", "W", "I"]);
const GRADE_RANK = {
  "A+": 12,
  A: 12,
  "A-": 11,
  "B+": 10,
  B: 9,
  "B-": 8,
  "C+": 7,
  C: 6,
  "C-": 5,
  "D+": 4,
  D: 3,
  "D-": 2,
  F: 0,
};

// Explicitly documented minimum-grade conditions in migration 021.
// No guesswork is applied to other natural-language reviewNotes.
export const VERIFIED_ACCOUNTING_GRADE_FLOORS = {
  "MGA 301": { "MGA 201": "B", "MGA 202": "B" },
  "MGA 311": { "MGA 201": "B", "MGA 202": "B" },
  "MGA 302": { "MGA 301": "C", "MGA 311": "C" },
  "MGA 312": { "MGA 301": "C", "MGA 311": "C" },
  "MGA 402": { "MGA 301": "C", "MGA 302": "C", "MGA 311": "C", "MGA 312": "C" },
  "MGA 403": { "MGA 301": "C", "MGA 302": "C", "MGA 311": "C", "MGA 312": "C" },
  "MGA 404": { "MGA 301": "C", "MGA 302": "C", "MGA 311": "C", "MGA 312": "C" },
};

export function studentTermRank(entry) {
  const year = Number(entry?.year);
  const term = String(entry?.term ?? "");
  return Number.isInteger(year) && Object.hasOwn(TERM_INDEX, term)
    ? year * 4 + TERM_INDEX[term]
    : null;
}

export function studentRequirementCalendarYear(
  startYear,
  admissionTerm,
  yearNumber,
  semester,
) {
  const cohort = Number(startYear);
  const y = Number(yearNumber);
  if (!Number.isInteger(cohort) || !Number.isInteger(y) || y < 1 || y > 4)
    return null;
  if (
    !["Spring", "Fall"].includes(admissionTerm) ||
    !["Spring", "Fall"].includes(semester)
  )
    return null;
  return (
    cohort + y - (admissionTerm === "Spring" ? 1 : semester === "Fall" ? 1 : 0)
  );
}

export function evaluateStudentPlanRequisites(
  entries,
  rules,
  requirementGroups = [],
  choices = {},
  startYear = null,
  admissionTerm = "Fall",
) {
  const catalog = Array.isArray(entries)
    ? entries.filter((e) => e?.courseCode && studentTermRank(e) !== null)
    : [];
  const byId = new Map(catalog.map((e) => [Number(e.id), e]));
  const forecast = [...catalog];
  for (const group of requirementGroups) {
    const selected = choices[String(group.id)];
    if (!selected || byId.has(Number(selected.id))) continue;
    const year = studentRequirementCalendarYear(
      startYear,
      admissionTerm,
      group.yearNumber,
      group.semester,
    );
    if (year === null) continue;
    forecast.push({
      ...selected,
      term: group.semester,
      year,
      status: "planned",
      grade: null,
    });
  }
  const byCode = new Map();
  for (const course of forecast) {
    const code = String(course.courseCode).trim().toUpperCase();
    const list = byCode.get(code) || [];
    list.push(course);
    byCode.set(code, list);
  }
  const reports = [];
  for (const target of forecast) {
    const code = String(target.courseCode).trim().toUpperCase();
    const targetRank = studentTermRank(target);
    const rule = rules?.[code];
    if (!rule || targetRank === null) continue;
    const messages = [];
    if (["placeholder", "unverified"].includes(rule.status)) {
      messages.push(
        "Catalog prerequisites are not verified for this course. Consult an advisor.",
      );
    }
    // Legacy fallback only: an explicit advisor definition can change or remove these floors.
    const floorRules =
      rule.status !== "advisor_reviewed" &&
      !(rule.allOf || []).some((group) => Object.hasOwn(group, "minimumGrade"))
        ? VERIFIED_ACCOUNTING_GRADE_FLOORS[code] || {}
        : {};
    for (const group of rule.allOf || []) {
      const alternatives = Array.isArray(group.anyOf) ? group.anyOf : [];
      const candidateEntries = alternatives
        .flatMap((candidate) => byCode.get(candidate) || [])
        .filter((course) => {
          const rank = studentTermRank(course);
          return (
            rank !== null &&
            (group.timing === "same"
              ? rank === targetRank
              : group.timing === "before_or_same"
                ? rank <= targetRank
                : rank < targetRank)
          );
        });
      const eligible = candidateEntries.filter(
        (course) =>
          !(
            course.status === "completed" &&
            NOT_PASSED.has(String(course.grade || "").toUpperCase())
          ),
      );
      if (!eligible.length) {
        const timing =
          group.timing === "same"
            ? "in the same semester"
            : group.timing === "before_or_same"
              ? "before or alongside this course"
              : "in an earlier semester";
        messages.push(`Requires ${alternatives.join(" or ")} ${timing}.`);
        continue;
      }
      if (
        group.minimumGrade &&
        !eligible.some(
          (course) =>
            course.status === "completed" &&
            (GRADE_RANK[String(course.grade || "").toUpperCase()] ?? -1) >=
              GRADE_RANK[group.minimumGrade],
        )
      ) {
        messages.push(
          `${alternatives.join(" or ")} needs at least ${group.minimumGrade} for ${code}; no qualifying final grade is recorded.`,
        );
      }
      if (eligible.every((course) => course.status !== "completed")) {
        messages.push(
          `${alternatives.join(" or ")} is planned, but successful completion is not yet recorded.`,
        );
      }
    }
    // Only check explicitly curated numeric grade floors, never inferred natural language.
    for (const [prereq, minimum] of Object.entries(floorRules)) {
      const relevant = (byCode.get(prereq) || []).filter(
        (entry) => studentTermRank(entry) < targetRank,
      );
      if (!relevant.length) continue; // prerequisite timing already reports the missing course
      if (
        relevant.some(
          (entry) =>
            entry.status === "completed" &&
            (GRADE_RANK[String(entry.grade || "").toUpperCase()] ?? -1) >=
              GRADE_RANK[minimum],
        )
      )
        continue;
      const attempted = relevant.find((entry) => entry.status === "completed");
      messages.push(
        attempted
          ? `${prereq} needs at least ${minimum} for ${code}; recorded ${attempted.grade || "unknown"}.`
          : `${prereq} needs at least ${minimum} for ${code}; final grade has not been recorded.`,
      );
    }
    if (
      rule.minimumGrade &&
      !(
        target.status === "completed" &&
        (GRADE_RANK[String(target.grade || "").toUpperCase()] ?? -1) >=
          GRADE_RANK[rule.minimumGrade]
      )
    ) {
      messages.push(
        `${code} needs at least ${rule.minimumGrade} for degree credit; ${target.grade ? `recorded ${target.grade}` : "final grade has not been recorded"}.`,
      );
    }
    const prior = forecast.filter(
      (course) =>
        studentTermRank(course) < targetRank &&
        !(
          course.status === "completed" &&
          NOT_PASSED.has(String(course.grade || "").toUpperCase())
        ),
    );
    const forecastCredits = prior.reduce(
      (sum, entry) => sum + (Number(entry.credits) || 0),
      0,
    );
    const neededCredits = Number(rule.minimumCredits || 0);
    if (neededCredits > forecastCredits) {
      messages.push(
        `Requires at least ${neededCredits} prior credits; Flow lists only ${forecastCredits} in earlier planned/completed courses. Transfer credits are not included.`,
      );
    } else if (neededCredits > 0) {
      const earned = prior
        .filter((course) => course.status === "completed")
        .reduce((sum, entry) => sum + (Number(entry.credits) || 0), 0);
      if (earned < neededCredits)
        messages.push(
          `${neededCredits} prior credits are forecast, not yet confirmed earned credits (${earned} recorded completed).`,
        );
    }
    const info = courseRequisiteInfo(rule);
    if (messages.length)
      reports.push({
        id: target.id,
        courseCode: code,
        title: target.title || "",
        messages,
        detail: info.details,
        sourceUrl: rule.sourceUrl || "",
      });
  }
  return reports;
}
