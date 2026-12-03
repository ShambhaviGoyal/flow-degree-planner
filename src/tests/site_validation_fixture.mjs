// Local UI fixtures only. Does not connect to PHP or any database.
import { fileURLToPath } from "node:url";
import { createServer } from "vite";
const port = Number(process.env.FLOW_VALIDATION_PORT || 8798);
const server = await createServer({
  configFile: false,
  root: fileURLToPath(new URL("../../", import.meta.url)),
  server: { host: "127.0.0.1", port, strictPort: true, hmr: false },
});
await server.listen();
console.log(
  `Local validation fixture: http://127.0.0.1:${port}/src/tests/fixtures/site_validation.html`,
);
