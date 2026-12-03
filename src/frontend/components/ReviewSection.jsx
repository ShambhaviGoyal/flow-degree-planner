import React from "react";

export default function ReviewSection({ title, edit, children }) {
  return (
    <section className="review-section">
      <div className="section-heading">
        <h3>{title}</h3>
        <button
          className="text-button"
          onClick={edit}
          aria-label={`Edit ${title.toLowerCase()}`}
        >
          Edit
        </button>
      </div>
      {children}
    </section>
  );
}
