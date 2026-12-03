import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React, { useState } from "react";
import logo from "../../../assets/images/flow-logo.png";
import { audiences, faqs, filterFaqs, groupByCategory } from "./faqData.js";

export default function Faq() {
  const [query, setQuery] = useState("");
  const [audience, setAudience] = useState("all");
  const [openId, setOpenId] = useState(null);

  const visible = filterFaqs(faqs, { audience, query });
  const groups = groupByCategory(visible);

  return (
    <div className="faq-page">
      <header className="faq-header">
        <a className="faq-brand" href="#/home" aria-label="Flow homepage">
          <img src={logo} alt="Flow" />
        </a>
        <nav aria-label="Main navigation">
          <a href="#/home">Home</a>
          <a href="#/login">Log in</a>
        </nav>
      </header>

      <main className="faq-main">
        <h1>Frequently asked questions</h1>
        <p className="faq-intro">
          Answers about degree planning, academic advising, and support programs
          for students and advisors.
        </p>

        <div className="faq-controls">
          <label className="faq-search">
            <span>Search the FAQ</span>
            <ValidatedInput
              type="search"
              value={query}
              placeholder="Try “prerequisite” or “advisor”"
              maxLength={100}
              onChange={(event) => setQuery(event.target.value)}
            />
          </label>
          <div
            className="faq-audience"
            role="group"
            aria-label="Show answers for"
          >
            {audiences.map((item) => (
              <button
                key={item.id}
                type="button"
                aria-pressed={audience === item.id}
                className={audience === item.id ? "is-selected" : undefined}
                onClick={() => setAudience(item.id)}
              >
                {item.label}
              </button>
            ))}
          </div>
        </div>

        <p className="faq-count" role="status">
          {visible.length === 0
            ? "No questions match your search."
            : `${visible.length} ${visible.length === 1 ? "question" : "questions"}`}
        </p>

        {groups.map((group) => (
          <section
            key={group.id}
            className="faq-group"
            aria-labelledby={`faq-${group.id}`}
          >
            <h2 id={`faq-${group.id}`}>{group.label}</h2>
            {group.items.map((item) => {
              const open = openId === item.id;
              return (
                <div className="faq-item" key={item.id}>
                  <h3>
                    <button
                      type="button"
                      aria-expanded={open}
                      aria-controls={`faq-answer-${item.id}`}
                      onClick={() => setOpenId(open ? null : item.id)}
                    >
                      <span>{item.question}</span>
                      <span className="faq-chevron" aria-hidden="true">
                        {open ? "−" : "+"}
                      </span>
                    </button>
                  </h3>
                  <p id={`faq-answer-${item.id}`} hidden={!open}>
                    {item.answer}
                  </p>
                </div>
              );
            })}
          </section>
        ))}

        <p className="faq-footer">
          Still have a question? Log in and book a meeting with your advisor.
        </p>
      </main>
    </div>
  );
}
