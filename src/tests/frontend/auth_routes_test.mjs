import test from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";
import {
  publicRoutes,
  protectedRouteRoles,
  routeAccess,
  routeNameOf,
  sessionFailureAction,
} from "../../frontend/lib/routeAccess.js";
import {
  destinationAfterLogin,
  loginRoleForDestination,
} from "../../frontend/lib/featureDestinations.js";

const ready = (role) => ({ routeVersion: 2, status: "ready", role });

test("signed-out protected access stays gated and 401 redirects home", () => {
  assert.equal(routeAccess("dashboard", { routeVersion: -1, status: "checking" }, 2), "checking");
  assert.equal(sessionFailureAction({ status: 401 }), "redirect-home");
  assert.equal(sessionFailureAction({ status: 401, message: "expired" }), "redirect-home");
  assert.equal(publicRoutes.has("home"), true);
  assert.equal(routeAccess("home", { routeVersion: -1, status: "checking" }, 2), "public");
});

test("student, advisor, and admin routes enforce their roles", () => {
  for (const [route, permitted] of Object.entries(protectedRouteRoles)) {
    for (const role of ["student", "advisor", "admin"]) {
      assert.equal(routeAccess(route, ready(role), 2), permitted.includes(role) ? "allowed" : "denied", `${role}: ${route}`);
    }
  }
  assert.deepEqual(protectedRouteRoles.curriculum, ["student", "advisor", "admin"]);
});

test("unknown routes are denied for every role and session state", () => {
  for (const route of ["new-advisor-route", "constructor", "toString", ""]) {
    for (const auth of [ready("student"), ready("advisor"), ready("admin"), { routeVersion: -1, status: "checking" }, { routeVersion: 2, status: "error" }]) {
      assert.equal(routeAccess(route, auth, 2), "denied", route);
    }
  }
});

test("every public route remains accessible without a session", () => {
  for (const route of publicRoutes)
    assert.equal(routeAccess(route, { routeVersion: -1, status: "checking" }, 2), "public", route);
});

test("403 and network errors retain retry state; stale sessions never render", () => {
  assert.equal(sessionFailureAction({ status: 403 }), "show-error");
  assert.equal(sessionFailureAction({ status: 500 }), "show-error");
  assert.equal(sessionFailureAction(new TypeError("network failed")), "show-error");
  assert.equal(sessionFailureAction({ name: "AbortError" }), "ignore");
  assert.equal(routeAccess("dashboard", { routeVersion: 2, status: "error" }, 2), "error");
  assert.equal(routeAccess("dashboard", ready("student"), 3), "checking");
});

test("query routes and dynamic meeting routes use the protected base route", () => {
  assert.equal(routeNameOf("advisor-meeting-summary?id=42"), "advisor-meeting-summary");
  assert.equal(routeNameOf("student-meeting-notes?id=42"), "student-meeting-notes");
  assert.equal(routeAccess(routeNameOf("advisor-meeting-summary?id=42"), ready("student"), 2), "denied");
  assert.equal(routeAccess(routeNameOf("student-meeting-notes?id=42"), ready("student"), 2), "allowed");
});

test("feature destinations preserve only allowed routes after login", () => {
  assert.equal(loginRoleForDestination("flowsheet"), "student");
  assert.equal(loginRoleForDestination("degree-programs"), "advisor");
  assert.equal(destinationAfterLogin("student", "flowsheet"), "flowsheet");
  assert.equal(destinationAfterLogin("advisor", "degree-programs"), "degree-programs");
  assert.equal(destinationAfterLogin("admin", "courses"), "courses");
  assert.equal(destinationAfterLogin("student", "courses"), "dashboard");
  assert.equal(destinationAfterLogin("advisor", "flowsheet"), "advisor-dashboard");
  assert.equal(destinationAfterLogin("student", "https://example.com"), "dashboard");
  assert.equal(loginRoleForDestination("constructor"), "student");
  assert.equal(destinationAfterLogin("advisor", "constructor"), "advisor-dashboard");
});

test("App renders a check before protected content, including dynamic query routes", async () => {
  const server = await createServer({ server: { middlewareMode: true, hmr: false }, appType: "custom" });
  const previousWindow = globalThis.window;
  try {
    globalThis.window = { location: { href: "http://localhost:5173/#/home", hash: "#/home" } };
    const { default: App, pages } = await server.ssrLoadModule("/App.jsx");
    assert.deepEqual(new Set(Object.keys(pages)), new Set([...publicRoutes, ...Object.keys(protectedRouteRoles)]));
    for (const hash of ["#/dashboard", "#/advisor-meeting-summary?id=42"]) {
      globalThis.window = { location: { hash } };
      const markup = renderToStaticMarkup(React.createElement(App));
      assert.match(markup, /Checking your session/);
      assert.doesNotMatch(markup, /Student dashboard|Meeting summary|advisor-dashboard/);
    }
    globalThis.window = { location: { hash: "#/home" } };
    assert.match(renderToStaticMarkup(React.createElement(App)), /Student Features/);
  } finally {
    globalThis.window = previousWindow;
    await server.close();
  }
});
