import assert from "node:assert/strict";
import {verifySavedProgram} from "../frontend/pages/degree-programs/saveContract.js";
verifySavedProgram({courses:[]}, {courses:[], requirements:[], placements:[]});
const program = {courses:[{id:1},{id:2}], requirements:[{id:"requirement-one",name:"Elective",description:"",courseIds:[1,2],excludedCourseIds:[]}],placements:[{itemId:"course-1",yearNumber:1,semester:"Fall"}]};
assert.throws(() => verifySavedProgram(program,{courses:program.courses}), /older degree-program API/);
assert.throws(() => verifySavedProgram(program,{...program,placements:[]}), /did not retain/);
assert.throws(() => verifySavedProgram(program,{...program,requirements:[]}), /did not retain/);
verifySavedProgram(program,{...program,courses:[{id:2},{id:1}],requirements:[{...program.requirements[0],courseIds:[2,1]}]});
console.log("Save contract tests passed: outdated backend and lost placements/requirements rejected; reordered persisted data accepted.");

const { removeStalePlacements } = await import('../frontend/pages/degree-programs/saveContract.js');
const current = {courses:[{id:113},{id:114}],requirements:[{id:'requirement-finance'}],placements:[
 {itemId:'course-57',yearNumber:1,semester:'Spring'},
 {itemId:'course-68',yearNumber:1,semester:'Fall'},
 {itemId:'course-113',yearNumber:1,semester:'Fall'},
 {itemId:'course-114',yearNumber:1,semester:'Spring'},
 {itemId:'requirement-finance',yearNumber:4,semester:'Spring'}
]};
assert.deepEqual(removeStalePlacements(current).placements.map(p=>p.itemId), ['course-113','course-114','requirement-finance']);
assert.equal(current.placements.length,5);
assert.equal(removeStalePlacements({...current,placements:[current.placements[2],current.placements[2]]}).placements.length,2);
const ranged={...program,requirements:[{...program.requirements[0],creditMinimum:3,creditMaximum:5}]};
verifySavedProgram(ranged,structuredClone(ranged));
assert.throws(()=>verifySavedProgram(ranged,program),/did not retain/);
console.log('Credit bounds must survive save verification.');
