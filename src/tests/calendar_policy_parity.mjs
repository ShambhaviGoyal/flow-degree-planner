// Compare complete PHP results from the shared fixtures with the actual JS helper.
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { createServer } from "vite";
const php = JSON.parse(readFileSync(process.argv[2], "utf8"));
const calendar = JSON.parse(
  readFileSync(
    new URL("../backend/config/academic-calendar.json", import.meta.url),
  ),
);
const cases = JSON.parse(
  readFileSync(
    new URL("./fixtures/calendar_policy_cases.json", import.meta.url),
  ),
);
const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
try {
  const { calculateCurrentTerm } =
    await vite.ssrLoadModule("/lib/validation.js");
  assert.equal(php.length, cases.length);
  cases.forEach((item, index) => {
    const config = structuredClone(calendar);
    config.schools[item.school].terms.push(...(item.overrides ?? []));
    assert.deepEqual(
      calculateCurrentTerm(config, item.school, new Date(item.now)),
      php[index],
      item.label,
    );
  });
  console.log(
    `PASS: ${cases.length} complete frontend/backend calendar results match.`,
  );
} finally {
  await vite.close();
}
