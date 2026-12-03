import test from "node:test";
import assert from "node:assert/strict";
import {
  graphView,
  graphConnections,
  walkGraph,
  timingLabel,
} from "../frontend/pages/curriculum/graph.js";
import { protectedRouteRoles } from "../frontend/lib/routeAccess.js";
const edge = (from, to) => ({ from, to, timing: "before" });
const graph = {
  nodes: ["A", "B", "C", "D", "E", "X"].map((code) => ({ code })),
  edges: [edge("A", "B"), edge("B", "C"), edge("C", "D"), edge("B", "E")],
};
test("full ancestor and descendant chains with branching; no unrelated siblings", () => {
  const view = graphView(graph, "C");
  assert.deepEqual([...view.ancestors.keys()], ["B", "A"]);
  assert.deepEqual([...view.descendants.keys()], ["D"]);
  assert.deepEqual(
    view.nodes.map((n) => n.code),
    ["A", "B", "C", "D"],
  );
  assert.equal(view.edges.length, 3);
  assert.equal(view.cyclic, false);
  assert.ok(view.positions.get("A").x < view.positions.get("B").x);
  assert.ok(view.positions.get("B").x < view.positions.get("C").x);
  assert.deepEqual(
    graphView(graph, "B").nodes.map((n) => n.code),
    ["A", "B", "C", "D", "E"],
  );
});
test("entire curriculum includes disconnected courses", () => {
  assert.equal(graphView(graph, "C", true).nodes.length, 6);
  assert.equal(graphView(graph, "C", true).cyclic, false);
});
test("cycles terminate, preserve every course and warn", () => {
  const cyclic = { ...graph, edges: [...graph.edges, edge("D", "A")] };
  const view = graphView(cyclic, "C");
  assert.equal(view.cyclic, true);
  assert.equal(view.nodes.length, 5);
  assert.equal(view.ancestors.has("C"), false);
  assert.equal(
    new Set([...view.positions.values()].map((p) => `${p.x},${p.y}`)).size,
    5,
  );
});
test("empty graph, explicit isolated course and timing labels", () => {
  assert.equal(graphView({ nodes: [], edges: [] }, "").nodes.length, 0);
  assert.deepEqual(
    graphView(graph, "X").nodes.map((n) => n.code),
    ["X"],
  );
  assert.equal(timingLabel("same"), "Same term");
  assert.equal(timingLabel("before_or_same"), "Before or same term");
  assert.equal(timingLabel("before"), "Before");
  assert.deepEqual(protectedRouteRoles.curriculum, [
    "student",
    "advisor",
    "admin",
  ]);
});
test("shared prerequisites do not duplicate and deep chains have no recursion limit", () => {
  assert.equal(
    walkGraph([edge("A", "B"), edge("A", "B"), edge("B", "C")], "C", true).size,
    2,
  );
  const nodes = Array.from({ length: 1500 }, (_, i) => ({ code: String(i) }));
  const edges = nodes.slice(1).map((n, i) => edge(String(i), n.code));
  const view = graphView({ nodes, edges }, "1499");
  assert.equal(view.ancestors.size, 1499);
  assert.equal(view.nodes.length, 1500);
});

test("shortcut prerequisites keep forward ranks and long connectors stay outside cards", () => {
  const g = {
    nodes: ["A", "B", "C", "D"].map((code) => ({ code })),
    edges: [edge("A", "B"), edge("B", "C"), edge("C", "D"), edge("A", "D")],
  };
  const view = graphView(g, "D");
  for (const e of view.edges)
    assert.ok(view.positions.get(e.from).x < view.positions.get(e.to).x);
  const routes = graphConnections(view);
  assert.equal(routes.connections.length, 4);
  assert.ok(routes.height > view.height);
  for (const e of routes.connections) {
    assert.ok(e.path.startsWith("M"));
    assert.doesNotMatch(e.path, /NaN|undefined|C/);
  }
});
test("parallel rule groups do not paint identical arrows repeatedly; timing alternatives remain", () => {
  const view = graphView(
    {
      nodes: [{ code: "A" }, { code: "B" }],
      edges: [
        edge("A", "B"),
        edge("A", "B"),
        { ...edge("A", "B"), alternative: true },
      ],
    },
    "B",
  );
  const routes = graphConnections(view);
  assert.equal(view.edges.length, 3);
  assert.equal(routes.connections.length, 2);
  assert.equal(routes.connections.filter((e) => e.alternative).length, 1);
});
