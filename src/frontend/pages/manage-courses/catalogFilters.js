export const courseSubject = (code) =>
  String(code || "")
    .trim()
    .split(/\s|(?=\d)/)[0];
export function hasRequirements(rule) {
  return Boolean(
    rule &&
    (rule.allOf?.length ||
      rule.minimumGrade ||
      Number(rule.minimumCredits) > 0 ||
      rule.reviewNotes),
  );
}
export function filterCourses(
  courses,
  { search = "", subject = "", program = "", requirements = "" },
  metadata = {},
) {
  const words = search.trim().toLowerCase().split(/\s+/).filter(Boolean);
  const members = new Set((metadata.members?.[program] || []).map(Number));
  return courses
    .filter((course) => {
      const text =
        `${course.courseCode} ${course.title} ${course.description || ""}`.toLowerCase();
      return (
        words.every((word) => text.includes(word)) &&
        (!subject || courseSubject(course.courseCode) === subject) &&
        (!program || members.has(Number(course.id))) &&
        (!requirements ||
          (requirements === "with"
            ? hasRequirements(metadata.rules?.[course.courseCode])
            : !hasRequirements(metadata.rules?.[course.courseCode])))
      );
    })
    .sort((a, b) => a.courseCode.localeCompare(b.courseCode));
}
export function coursePage(courses, requestedPage, size) {
  const pages = Math.max(1, Math.ceil(courses.length / size));
  const page = Math.min(Math.max(1, requestedPage), pages);
  return {
    page,
    pages,
    courses: courses.slice((page - 1) * size, page * size),
  };
}
export const courseGrades = [
  "A+",
  "A",
  "A-",
  "B+",
  "B",
  "B-",
  "C+",
  "C",
  "C-",
  "D+",
  "D",
  "D-",
];
export const emptyRule = () => ({
  allOf: [],
  minimumCredits: 0,
  minimumGrade: "",
  reviewNotes: "",
  sourceUrl: "",
  catalogYear: "",
});
export function courseCsvTemplate() {
  const rule = {
    allOf: [{ anyOf: ["CSE 115"], timing: "before", minimumGrade: "C" }],
    minimumCredits: 0,
    minimumGrade: "C",
    reviewNotes: "",
  };
  const quote = (value) => `"${String(value).replaceAll('"', '""')}"`;
  return (
    [
      ["course_code", "title", "credits", "description", "requirements_json"],
      [
        "CSE 116",
        "Introduction to Computer Science II",
        "4",
        "Replace this example with your course details.",
        JSON.stringify(rule),
      ],
    ]
      .map((row) => row.map(quote).join(","))
      .join("\r\n") + "\r\n"
  );
}
