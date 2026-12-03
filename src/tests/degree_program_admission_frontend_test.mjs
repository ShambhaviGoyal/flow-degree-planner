import assert from 'node:assert/strict';
import { forAdmission } from '../frontend/pages/degree-programs/admissionView.js';

const catalog = [
  { id: 1, courseCode: 'CSE 115', title: 'Intro' },
  { id: 2, courseCode: 'CSE 116', title: 'Next' },
];
const program = {
  id: 12, name: 'Computer Science', status: 'draft', year: '2026',
  courses: [catalog[0]], requirements: [], placements: [],
  admissionVersions: {
    Fall: {courseIds: [1], requirements: [], placements: [{itemId:'course-1',yearNumber:1,semester:'Fall'}]},
    Spring: {courseIds: [2], requirements: [], placements: [{itemId:'course-2',yearNumber:1,semester:'Spring'}]},
  },
};
const fall = forAdmission(program, 'Fall', catalog);
const spring = forAdmission(program, 'Spring', catalog);
assert.deepEqual(fall.courses.map((c) => c.id), [1]);
assert.deepEqual(spring.courses.map((c) => c.id), [2]);
assert.equal(spring.placements[0].semester, 'Spring');
assert.equal(program.courses[0].id, 1, 'switching must not mutate the saved program object');
assert.equal(fall.id, spring.id, 'admission variants belong to the same annual program');
assert.throws(() => forAdmission(program, 'Spring', [catalog[0]]), /catalog is not fully loaded/);
console.log('PASS: Fall/Spring editor states stay independent and reject missing catalog courses.');
