import { schoolRuntime } from "../lib/schoolRuntime.js";
import React, { useEffect, useRef, useState } from "react";
import "./app-navbar.css";
import { logOut, requestApi } from "../lib/api.js";
import NotificationBell from "./NotificationBell.jsx";
import schoolLogo from "../../assets/images/flow-logo.png";

// One navigation bar for every logged-in page; each role lists its own links.
// Links without an href are shown greyed out until their page exists.
const navigation = {
  student: {
    home: "#/dashboard",
    label: "Student navigation",
    links: [
      { href: "#/degree-plan", label: "Degree Plan" },
      { href: "#/flowsheet", label: "Flowsheet" },
      { href: "#/student-courses", label: "Courses" },
      { href: "#/student-transcript", label: "Transcript" },
      { href: "#/gpa-calculator", label: "GPA Calculator" },
      { href: "#/interest-groups", label: "Interest Groups" },
      { href: "#/student-appointments", label: "Meetings" },
    ],
  },
  advisor: {
    home: "#/advisor-dashboard",
    label: "Advisor navigation",
    links: [
      { href: "#/degree-programs", label: "Degree Programs" },
      { href: "#/curriculum", label: "Curriculum" },
      { href: "#/courses", label: "Courses" },
      { href: "#/advisor-profile", label: "Meetings" },
    ],
  },
};

const navigationExtensions = import.meta.glob(
  "../pages/*/meeting-navigation.js",
  { eager: true },
);

export default function AppNavbar({ role, active, displayName, workspace }) {
  const { home, label, links: baseLinks } = workspace ?? navigation[role];
  const [user, setUser] = useState(null);
  const profileHref = workspace
    ? workspace.profileHref ||
      baseLinks.find((link) => link.label === "Profile")?.href ||
      home
    : role === "student"
      ? "#/profile"
      : user?.role === "admin"
        ? "#/advisor-profile"
        : "#/advisor-account";
  const links = [
    ...baseLinks,
    ...(!workspace && role === "advisor" && user?.role === "advisor"
      ? [{ href: "#/advisor-grades", label: "Student Grades" }]
      : []),
    ...(workspace
      ? []
      : Object.values(navigationExtensions).flatMap(
          (module) => module.default[role] || [],
        )),
  ].filter(
    (link) =>
      link.label !== "Profile" &&
      link.label !== "Dashboard" &&
      !(role === "student" && link.label === "Flow AI"),
  );
  const [menuOpen, setMenuOpen] = useState(false);
  const [logoutError, setLogoutError] = useState("");
  const [loggingOut, setLoggingOut] = useState(false);
  const [photoUrl, setPhotoUrl] = useState(null);
  const [signedOut, setSignedOut] = useState(false);
  const menuButton = useRef(null);

  useEffect(() => {
    if (workspace) return;
    const controller = new AbortController();
    requestApi("controllers/auth/session.php", { signal: controller.signal })
      .then((data) => setUser(data.user))
      .catch((error) => {
        if (error.name !== "AbortError") setSignedOut(true);
      });
    return () => controller.abort();
  }, [Boolean(workspace)]);

  useEffect(() => {
    if (workspace || role !== "student") return;
    let live = true;
    requestApi("controllers/student-profile/student-profile.php")
      .then((data) => {
        if (live) setPhotoUrl((data.profile || data).photoUrl || null);
      })
      .catch(() => {});
    return () => {
      live = false;
    };
  }, [role, Boolean(workspace)]);

  useEffect(() => {
    if (!menuOpen) return;
    const closeOnEscape = (event) => {
      if (event.key !== "Escape") return;
      setMenuOpen(false);
      menuButton.current?.focus();
    };
    const closeOutside = (event) => {
      if (!event.target.closest(".app-navbar")) setMenuOpen(false);
    };
    document.addEventListener("keydown", closeOnEscape);
    document.addEventListener("click", closeOutside);
    return () => {
      document.removeEventListener("keydown", closeOnEscape);
      document.removeEventListener("click", closeOutside);
    };
  }, [menuOpen]);

  const name = displayName || user?.displayName || "";
  return (
    <>
      <a
        className="app-skip-link"
        href={active}
        onClick={(event) => {
          event.preventDefault();
          document.getElementById("main-content")?.focus();
        }}
      >
        Skip to content
      </a>
      <header className={`app-navbar app-navbar-${role}`}>
        <button
          className="app-menu-toggle"
          ref={menuButton}
          type="button"
          aria-label={menuOpen ? "Close navigation" : "Open navigation"}
          aria-expanded={menuOpen}
          aria-controls="app-nav-links"
          onClick={() => setMenuOpen(!menuOpen)}
        >
          <span aria-hidden="true">☰</span>
        </button>
        <a href={home} className="app-logo" aria-label="Flow dashboard">
          <img
            src={
              workspace?.logo ??
              (import.meta.env.VITE_SCHOOL_KEY
                ? schoolLogo
                : "../assets/images/flow-logo.png")
            }
            alt="Flow"
            width="76"
            height="48"
          />
        </a>
        <nav
          id="app-nav-links"
          className={"app-nav-links" + (menuOpen ? " open" : "")}
          aria-label={label}
        >
          {links.map((link) =>
            link.href ? (
              <a
                key={link.label}
                href={link.href}
                className={link.href === active ? "active" : undefined}
                aria-current={link.href === active ? "page" : undefined}
                onClick={() => setMenuOpen(false)}
              >
                {link.label}
              </a>
            ) : (
              <span
                key={link.label}
                className="app-nav-unavailable"
                aria-disabled="true"
                title={`${link.soon} will be available in a future update`}
              >
                {link.label}
              </span>
            ),
          )}
        </nav>
        <div className="app-user-area">
          {!workspace && !signedOut && <NotificationBell />}
          <a
            className="app-identity"
            href={profileHref}
            aria-label={name ? `Open ${name}'s profile` : "Open your profile"}
            aria-current={active === profileHref ? "page" : undefined}
            onClick={() => setMenuOpen(false)}
          >
            {photoUrl ? (
              <img
                className="app-avatar"
                src={photoUrl}
                alt=""
                onError={() => setPhotoUrl(null)}
              />
            ) : (
              <span className="app-avatar" aria-hidden="true" />
            )}
            {name && (
              <span className="app-username" title={schoolRuntime?.name}>
                {name}
              </span>
            )}
          </a>
          {signedOut && !displayName ? (
            <a className="app-logout" href="#/login">
              Log In
            </a>
          ) : (
            <button
              className="app-logout"
              type="button"
              disabled={loggingOut}
              onClick={async () => {
                setLoggingOut(true);
                setLogoutError("");
                try {
                  await (workspace?.logout ?? logOut)();
                } catch {
                  setLogoutError("Unable to log out. Please try again.");
                } finally {
                  setLoggingOut(false);
                }
              }}
            >
              Log Out
            </button>
          )}
        </div>
        {logoutError && <span role="alert">{logoutError}</span>}
      </header>
    </>
  );
}
