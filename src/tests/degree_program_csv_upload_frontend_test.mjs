import test from "node:test";
import assert from "node:assert/strict";
import {
  csvColumns,
  csvFileError,
  maxCsvBytes,
  requestProgramImport,
} from "../frontend/pages/degree-programs/csvUpload.js";
test("file checks accept CSV only and enforce nonempty 1 MB boundary", () => {
  assert.match(csvFileError(null), /Choose/);
  assert.match(csvFileError({ name: "program.numbers", size: 100 }), /Export/);
  assert.match(csvFileError({ name: "program.csv", size: 0 }), /nonempty/);
  assert.match(
    csvFileError({ name: "program.csv", size: maxCsvBytes + 1 }),
    /1 MB/,
  );
  assert.equal(csvFileError({ name: "PROGRAM.CSV", size: maxCsvBytes }), "");
  assert.equal(csvColumns.length, 10);
});
test("upload sends actual multipart file and metadata with session CSRF; errors propagate", async () => {
  const originalFetch = globalThis.fetch,
    originalWindow = globalThis.window;
  let captured;
  globalThis.window = {
    location: { href: "https://example.test/team/app/#/degree-programs" },
  };
  globalThis.fetch = async (url, options) => {
    captured = { url: String(url), ...options };
    return {
      ok: true,
      json: async () => ({ success: true, summary: { courseCount: 1 } }),
    };
  };
  try {
    const file = new Blob(["course data"], { type: "text/csv" });
    await requestProgramImport({
      file,
      name: "Example",
      degreeType: "Bachelor of Science",
      year: "2026",
      action: "validate",
      token: "token",
    });
    assert.equal(
      captured.url,
      "https://example.test/team/backend/controllers/degree-programs/import-csv.php",
    );
    assert(captured.body instanceof FormData);
    assert.equal(captured.body.get("name"), "Example");
    assert.equal(await captured.body.get("file").text(), "course data");
    assert.equal(captured.headers["X-CSRF-Token"], "token");
    assert.equal(captured.credentials, "same-origin");
    assert(!("Content-Type" in captured.headers));
    globalThis.fetch = async () => ({
      ok: false,
      json: async () => ({ success: false, message: "Program already exists" }),
    });
    await assert.rejects(
      requestProgramImport({ file, action: "import", token: "token" }),
      /already exists/,
    );
    globalThis.fetch = async () => ({
      ok: false,
      json: async () => {
        throw Error("HTML");
      },
    });
    await assert.rejects(
      requestProgramImport({ file, action: "validate", token: "token" }),
      /updated import PHP/,
    );
  } finally {
    globalThis.fetch = originalFetch;
    globalThis.window = originalWindow;
  }
});
