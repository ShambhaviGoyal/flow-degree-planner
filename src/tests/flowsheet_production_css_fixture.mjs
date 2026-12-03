// Run npm run build first, then node src/tests/flowsheet_production_css_fixture.mjs.
// Uses the actual production CSS plus the late route stylesheet used by App.jsx.
import { createServer } from "node:http";
import { readFile, readdir } from "node:fs/promises";
const assets = new URL("../app/assets/", import.meta.url);
const files = await readdir(assets);
const css = (
  await Promise.all(
    files
      .filter((f) => f.endsWith(".css"))
      .map((f) => readFile(new URL(f, assets), "utf8")),
  )
).join("\n");
if (!css) throw new Error("Run npm run build first");
const routeCss = await readFile(
  new URL(
    "../frontend/pages/student-flowsheet/student-flowsheet.css",
    import.meta.url,
  ),
  "utf8",
);
const cases = [
  ["completed", "#d4f3de", "#99d2a9"],
  ["in-progress", "#fbf2cb", "#e0cb83"],
  ["enrolled", "#fbf2cb", "#e0cb83"],
  ["planned", "#e3ebff", "#a4bce3"],
  ["missing", "#f8dadd", "#d99da6"],
  ["failed", "#f8dadd", "#d99da6"],
  ["required", "#eff2f5", "#c1ccd5"],
];
const html = `<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Production flowsheet CSS regression</title><style id="bundle">${css}</style><style id="route">${routeCss}</style></head><body><main class="flow-visual-page"><h1>Production flowsheet CSS regression</h1><p>Actual Vite bundle + App route stylesheet. No API calls or student data.</p><pre id="results">Running</pre><div id="samples"></div></main><script>
const cases = ${JSON.stringify(cases)};
const normalize = hex => 'rgb(' + hex.slice(1).match(/../g).map(x=>parseInt(x,16)).join(', ') + ')';
const samples = document.querySelector('#samples');
let checks=0; const failures=[];
for (const order of ['route-last','bundle-last']) {
 document.head.append(document.querySelector(order==='route-last'?'#route':'#bundle'));
 for (const [status,bg,border] of cases) {
  for (const base of ['flow-visual-tile','flow-visual-key','flow-v3-status-dot']) {
   const el=document.createElement(base==='flow-visual-tile'?'button':'span');
   el.className=base+' '+base+'--'+status;el.textContent=base+' '+status;
   samples.append(el);
   for (const selected of [false,true]) {
    el.classList.toggle('flow-visual-tile--selected',selected && base==='flow-visual-tile');
    const s=getComputedStyle(el);
    checks++;
    if(s.backgroundColor!==normalize(bg) || s.borderTopColor!==normalize(border)) failures.push(order+' '+el.className+': '+s.backgroundColor+' / '+s.borderTopColor);
   }
  }
 }
}
document.querySelector('#results').textContent=(failures.length?'FAIL':'PASS')+' — '+checks+' checks, '+failures.length+' failures\\n'+failures.join('\\n');
</script></body></html>`;
createServer((req, res) => {
  res.writeHead(200, {
    "Content-Type": "text/html; charset=utf-8",
    "Cache-Control": "no-store",
  });
  res.end(html);
}).listen(8797, "127.0.0.1", () =>
  console.log("http://127.0.0.1:8797 — production CSS regression"),
);
