import { createRequire } from "node:module";
import vm from "node:vm";

const require = createRequire(import.meta.url);
const { build } = createRequire(import.meta.resolve("vite"))("esbuild");
export const schools = ["buffalo-state", "stony-brook", "binghamton"];

// Bundle the actual client modules separately for each deployed school URL.
// Responses are controlled fixtures; no live account or provider is contacted.
export async function schoolClient(school, exports, respond = () => ({})) {
  const result = await build({
    stdin: {
      contents: `export { requestApi } from './src/frontend/lib/api.js';\n${exports}`,
      resolveDir: process.cwd(),
    },
    bundle: true,
    platform: "node",
    format: "cjs",
    write: false,
    loader: { ".css": "empty", ".png": "dataurl" },
    define: {
      "import.meta.env": JSON.stringify({ VITE_SCHOOL_KEY: school }),
      "import.meta.glob": "__schoolFixtureGlob",
      "process.env.NODE_ENV": JSON.stringify("test"),
    },
  });
  const calls = [];
  const events = [];
  const backend = `https://flow.example/team/schools/${school}/backend/`;
  const module = { exports: {} };
  const context = {
    module,
    exports: module.exports,
    require,
    console,
    process,
    Buffer,
    URL,
    URLSearchParams,
    TextEncoder,
    TextDecoder,
    ReadableStream,
    setTimeout,
    clearTimeout,
    setImmediate,
    clearImmediate,
    queueMicrotask,
    Event,
    // Vite navigation extensions are outside the isolated group-card fixture.
    __schoolFixtureGlob: () => ({}),
    window: {
      location: {
        href: `https://flow.example/team/schools/${school}/app/?build=test#/home`,
      },
      dispatchEvent: (event) => events.push(event.type),
    },
    fetch: async (url, options) => {
      const call = { url: String(url), ...options };
      calls.push(call);
      const { status = 200, body = {} } = respond(call);
      return {
        ok: status >= 200 && status < 300,
        status,
        json: async () => body,
      };
    },
  };
  vm.runInNewContext(result.outputFiles[0].text, context);
  return { ...module.exports, calls, events, backend };
}
