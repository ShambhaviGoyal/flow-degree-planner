import test from 'node:test';
import assert from 'node:assert/strict';
import { creditProgress } from '../frontend/pages/student-flowsheet/creditProgress.js';
test('required/completed API credits produce remaining credits and progress',()=>{
 assert.deepEqual(creditProgress(120,63),{remaining:57,percent:52.5});
 assert.deepEqual(creditProgress(12.5,3),{remaining:9.5,percent:24});
});
test('zero and excess earned credits are handled without misleading progress',()=>{
 assert.deepEqual(creditProgress(120,0),{remaining:120,percent:0});
 assert.deepEqual(creditProgress(120,123),{remaining:0,percent:100});
 assert.deepEqual(creditProgress(0,0),{remaining:0,percent:null});
});
test('missing or invalid values do not invent a credit target',()=>{
 for(const value of [null,undefined,NaN,Infinity,-1,'120']) {
  assert.deepEqual(creditProgress(value,63),{remaining:null,percent:null});
  assert.deepEqual(creditProgress(120,value),{remaining:null,percent:null});
 }
});
