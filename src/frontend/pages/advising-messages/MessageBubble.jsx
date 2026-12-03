import { ValidatedTextarea } from "../../components/ValidatedField.jsx";
import React, { useEffect, useRef, useState } from "react";
import { messageLimit, messageTime, validateMessage } from "./messages.js";

export function submitOnEnter(event) {
  if (
    event.key === "Enter" &&
    !event.shiftKey &&
    !event.nativeEvent.isComposing &&
    event.nativeEvent.keyCode !== 229
  ) {
    event.preventDefault();
    if (!event.repeat) event.currentTarget.form.requestSubmit();
  }
}

export function MessageHistory({ message, onClose }) {
  const dialog = useRef(null);
  useEffect(() => {
    dialog.current.showModal();
  }, []);
  const versions = message.versions;
  return (
    <dialog
      ref={dialog}
      className="advising-history-dialog"
      aria-labelledby="edit-history-title"
      onClose={onClose}
    >
      <header>
        <div>
          <h2 id="edit-history-title">Edit history</h2>
          <p>
            {message.mine
              ? "Your message"
              : `Message from ${message.sender_name}`}
          </p>
        </div>
        <button
          type="button"
          aria-label="Close edit history"
          autoFocus
          onClick={() => dialog.current.close()}
        >
          ×
        </button>
      </header>
      {Array.isArray(versions) && versions.length > 1 ? (
        <ol>
          {versions.map((version, index) => (
            <li key={index}>
              <div>
                <strong>
                  {index === 0
                    ? "Original message"
                    : index === versions.length - 1
                      ? "Current version"
                      : `Edit ${index}`}
                </strong>
                <time dateTime={version.created_at}>
                  {messageTime(version.created_at)}
                </time>
              </div>
              <p>{version.body}</p>
            </li>
          ))}
        </ol>
      ) : (
        <p>
          Edit history is unavailable. Please reload the conversation and try
          again.
        </p>
      )}
      <button
        type="button"
        className="advising-history-close"
        onClick={() => dialog.current.close()}
      >
        Done
      </button>
    </dialog>
  );
}

export default function MessageBubble({
  message,
  disabled,
  onSave,
  onHistory,
}) {
  const [editing, setEditing] = useState(false);
  const [text, setText] = useState("");
  const [error, setError] = useState("");
  const [saving, setSaving] = useState(false);
  const pending = useRef(null);
  const mounted = useRef(true);
  const editButton = useRef(null);
  const editField = useRef(null);
  useEffect(
    () => () => {
      mounted.current = false;
    },
    [],
  );
  useEffect(() => {
    if (editing) {
      editField.current?.focus();
    }
  }, [editing]);
  function closeEditor() {
    setEditing(false);
    setError("");
    editButton.current?.focus();
  }
  async function save(event) {
    event.preventDefault();
    if (disabled || saving) return;
    const validation = validateMessage(text);
    if (validation) {
      setError(validation);
      return;
    }
    const body = text.trim();
    if (body === message.body) {
      closeEditor();
      return;
    }
    if (!pending.current || pending.current.body !== body)
      pending.current = { body, key: crypto.randomUUID() };
    setSaving(true);
    setError("");
    try {
      await onSave(message, body, pending.current.key);
      if (!mounted.current) return;
      pending.current = null;
      closeEditor();
    } catch (failure) {
      if (mounted.current) setError(failure.message);
    } finally {
      if (mounted.current) setSaving(false);
    }
  }
  return (
    <article
      className={`advising-message ${message.mine ? "advising-message-mine" : ""} ${editing ? "advising-message-editing" : ""}`}
    >
      <div className="advising-message-meta">
        <strong>{message.mine ? "You" : message.sender_name}</strong>
        <time dateTime={message.created_at}>
          {messageTime(message.created_at)}
        </time>
        {message.mine === true && (
          <button
            type="button"
            ref={editButton}
            aria-label={`Edit message ${message.id}`}
            disabled={disabled || saving}
            onClick={() => {
              setText(message.body);
              setError("");
              setEditing(true);
            }}
          >
            Edit
          </button>
        )}
      </div>
      {editing ? (
        <form className="advising-message-editor" onSubmit={save}>
          <label htmlFor={`edit-message-${message.id}`}>
            Edit message text
          </label>
          <ValidatedTextarea
            id={`edit-message-${message.id}`}
            ref={editField}
            value={text}
            onChange={(event) => {
              setText(event.target.value);
              setError("");
            }}
            onKeyDown={(event) => {
              if (event.key === "Escape" && !saving) {
                event.preventDefault();
                closeEditor();
              } else submitOnEnter(event);
            }}
            disabled={saving}
            rows={3}
            aria-describedby={`edit-help-${message.id}`}
          />
          <small id={`edit-help-${message.id}`}>
            {Array.from(text.trim()).length.toLocaleString()} /{" "}
            {messageLimit.toLocaleString()} · Enter to save · Shift+Enter for a
            new line
          </small>
          <div className="advising-edit-actions">
            <button type="button" disabled={saving} onClick={closeEditor}>
              Cancel
            </button>
            <button
              type="submit"
              disabled={
                disabled ||
                saving ||
                Boolean(validateMessage(text)) ||
                text.trim() === message.body
              }
            >
              {saving ? "Saving…" : "Save changes"}
            </button>
          </div>
          {error && (
            <div className="advising-edit-error" role="alert">
              {error}
            </div>
          )}
        </form>
      ) : (
        <p>{message.body}</p>
      )}
      {message.edited_at && (
        <button
          type="button"
          className="advising-edited"
          aria-haspopup="dialog"
          aria-label={`View edit history for message ${message.id}`}
          onClick={() => onHistory(message.id)}
        >
          Edited
        </button>
      )}
    </article>
  );
}
