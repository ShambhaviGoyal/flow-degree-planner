import test from "node:test";
import assert from "node:assert/strict";
import {
  openImportedFlowsheet,
  pendingImportMatches,
} from "../frontend/pages/degree-programs/importedEditor.js";

test("opening imported flowsheet uses server-created CSRF and actual managed ID", async () => {
  const calls = [];
  const url = await openImportedFlowsheet(async (...args) => {
    calls.push(args);
    return calls.length === 1
      ? { csrfToken: "session-token" }
      : { programId: 42 };
  }, "source-key");
  assert.equal(url, "#/edit-degree-program?id=42");
  assert.equal(calls[0].length, 1);
  assert.equal(calls[1][1].method, "POST");
  assert.deepEqual(calls[1][1].fields, {
    action: "program",
    key: "source-key",
  });
  assert.equal(calls[1][1].headers["X-CSRF-Token"], "session-token");
});
test("failed opening never returns a destination", async () => {
  await assert.rejects(
    openImportedFlowsheet(async () => {
      throw new Error("Import unavailable");
    }, "source"),
    /Import unavailable/,
  );
});
test("malformed managed IDs cannot become editor routes", async () => {
  for (const id of [null, "42", -1, 0, "<script>"]) {
    let count = 0;
    await assert.rejects(
      openImportedFlowsheet(
        async () =>
          ++count === 1 ? { csrfToken: "token" } : { programId: id },
        "source",
      ),
      /could not be opened/,
    );
  }
});
const imported = [
  {
    courseCode: "ECO 181",
    title: "Macroeconomics",
    sourceProgram: "Accounting BS",
  },
  {
    courseCode: "ENG 105",
    title: "Writing and Rhetoric",
    sourceProgram: "Accounting BS",
  },
];
test("CSV course list suppresses existing course aliases without overwriting data", () => {
  const before = JSON.stringify(imported);
  assert.deepEqual(
    pendingImportMatches(imported, [{ courseCode: "eco181" }]).map(
      (c) => c.courseCode,
    ),
    ["ENG 105"],
  );
  assert.equal(JSON.stringify(imported), before);
});
test("CSV course search finds title or program and reports no matches", () => {
  assert.equal(pendingImportMatches(imported, [], "rhetoric").length, 1);
  assert.equal(pendingImportMatches(imported, [], "Accounting BS").length, 2);
  assert.equal(pendingImportMatches(imported, [], "zzzz").length, 0);
});
