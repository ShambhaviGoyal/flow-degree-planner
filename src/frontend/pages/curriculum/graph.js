export function walkGraph(edges, start, reverse = false) {
  const adjacent = new Map();
  for (const edge of edges) {
    const from = reverse ? edge.to : edge.from;
    const to = reverse ? edge.from : edge.to;
    if (!adjacent.has(from)) adjacent.set(from, []);
    adjacent.get(from).push(to);
  }
  const distances = new Map([[start, 0]]);
  const queue = [start];
  for (let i = 0; i < queue.length; i++) {
    for (const code of adjacent.get(queue[i]) || []) {
      if (distances.has(code)) continue;
      distances.set(code, distances.get(queue[i]) + 1);
      queue.push(code);
    }
  }
  distances.delete(start);
  return distances;
}

export function graphView(graph, selected, overview = false) {
  const ancestors = walkGraph(graph.edges, selected, true);
  const descendants = walkGraph(graph.edges, selected);
  const visible = graph.nodes.filter(
    (node) =>
      overview ||
      node.code === selected ||
      ancestors.has(node.code) ||
      descendants.has(node.code),
  );
  const codes = new Set(visible.map((node) => node.code));
  const edges = graph.edges.filter(
    (edge) => codes.has(edge.from) && codes.has(edge.to),
  );
  const incoming = new Map(visible.map((node) => [node.code, 0]));
  const outgoing = new Map(visible.map((node) => [node.code, []]));
  for (const edge of edges) {
    incoming.set(edge.to, incoming.get(edge.to) + 1);
    outgoing.get(edge.from).push(edge.to);
  }
  const levels = new Map(visible.map((node) => [node.code, 0]));
  const queue = [...incoming]
    .filter(([, count]) => count === 0)
    .map(([code]) => code);
  for (let i = 0; i < queue.length; i++) {
    for (const code of outgoing.get(queue[i])) {
      levels.set(code, Math.max(levels.get(code), levels.get(queue[i]) + 1));
      incoming.set(code, incoming.get(code) - 1);
      if (incoming.get(code) === 0) queue.push(code);
    }
  }
  const cyclic = queue.length !== visible.length;
  const columns = new Map();
  for (const node of visible) {
    // Longest-path ranks keep every DAG edge pointing forward. Shortest-distance
    // ranks can put a prerequisite beside its own dependent, crossing cards.
    const level = !cyclic
      ? levels.get(node.code)
      : overview
        ? levels.get(node.code)
        : node.code === selected
          ? 0
          : ancestors.has(node.code)
            ? -ancestors.get(node.code)
            : descendants.get(node.code);
    if (!columns.has(level)) columns.set(level, []);
    columns.get(level).push(node);
  }
  const positions = new Map();
  const sorted = [...columns].sort(([a], [b]) => a - b);
  const maxRows = Math.max(1, ...sorted.map(([, nodes]) => nodes.length));
  for (const [, nodes] of sorted)
    nodes.sort((a, b) => a.code.localeCompare(b.code));
  // Barycenter sweeps place connected courses near each other within a column.
  for (let sweep = 0; sweep < 4; sweep++) {
    const ranks = new Map();
    for (const [, nodes] of sorted)
      nodes.forEach((node, i) =>
        ranks.set(node.code, i / Math.max(1, nodes.length - 1)),
      );
    const neighbors = new Map();
    for (const edge of edges) {
      const code = sweep % 2 ? edge.from : edge.to;
      const neighbor = sweep % 2 ? edge.to : edge.from;
      if (!neighbors.has(code)) neighbors.set(code, []);
      neighbors.get(code).push(ranks.get(neighbor));
    }
    const scores = new Map(
      visible.map((node) => {
        const values = neighbors.get(node.code) || [];
        return [
          node.code,
          values.length
            ? values.reduce((a, b) => a + b, 0) / values.length
            : ranks.get(node.code),
        ];
      }),
    );
    for (const [, nodes] of sweep % 2 ? [...sorted].reverse() : sorted)
      nodes.sort(
        (a, b) =>
          scores.get(a.code) - scores.get(b.code) ||
          a.code.localeCompare(b.code),
      );
  }

  sorted.forEach(([, nodes], column) => {
    const offset = (maxRows - nodes.length) * 76;
    nodes.forEach((node, row) =>
      positions.set(node.code, {
        x: 32 + column * 380,
        y: 48 + offset + row * 152,
      }),
    );
  });
  return {
    nodes: visible,
    edges,
    positions,
    width: Math.max(620, sorted.length * 380 - 96),
    height: Math.max(240, maxRows * 152 + 64),
    ancestors,
    descendants,
    cyclic,
  };
}

export function timingLabel(timing) {
  return timing === "same"
    ? "Same term"
    : timing === "before_or_same"
      ? "Before or same term"
      : "Before";
}

/** Orthogonal routes stay in column gutters; long/circular edges use bottom rails. */
export function graphConnections(view) {
  const unique = new Map();
  for (const edge of view.edges) {
    const key = `${edge.from}\0${edge.to}\0${edge.timing}\0${Boolean(edge.alternative)}`;
    if (!unique.has(key)) unique.set(key, edge);
  }
  const edges = [...unique.values()];
  const gutters = new Map();
  for (const edge of edges) {
    const a = view.positions.get(edge.from),
      b = view.positions.get(edge.to);
    if (b.x - a.x !== 380) continue;
    if (!gutters.has(a.x)) gutters.set(a.x, []);
    gutters.get(a.x).push(edge);
  }
  for (const group of gutters.values())
    group.sort(
      (a, b) =>
        view.positions.get(a.to).y - view.positions.get(b.to).y ||
        view.positions.get(a.from).y - view.positions.get(b.from).y,
    );
  let rail = 0;
  const connections = edges.map((edge) => {
    const a = view.positions.get(edge.from),
      b = view.positions.get(edge.to);
    const x1 = a.x + 220,
      y1 = a.y + 54,
      x2 = b.x - 6,
      y2 = b.y + 54;
    let points;
    if (b.x - a.x === 380) {
      const group = gutters.get(a.x);
      const track =
        x1 + 26 + ((group.indexOf(edge) + 1) * 100) / (group.length + 1);
      points = [
        [x1, y1],
        [track, y1],
        [track, y2],
        [x2, y2],
      ];
    } else {
      const bottom = view.height - 20 + rail++ * 18;
      points = [
        [x1, y1],
        [x1 + 18, y1],
        [x1 + 18, bottom],
        [x2 - 18, bottom],
        [x2 - 18, y2],
        [x2, y2],
      ];
    }
    return { ...edge, path: roundedRoute(points) };
  });
  return { connections, height: view.height + rail * 18 };
}

function roundedRoute(points) {
  let path = `M${points[0][0]},${points[0][1]}`;
  for (let i = 1; i < points.length - 1; i++) {
    const [x, y] = points[i],
      previous = points[i - 1],
      next = points[i + 1];
    const before = Math.hypot(x - previous[0], y - previous[1]);
    const after = Math.hypot(next[0] - x, next[1] - y);
    if (!before || !after) {
      path += ` L${x},${y}`;
      continue;
    }
    const radius = Math.min(10, before / 2, after / 2);
    const start = [
      x + ((previous[0] - x) * radius) / before,
      y + ((previous[1] - y) * radius) / before,
    ];
    const end = [
      x + ((next[0] - x) * radius) / after,
      y + ((next[1] - y) * radius) / after,
    ];
    path += ` L${start[0]},${start[1]} Q${x},${y} ${end[0]},${end[1]}`;
  }
  return path + ` L${points.at(-1)[0]},${points.at(-1)[1]}`;
}
