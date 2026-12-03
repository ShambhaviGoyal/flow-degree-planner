import { createServer } from "vite";
import { fileURLToPath } from "node:url";
const server = await createServer({
  configFile: false,
  root: fileURLToPath(new URL("../../", import.meta.url)),
  server: { host: "127.0.0.1", port: 8799, strictPort: true, hmr: false },
});
await server.listen();
console.log(
  "http://127.0.0.1:8799/src/tests/fixtures/curriculum-requisites.html#/curriculum",
);
