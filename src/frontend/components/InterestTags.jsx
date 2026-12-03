import { ValidatedInput } from "./ValidatedField.jsx";
import React, { useState } from "react";

export default function InterestTags({
  title,
  description,
  values,
  onChange,
  suggestions,
  maxItems = 50,
}) {
  const [draft, setDraft] = useState("");
  const [message, setMessage] = useState("");
  function add(value) {
    const trimmed = value.trim();
    if (!trimmed) return;
    if (values.some((item) => item.toLowerCase() === trimmed.toLowerCase())) {
      setMessage("That interest is already added.");
      return;
    }
    if ([...trimmed].length > 100) {
      setMessage("Use 100 characters or fewer.");
      return;
    }
    if (values.length >= maxItems) {
      setMessage(`Use no more than ${maxItems} interests.`);
      return;
    }
    onChange([...values, trimmed]);
    setDraft("");
    setMessage("");
  }
  const id = title.replaceAll(" ", "-");
  return (
    <section className="tag-section">
      <h3>{title}</h3>
      <p className="muted">{description}</p>
      <div className="tag-entry">
        <label className="sr-only" htmlFor={id}>
          {title}
        </label>
        <ValidatedInput
          id={id}
          value={draft}
          maxLength={100}
          placeholder="Type an interest"
          onChange={(event) => setDraft(event.target.value)}
          onKeyDown={(event) => {
            if (event.key === "Enter") {
              event.preventDefault();
              add(draft);
            }
          }}
        />
        <button type="button" className="secondary" onClick={() => add(draft)}>
          Add
        </button>
      </div>
      <p className="field-error" role="status">
        {message}
      </p>
      <div className="chips">
        {values.map((value) => (
          <button
            type="button"
            className="chip selected"
            key={value}
            aria-label={`Remove ${value}`}
            onClick={() => onChange(values.filter((item) => item !== value))}
          >
            {value}
            <span aria-hidden="true">×</span>
          </button>
        ))}
      </div>
      <p className="suggestion-label">Some ideas to get you started</p>
      <div className="chips">
        {suggestions
          .filter(
            (value) =>
              !values.some(
                (item) => item.toLowerCase() === value.toLowerCase(),
              ),
          )
          .map((value) => (
            <button
              type="button"
              className="chip"
              key={value}
              onClick={() => add(value)}
            >
              + {value}
            </button>
          ))}
      </div>
    </section>
  );
}
