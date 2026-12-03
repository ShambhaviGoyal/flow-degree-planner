import assert from "node:assert/strict";
import { mkdtempSync, readFileSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { fileURLToPath } from "node:url";
import { spawnSync } from "node:child_process";

const root = fileURLToPath(new URL("../../../", import.meta.url));
for (const flag of [undefined, "0"]) {
  const output = mkdtempSync(join(tmpdir(), "flow-default-build-"));
  try {
    const env = { ...process.env };
    delete env.VITE_PARTNER_SCHOOLS;
    delete env.VITE_SCHOOL_KEY;
    if (flag !== undefined) env.VITE_PARTNER_SCHOOLS = flag;
    const built = spawnSync(process.execPath, [join(root, "node_modules/vite/bin/vite.js"), "build", "--outDir", output], { cwd: root, env, encoding: "utf8" });
    assert.equal(built.status, 0, built.stdout + built.stderr);
    const html = readFileSync(join(output, "index.html"), "utf8");
    const script = html.match(/src="([^\"]+\.js)"/)[1];
    const bundle = readFileSync(join(output, script), "utf8");
    assert.equal(bundle.includes("Not a UB student or faculty member? Click here"), flag !== "0", "A normal build must retain school login; only an explicit disable may hide it.");
  } finally {
    rmSync(output, { recursive: true, force: true });
  }
}
console.log("2 default-build school-entry checks passed");
