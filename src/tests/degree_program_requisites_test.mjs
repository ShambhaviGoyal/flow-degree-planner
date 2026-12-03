import assert from "node:assert/strict";
import { evaluateProgramRequisites as check } from "../frontend/pages/degree-programs/requisiteChecks.js";
const catalog = [
  { id: 1, courseCode: "BAS 101", credits: 4 },
  { id: 2, courseCode: "ADV 301", credits: 3 },
  { id: 3, courseCode: "LAB 301", credits: 1 },
  { id: 4, courseCode: "ALT 101", credits: 4 },
  { id: 5, courseCode: "NEW 301", credits: 3 },
];
const group = (anyOf, timing) => ({ anyOf, timing });
const rules = {
  "BAS 101": { allOf: [], minimumCredits: 0, reviewNotes: "" },
  "ADV 301": {
    allOf: [
      group(["BAS 101", "ALT 101"], "before"),
      group(["LAB 301"], "same"),
    ],
    minimumCredits: 4,
    reviewNotes: "Minimum grade and major need advisor review.",
  },
  "LAB 301": {
    allOf: [group(["ADV 301"], "same")],
    minimumCredits: 0,
    reviewNotes: "",
  },
};
const placement = (id, year = 1, semester = "Fall") => ({
  itemId: `course-${id}`,
  yearNumber: year,
  semester,
});
const program = {
  courses: catalog,
  requirements: [],
  placements: [placement(2)],
};
assert.equal(check(program, catalog, rules)[0].messages.length, 3);
program.placements = [placement(1), placement(2, 2), placement(3, 2)];
assert.equal(
  check(program, catalog, rules).find((r) => r.courseCode === "ADV 301")
    .messages.length,
  0,
);
program.placements[0] = placement(1, 2);
assert.match(
  check(program, catalog, rules).find((r) => r.courseCode === "ADV 301")
    .messages[0],
  /earlier semester/,
);
program.placements = [placement(4), placement(2, 2), placement(3, 2)];
assert.equal(
  check(program, catalog, rules).find((r) => r.courseCode === "ADV 301")
    .messages.length,
  0,
);
program.placements[2] = placement(3);
assert.match(
  check(program, catalog, rules).find((r) => r.courseCode === "ADV 301")
    .messages[0],
  /same semester/,
);
program.placements = program.placements.filter((p) => p.itemId !== "course-4");
assert.ok(
  check(program, catalog, rules).find((r) => r.courseCode === "ADV 301")
    .messages.length >= 2,
);
program.placements = [placement(5)];
assert.match(
  check(program, catalog, rules)[0].messages[0],
  /not been reviewed/,
);
program.requirements = [
  {
    id: "requirement-test",
    name: "Choice",
    courseIds: [2, 1],
    excludedCourseIds: [2],
  },
];
program.placements = [
  { itemId: "requirement-test", yearNumber: 1, semester: "Fall" },
  placement(2, 2),
  placement(3, 2),
];
assert.equal(
  check(program, catalog, rules).find((r) => r.itemId === "requirement-test")
    .messages.length,
  0,
);
assert.ok(
  check(program, catalog, rules).find((r) => r.courseCode === "ADV 301")
    .messages.length > 0,
);
rules["ADV 301"].allOf = [group(["BAS 101"], "before_or_same")];
rules["ADV 301"].minimumCredits = 0;
program.placements = [placement(1, 2), placement(2, 2)];
assert.equal(
  check(program, catalog, rules).find((r) => r.courseCode === "ADV 301")
    .messages.length,
  0,
);
console.log(
  "Prerequisite tests passed: earlier vs concurrent, OR alternatives, thresholds, moves/removals, unknown courses, excluded options, and unfilled requirements.",
);

const { courseRequisiteInfo } = await import('../frontend/pages/degree-programs/requisiteChecks.js');
assert.equal(courseRequisiteInfo({ allOf: [], minimumCredits: 0, reviewNotes: '', sourceUrl: 'https://catalogs.buffalo.edu/example' }).label, 'No prerequisites listed');
assert.equal(courseRequisiteInfo(null).label, 'Prerequisites not verified');
assert.equal(courseRequisiteInfo({ allOf: [], minimumCredits: 0, reviewNotes: 'Placement score required.' }).label, 'Enrollment conditions apply');
assert.match(courseRequisiteInfo({ status: 'placeholder', reviewNotes: 'Choose a real course.' }).label, /Placeholder/);
assert.equal(courseRequisiteInfo({ status: 'unverified', allOf: [], reviewNotes: '' }).label, 'Prerequisites not verified');
const unverified = { ...rules, 'NEW 301': {status:'unverified',allOf:[],reviewNotes:'Verify catalog identity.'} };
assert.match(check({...program,placements:[placement(5)]},catalog,unverified)[0].messages[0], /Verify catalog identity/);

const creditCatalog=[{id:1,courseCode:'EARLY 100',credits:25},{id:2,courseCode:'CHOICE 100',credits:3},{id:3,courseCode:'CHOICE 200',credits:5},{id:4,courseCode:'TARGET 200',credits:3}];
const creditRules={'TARGET 200':{allOf:[],minimumCredits:30}};
const creditProgram={courses:creditCatalog,requirements:[
 {id:'requirement-a',name:'A',courseIds:[2,3],excludedCourseIds:[]},
 {id:'requirement-b',name:'B',courseIds:[3],excludedCourseIds:[],creditMinimum:3,creditMaximum:5}
],placements:[
 {itemId:'course-1',yearNumber:1,semester:'Fall'},
 {itemId:'requirement-a',yearNumber:1,semester:'Spring'},
 {itemId:'requirement-b',yearNumber:1,semester:'Spring'},
 {itemId:'course-4',yearNumber:2,semester:'Fall'}
]};
const targetMessages=()=>check(creditProgram,creditCatalog,creditRules).find(r=>r.courseCode==='TARGET 200')?.messages || [];
assert.equal(targetMessages().length,0);
creditProgram.placements[2].yearNumber=2;creditProgram.placements[2].semester='Fall';
assert.equal(targetMessages().length,1);
creditProgram.placements[2].yearNumber=1;creditProgram.placements[2].semester='Spring';
creditRules['TARGET 200'].allOf=[{anyOf:['CHOICE 100'],timing:'before'}];
assert.equal(targetMessages().length,1);
console.log('PASS: minimum requirement credits count before the target semester without satisfying named course prerequisites.');
assert.ok(check(creditProgram,creditCatalog,creditRules).filter(r=>r.itemId.startsWith('requirement-')).every(r=>r.messages.length===0));
console.log('PASS: unselected requirement options do not emit prerequisite warnings.');
