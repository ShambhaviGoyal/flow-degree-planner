// Run from any directory with node /path/to/repo/src/tests/degree_program_pagination_fixture.mjs.
import { fileURLToPath } from "node:url";
import { createServer } from "vite";

const server = await createServer({
  configFile: false,
  root: fileURLToPath(new URL("../../", import.meta.url)),
  server: { host: "127.0.0.1", port: 8794, strictPort: true },
});
await server.listen();
console.log(
  "Task 274 fixture: http://127.0.0.1:8794/src/tests/fixtures/degree_program_pagination.html#/degree-programs",
);
