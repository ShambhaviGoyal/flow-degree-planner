import { defineConfig } from "vite";
import { createReadStream } from "node:fs";
import { fileURLToPath } from "node:url";

// Serve the canonical logo in dev/preview without copying it into the bundle.
function serveSharedLogo(server) {
  server.middlewares.use((request, response, next) => {
    if (request.url?.split("?")[0] !== "/assets/images/flow-logo.png") {
      return next();
    }
    const stream = createReadStream(
      fileURLToPath(
        new URL("./src/assets/images/flow-logo.png", import.meta.url),
      ),
    );
    stream.on("error", () => {
      response.statusCode = 404;
      response.end();
    });
    response.setHeader("Content-Type", "image/png");
    stream.pipe(response);
  });
}

export default defineConfig({
  root: "src/frontend",
  base: "./",
  server: { proxy: { "/backend": "http://127.0.0.1:8080" } },
  plugins: [
    {
      name: "shared-flow-logo",
      configureServer: serveSharedLogo,
      configurePreviewServer: serveSharedLogo,
    },
  ],
  build: { outDir: "../app", emptyOutDir: true },
});
