import React, { useEffect, useRef, useState } from "react";
import logo from "../../../assets/images/flow-logo.png";

const featureGroups = [
  {
    heading: "Student Features",
    features: [
      {
        name: "Flowsheet",
        icon: "calendar",
        href: "#/flowsheet",
        description:
          "Map courses across semesters and track your path to graduation.",
      },
      {
        name: "Course Lookup",
        icon: "search",
        href: "#/student-courses",
        description:
          "Explore courses, prerequisites, and choices for your plan.",
      },
      {
        name: "Advisor Meeting Support",
        icon: "people",
        href: "#/student-appointments",
        description:
          "Find time with an advisor and keep your next steps together.",
      },
    ],
  },
  {
    heading: "Advisor Features",
    features: [
      {
        name: "Course Creation",
        icon: "checklist",
        href: "#/courses",
        description: "Create and manage the courses students need.",
      },
      {
        name: "Degree Program Creation",
        icon: "dashboard",
        href: "#/degree-programs",
        description: "Build program requirements in one organized space.",
      },
      {
        name: "Student Support",
        icon: "sparkles",
        href: "#/advisor-dashboard",
        description: "Review advising work and support student progress.",
      },
    ],
  },
];

function FeatureIcon({ name }) {
  const paths = {
    mail: (
      <>
        <rect x="2" y="4" width="20" height="16" rx="2" />
        <path d="m2 6 10 7 10-7" />
      </>
    ),
    dashboard: (
      <>
        <rect x="3" y="3" width="7" height="7" rx="1" />
        <rect x="14" y="3" width="7" height="7" rx="1" />
        <rect x="3" y="14" width="7" height="7" rx="1" />
        <rect x="14" y="14" width="7" height="7" rx="1" />
      </>
    ),
    search: (
      <>
        <circle cx="11" cy="11" r="7" />
        <path d="m16 16 5 5" />
      </>
    ),
    calendar: (
      <>
        <rect x="3" y="5" width="18" height="16" rx="2" />
        <path d="M7 3v4m10-4v4M3 10h18m-13 5h3m3 0h2" />
      </>
    ),
    people: (
      <>
        <circle cx="9" cy="8" r="3" />
        <path d="M3 20v-2a6 6 0 0 1 12 0v2H3Zm13-15a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 5v1h-3" />
      </>
    ),
    checklist: (
      <>
        <rect x="4" y="3" width="16" height="18" rx="2" />
        <path d="m7 9 1.5 1.5L11 8m2 2h4m-10 6 1.5 1.5L11 15m2 2h4" />
      </>
    ),
    sparkles: (
      <>
        <path d="m12 2 2.2 7.8L22 12l-7.8 2.2L12 22l-2.2-7.8L2 12l7.8-2.2L12 2Z" />
        <path d="m19 2 .5 2.5L22 5l-2.5.5L19 8l-.5-2.5L16 5l2.5-.5L19 2Z" />
      </>
    ),
  };
  return (
    <svg
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.8"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      {paths[name]}
    </svg>
  );
}

export default function Home() {
  const [menuOpen, setMenuOpen] = useState(false);
  const menuButton = useRef(null);

  useEffect(() => {
    const closeOnEscape = (event) => {
      if (event.key === "Escape" && menuOpen) {
        setMenuOpen(false);
        menuButton.current?.focus();
      }
    };
    const closeOnWideScreen = () => setMenuOpen(false);
    const media = window.matchMedia("(min-width: 761px)");
    document.addEventListener("keydown", closeOnEscape);
    media.addEventListener("change", closeOnWideScreen);
    return () => {
      document.removeEventListener("keydown", closeOnEscape);
      media.removeEventListener("change", closeOnWideScreen);
    };
  }, [menuOpen]);

  return (
    <div className="home-page">
      <a
        className="home-skip-link"
        href="#home-main"
        onClick={(event) => {
          event.preventDefault();
          document.getElementById("home-main")?.focus();
        }}
      >
        Skip to content
      </a>
      <header className="home-header">
        <button
          ref={menuButton}
          className="home-menu-toggle"
          type="button"
          aria-label={menuOpen ? "Close navigation" : "Open navigation"}
          aria-controls="home-navigation"
          aria-expanded={menuOpen}
          onClick={() => setMenuOpen(!menuOpen)}
        >
          <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth="2"
            strokeLinecap="round"
            aria-hidden="true"
          >
            <path d="M3 6h18M3 12h18M3 18h18" />
          </svg>
        </button>
        <a className="home-brand" href="#/home" aria-label="Flow homepage">
          <img src={logo} alt="Flow" />
        </a>
        <nav
          id="home-navigation"
          className={"home-navigation" + (menuOpen ? " is-open" : "")}
          aria-label="Main navigation"
        >
          <a href="#/login" onClick={() => setMenuOpen(false)}>
            Log in
          </a>
        </nav>
      </header>

      <main id="home-main" tabIndex={-1}>
        <section className="home-hero" aria-labelledby="home-heading">
          <h1 id="home-heading">Your path through college, made clearer.</h1>
          <p className="home-intro">
            Explore courses, build a flowsheet, and stay connected with
            advising. Flow brings the pieces of your degree into one calm place.
          </p>
          <p className="home-pill">One place to plan what comes next</p>
          <a className="home-button" href="#/login">
            Plan Your Semester
          </a>
        </section>

        <section className="home-features" aria-label="Flow features">
          <div className="home-content">
            {featureGroups.map((group) => (
              <div className="home-feature-section" key={group.heading}>
                <h2>{group.heading}</h2>
                <div className="home-feature-grid">
                  {group.features.map((feature) => {
                    const content = (
                      <>
                        <span className="home-feature-icon">
                          <FeatureIcon name={feature.icon} />
                        </span>
                        <span className="home-feature-copy">
                          <span className="home-feature-title">{feature.name}</span>
                          <span className="home-feature-description">{feature.description}</span>
                        </span>
                        <span className="home-feature-arrow" aria-hidden="true">
                          ›
                        </span>
                      </>
                    );
                    return feature.href ? (
                      <a
                        className="home-feature-card is-linked"
                        href={`#/login?next=${encodeURIComponent(feature.href.slice(2))}`}
                        key={feature.name}
                      >
                        {content}
                      </a>
                    ) : (
                      <article className="home-feature-card" key={feature.name}>
                        {content}
                      </article>
                    );
                  })}
                </div>
              </div>
            ))}
          </div>
        </section>

        <section className="home-bottom" aria-labelledby="get-started-heading">
          <h2 id="get-started-heading">Get Started</h2>
          <div className="home-bottom-row home-contact-row">
            <a className="home-feature-card is-linked" href="#/login">
              <span className="home-feature-icon">
                <FeatureIcon name="calendar" />
              </span>
              <span className="home-feature-copy">
                <span className="home-feature-title">Ready to organize next semester?</span>
                <span className="home-feature-description">Plan Your Semester in Flow.</span>
              </span>
              <span className="home-feature-arrow" aria-hidden="true">›</span>
            </a>
            <a className="home-feature-card is-linked" href="#/faq">
              <span className="home-feature-icon">
                <FeatureIcon name="search" />
              </span>
              <span className="home-feature-copy">
                <span className="home-feature-title">FAQs</span>
                <span className="home-feature-description">Find answers about Flow and degree planning.</span>
              </span>
              <span className="home-feature-arrow" aria-hidden="true">›</span>
            </a>
          </div>
        </section>
      </main>
    </div>
  );
}
