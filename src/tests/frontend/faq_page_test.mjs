import test from "node:test";
import assert from "node:assert/strict";
import {
  categories,
  faqs,
  filterFaqs,
  groupByCategory,
} from "../../frontend/pages/faq/faqData.js";

test("every FAQ has a unique id, a known category and non-empty text", () => {
  const ids = new Set();
  for (const item of faqs) {
    assert.ok(!ids.has(item.id), `duplicate id ${item.id}`);
    ids.add(item.id);
    assert.ok(categories.some((c) => c.id === item.category));
    assert.ok(["student", "advisor", "all"].includes(item.audience));
    assert.ok(item.question.trim() && item.answer.trim());
  }
});

test("the page covers support programs, degree planning and advising", () => {
  const groups = groupByCategory(faqs).map((g) => g.id);
  for (const id of ["support", "degree-planning", "advising"])
    assert.ok(groups.includes(id), id);
});

test("search matches words in questions and answers, ignoring case", () => {
  const found = filterFaqs(faqs, { query: "PREREQUISITE" });
  assert.ok(found.some((item) => item.id === "prerequisites"));
  assert.deepEqual(filterFaqs(faqs, { query: "zzzxyz" }), []);
});

test("every search word must match", () => {
  const found = filterFaqs(faqs, { query: "meeting advisor" });
  assert.ok(found.length > 0);
  assert.equal(filterFaqs(faqs, { query: "meeting zzzxyz" }).length, 0);
});

test("the audience tab keeps answers for everyone", () => {
  const advisor = filterFaqs(faqs, { audience: "advisor" });
  assert.ok(advisor.every((i) => i.audience !== "student"));
  assert.ok(advisor.some((i) => i.audience === "advisor"));
  const student = filterFaqs(faqs, { audience: "student" });
  assert.ok(student.every((i) => i.audience !== "advisor"));
});

test("empty categories are not shown", () => {
  const groups = groupByCategory(filterFaqs(faqs, { audience: "student" }));
  assert.ok(!groups.some((g) => g.id === "advisors"));
});
