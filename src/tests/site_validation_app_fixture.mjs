// Actual Flow App, served locally against an explicitly staged disposable PHP backend.
import { createServer } from "vite";
const target = process.env.FLOW_VALIDATION_BACKEND || "http://127.0.0.1:8801";
if (!["127.0.0.1", "localhost"].includes(new URL(target).hostname))
  throw Error("Local review backend only");
const server = await createServer({
  server: {
    host: "127.0.0.1",
    port: 8802,
    strictPort: true,
    hmr: false,
    proxy: { "/backend": target, "/__review": target },
  },
});
await server.listen();
console.log("Actual Flow review app: http://127.0.0.1:8802/");
