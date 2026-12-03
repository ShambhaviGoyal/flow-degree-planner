import test from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";
import { build } from "esbuild";
import { execFile } from "node:child_process";
import { promisify } from "node:util";
import { mkdtemp, writeFile, rm, access } from "node:fs/promises";
import { tmpdir } from "node:os";
import { join } from "node:path";
import { pathToFileURL } from "node:url";

const run = promisify(execFile);

test("Degree Plan tabs hide panels without unmounting draft content", async () => {
  const server = await createServer({
    server: { middlewareMode: true, hmr: false },
    appType: "custom",
  });
  try {
    const { default: PlanTabs } = await server.ssrLoadModule(
      "/pages/degree-plan/PlanTabs.jsx",
    );
    const props = {
      onChange: () => {},
      requiredCourses: React.createElement("input", {
        "aria-label": "Unsaved requirement choice",
        defaultValue: "draft",
      }),
      yourDegree: React.createElement("p", null, "Saved semester plan"),
    };
    for (const activeTab of ["required", "degree"]) {
      const markup = renderToStaticMarkup(
        React.createElement(PlanTabs, { ...props, activeTab }),
      );
      assert.match(markup, /role="tablist"/);
      assert.match(markup, /Unsaved requirement choice/);
      assert.match(markup, /Saved semester plan/);
      assert.match(
        markup,
        new RegExp(`id="plan-panel-${activeTab}"[^>]*role="tabpanel"[^>]*`),
      );
      assert.match(
        markup,
        new RegExp(
          `id="plan-panel-${activeTab === "required" ? "degree" : "required"}"[^>]*hidden=""`,
        ),
      );
    }
    let selected;
    let focused;
    const originalDocument = globalThis.document;
    globalThis.document = {
      getElementById: (id) => ({
        focus: () => {
          focused = id;
        },
      }),
    };
    try {
      const tablist = PlanTabs({
        ...props,
        activeTab: "required",
        onChange: (next) => {
          selected = next;
        },
      }).props.children[0];
      let prevented = false;
      tablist.props.onKeyDown({
        key: "ArrowRight",
        preventDefault: () => {
          prevented = true;
        },
      });
      assert.equal(selected, "degree");
      assert.equal(focused, "plan-tab-degree");
      assert.equal(prevented, true);
    } finally {
      globalThis.document = originalDocument;
    }
  } finally {
    await server.close();
  }
});

test("mounted Degree Plan tabs retain an unsaved choice and the same input node", async (t) => {
  const chrome = process.env.CHROME_BIN || "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome";
  try { await access(chrome); } catch { t.skip("Chrome is unavailable"); return; }
  const fixture = `
    import React, { useEffect, useState } from "react";
    import { createRoot } from "react-dom/client";
    import PlanTabs from "./src/frontend/pages/degree-plan/PlanTabs.jsx";
    let mounts = 0;
    function Choice() {
      useEffect(() => { mounts++; }, []);
      return <input aria-label="Unsaved requirement choice" defaultValue="initial" />;
    }
    function Harness() {
      const [tab, setTab] = useState("required");
      return <PlanTabs activeTab={tab} onChange={setTab}
        requiredCourses={<Choice />} yourDegree={<p>Saved semester plan</p>} />;
    }
    const frame = () => new Promise(resolve => setTimeout(resolve, 30));
    createRoot(document.getElementById("root")).render(<Harness />);
    (async () => {
      await frame();
      const input = document.querySelector('input[aria-label="Unsaved requirement choice"]');
      input.value = "unsaved choice";
      document.getElementById("plan-tab-degree").click();
      await frame();
      if (!document.getElementById("plan-panel-required").hidden ||
          document.getElementById("plan-panel-degree").hidden ||
          !document.getElementById("plan-panel-degree").textContent.includes("Saved semester plan"))
        throw new Error("Your Degree panel did not render correctly");
      document.getElementById("plan-tab-required").click();
      await frame();
      if (document.getElementById("plan-panel-required").hidden ||
          document.getElementById("plan-panel-degree").hidden === false ||
          document.querySelector('input[aria-label="Unsaved requirement choice"]') !== input ||
          input.value !== "unsaved choice" || mounts !== 1)
        throw new Error("Unsaved choice was remounted or lost");
      document.getElementById("result").textContent = "PASS";
    })().catch(error => { document.getElementById("result").textContent = "FAIL: " + error.message; });
  `;
  const bundle = await build({
    stdin: { contents: fixture, resolveDir: process.cwd(), sourcefile: "plan-tabs-fixture.jsx", loader: "jsx" },
    bundle: true, platform: "browser", format: "iife", write: false, logLevel: "silent",
  });
  const directory = await mkdtemp(join(tmpdir(), "flow-plan-tabs-"));
  try {
    const html = join(directory, "index.html");
    await writeFile(join(directory, "bundle.js"), bundle.outputFiles[0].text);
    await writeFile(html, '<div id="root"></div><div id="result">PENDING</div><script src="bundle.js"></script>');
    const { stdout } = await run(chrome, [
      "--headless=new", "--no-sandbox", "--disable-gpu", "--disable-dev-shm-usage",
      `--user-data-dir=${join(directory, "profile")}`, "--virtual-time-budget=5000",
      "--dump-dom", pathToFileURL(html).href,
    ], { timeout: 20000, maxBuffer: 8 * 1024 * 1024 });
    assert.equal(stdout.match(/<div id="result">([^<]*)<\/div>/)?.[1], "PASS");
  } finally {
    await rm(directory, { recursive: true, force: true });
  }
});
