import React, { useEffect, useState } from "react";
import { createRoot } from "react-dom/client";
import DegreePrograms from "../../frontend/pages/degree-programs/DegreePrograms.jsx";
import "../../frontend/pages/manage-courses/manage-courses.css";
import "../../frontend/pages/degree-programs/degree-programs.css";

// This page intercepts every API request locally. Changes exist only in memory.
let programs = [];
let mutations = [];
let dialogs = [];
let duplicateYear = "2027";
let cancelDuplicate = false;
let confirmActions = false;
window.prompt = (message, defaultValue) => {
  dialogs.push({ type: "prompt", message, defaultValue });
  return cancelDuplicate ? null : duplicateYear;
};
window.confirm = (message) => {
  dialogs.push({ type: "confirm", message });
  return confirmActions;
};
const response = (data, status = 200) =>
  Promise.resolve(
    new Response(JSON.stringify(data), {
      status,
      headers: { "Content-Type": "application/json" },
    }),
  );
window.fetch = (input, options = {}) => {
  const url = new URL(input, location.href);
  if (url.pathname.endsWith("/auth/session.php")) {
    return response({
      user: { role: "advisor", displayName: "Pagination QA" },
    });
  }
  if (url.pathname.endsWith("/programs.php")) {
    if (url.searchParams.has("requisites"))
      return response({ available: true, rules: {} });
    if (url.searchParams.has("catalog")) return response({ courses: [] });
    if (options.method === "POST") {
      const fields = new URLSearchParams(options.body);
      const id = Number(fields.get("id"));
      const program = programs.find((item) => item.id === id);
      if (!program)
        return response({ message: "Unknown fixture program" }, 404);
      if (fields.get("action") === "delete") {
        programs = programs.filter((item) => item.id !== id);
        mutations.push("delete " + id);
        return response({ success: true });
      }
      if (fields.get("action") === "duplicate") {
        const copy = {
          ...program,
          id: Math.max(...programs.map((p) => p.id)) + 1,
          year: fields.get("year"),
          status: "draft",
        };
        programs.push(copy);
        mutations.push("duplicate " + id);
        return response({ success: true, program: copy });
      }
      return response(
        { message: "Fixture supports delete and duplicate only" },
        400,
      );
    }
    if (url.searchParams.has("id")) {
      const program = programs.find(
        (item) => item.id === Number(url.searchParams.get("id")),
      );
      return program
        ? response({ program, csrfToken: "fixture" })
        : response({ message: "Unknown fixture program" }, 404);
    }
    return response({ programs, csrfToken: "fixture" });
  }
  if (url.pathname.includes("/notifications/"))
    return response({ notifications: [], unreadCount: 0 });
  return response({ courses: [], total: 0 });
};

function Fixture() {
  const [count, setCount] = useState(12);
  const [version, setVersion] = useState(0);
  const [hash, setHash] = useState(location.hash);
  const [report, setReport] = useState("");
  function reset() {
    programs = Array.from({ length: count }, (_, i) => ({
      id: i + 1,
      name: "Pagination QA " + String(i + 1).padStart(2, "0"),
      degreeType: "Bachelor of Science",
      year: "2026",
      status: i === 0 ? "published" : "draft",
      courses: [],
      requirements: [],
      placements: [],
    }));
    mutations = [];
    dialogs = [];
    setReport("");
    location.hash = "/degree-programs";
    setVersion((value) => value + 1);
  }
  useEffect(reset, []);
  useEffect(() => {
    const changed = () => setHash(location.hash);
    window.addEventListener("hashchange", changed);
    return () => window.removeEventListener("hashchange", changed);
  }, []);
  const mode = hash.startsWith("#/edit-degree-program") ? "edit" : "list";
  return (
    <>
      <aside
        aria-label="Task 274 fixture"
        style={{ padding: 16, background: "#eef3f8" }}
      >
        <label>
          Fixture programs{" "}
          <select
            value={count}
            onChange={(event) => setCount(Number(event.target.value))}
          >
            {[0, 1, 5, 6, 11, 12].map((size) => (
              <option key={size}>{size}</option>
            ))}
          </select>
        </label>{" "}
        <button type="button" onClick={reset}>
          Load fixture
        </button>{" "}
        <button
          type="button"
          onClick={() =>
            setReport(
              JSON.stringify({
                ids: programs.map((p) => p.id),
                mutations,
                dialogs,
              }),
            )
          }
        >
          Inspect fixture
        </button>
        <div>
          <label>
            Duplicate target year{" "}
            <input
              defaultValue="2027"
              onChange={(event) => {
                duplicateYear = event.target.value;
              }}
            />
          </label>{" "}
          <label>
            <input
              type="checkbox"
              onChange={(event) => {
                cancelDuplicate = event.target.checked;
              }}
            />{" "}
            Cancel duplicate prompt
          </label>{" "}
          <label>
            <input
              type="checkbox"
              onChange={(event) => {
                confirmActions = event.target.checked;
              }}
            />{" "}
            Confirm fixture actions
          </label>
        </div>
        <p>
          Native prompt/confirm responses use these fixture controls and are
          recorded by Inspect fixture.
        </p>
        <p>
          In-memory advisor fixture. Program 01 is published; all others are
          drafts.
        </p>
        <output aria-label="Fixture state">{report}</output>
      </aside>
      <DegreePrograms key={version + hash} mode={mode} />
    </>
  );
}
createRoot(document.getElementById("root")).render(<Fixture />);
