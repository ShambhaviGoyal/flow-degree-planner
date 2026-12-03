import assert from "node:assert/strict";
import vm from "node:vm";
import { createRequire } from "node:module";
const { build } = createRequire(import.meta.resolve("vite"))("esbuild");

async function load(key, href, destination) {
  const result = await build({
    entryPoints: ["src/frontend/lib/schoolRuntime.js"],
    bundle: true,
    write: false,
    format: "iife",
    globalName: "Routing",
    define: { "import.meta.env.VITE_SCHOOL_KEY": JSON.stringify(key) },
  });
  const assigned = [];
  const context = {
    URL,
    window: {
      location: {
        href,
        origin: "https://flow.example",
        assign: (value) => assigned.push(value),
      },
    },
    fetch: async () => ({
      ok: true,
      json: async () => ({ success: true, destination }),
    }),
  };
  vm.runInNewContext(result.outputFiles[0].text, context);
  return { routing: context.Routing, assigned };
}
const base = "https://flow.example/team/";
let { routing, assigned } = await load(
  "",
  base + "app/",
  "/team/schools/buffalo-state/app/#/dashboard",
);
assert.equal(
  routing.schoolEntryUrl("buffalo-state").href,
  base + "schools/buffalo-state/backend/controllers/school-runtime/entry.php",
);
assert.throws(() => routing.schoolEntryUrl("../ub"));
await routing.enterSchoolRuntime("buffalo-state", "test-token");
assert.deepEqual(assigned, [base + "schools/buffalo-state/app/#/dashboard"]);
({ routing } = await load(
  "binghamton",
  base + "schools/binghamton/app/",
  "https://attacker.example/",
));
assert.equal(routing.centralBackend.href, base + "backend/");
assert.equal(routing.schoolRuntime.key, "binghamton");
await assert.rejects(
  routing.enterSchoolRuntime("binghamton", "test-token"),
  /Invalid school destination/,
);
({ routing } = await load(
  "binghamton",
  base + "schools/binghamton/app/",
  "/team/schools/stony-brook/app/",
));
await assert.rejects(
  routing.enterSchoolRuntime("binghamton", "test-token"),
  /Invalid school destination/,
);
console.log("7 school routing and redirect checks passed.");

for (const key of ["", "buffalo-state", "stony-brook", "binghamton"]) {
  for (const route of ["login", "school-login"]) {
    const path = key ? `schools/${key}/app/` : "app/";
    const { routing } = await load(
      key,
      base + path + `?build=test#/${route}`,
      "",
    );
    assert.equal(routing.ubLoginUrl, base + "app/#/login");
  }
}
console.log("8 central UB return-link checks passed.");
