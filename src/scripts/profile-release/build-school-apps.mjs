import { spawnSync } from "node:child_process";
import { resolve, dirname } from "node:path";
import { fileURLToPath } from "node:url";

// Build the shared React application with each school's existing runtime setting.
const root = resolve(dirname(fileURLToPath(import.meta.url)), "../../..");
const output = process.argv[2];
if (!output) throw new Error("Provide an output directory outside the source tree.");
for (const school of ["buffalo-state", "stony-brook", "binghamton"]) {
  const result = spawnSync(process.execPath, [
    resolve(root, "node_modules/vite/bin/vite.js"), "build", "--outDir",
    resolve(output, "schools", school, "app"),
  ], {
    cwd: root,
    env: { ...process.env, VITE_PARTNER_SCHOOLS: "1", VITE_SCHOOL_KEY: school },
    stdio: "inherit",
  });
  if (result.status !== 0) process.exit(result.status || 1);
}
