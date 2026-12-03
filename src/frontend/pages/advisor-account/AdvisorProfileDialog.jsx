import React, { useEffect, useId, useRef } from "react";
export default function AdvisorProfileDialog({
  title,
  onClose,
  children,
  busy = false,
}) {
  const dialog = useRef(null);
  const titleId = useId();
  useEffect(() => {
    const popup = dialog.current;
    const previous = document.activeElement;
    const overflow = document.body.style.overflow;
    popup.showModal();
    document.body.style.overflow = "hidden";
    popup.querySelector("input,textarea")?.focus();
    return () => {
      if (popup.open) popup.close();
      document.body.style.overflow = overflow;
      previous?.focus();
    };
  }, []);
  return (
    <dialog
      ref={dialog}
      className="profile-edit-dialog experience-dialog"
      aria-labelledby={titleId}
      onCancel={(e) => {
        e.preventDefault();
        if (!busy) onClose();
      }}
    >
      <div className="card profile-edit-card">
        <div className="profile-edit-heading">
          <h2 id={titleId}>{title}</h2>
          <button
            type="button"
            className="profile-close"
            aria-label="Close"
            disabled={busy}
            onClick={onClose}
          >
            ×
          </button>
        </div>
        {children}
      </div>
    </dialog>
  );
}
