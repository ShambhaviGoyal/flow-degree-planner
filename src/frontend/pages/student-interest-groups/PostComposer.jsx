import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import React, { useEffect, useRef, useState } from "react";
import { requestApi } from "../../lib/api.js";
import { validInteractionSummary } from "./postInteractions.js";
import {
  attachmentType,
  postCreationOptions,
  readableFileSize,
  validPostAttachment,
  validatePostAttachments,
} from "./postAttachments.js";

export default function PostComposer({
  groupId,
  csrfToken,
  loading,
  validate,
  onCreated,
  onFailure,
  onStart,
}) {
  const [body, setBody] = useState("");
  const [selection, setSelection] = useState([]);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(false);
  const files = useRef([]),
    input = useRef(null),
    alive = useRef(true),
    pending = useRef(null),
    lock = useRef(false),
    nextId = useRef(0);
  const revoke = (entry) => {
    if (entry.preview) URL.revokeObjectURL(entry.preview);
  };
  const replace = (entries) => {
    files.current = entries;
    setSelection(entries);
  };
  const clear = () => {
    files.current.forEach(revoke);
    replace([]);
    setBody("");
    if (input.current) input.current.value = "";
  };
  useEffect(() => {
    alive.current = true;
    return () => {
      alive.current = false;
      pending.current?.abort();
      files.current.forEach(revoke);
      files.current = [];
    };
  }, []);
  function choose(event) {
    const incoming = [...event.target.files];
    event.target.value = "";
    const problem = validatePostAttachments([
      ...files.current.map((entry) => entry.file),
      ...incoming,
    ]);
    if (problem) {
      setError(problem);
      return;
    }
    const entries = incoming.map((file) => ({
      file,
      id: nextId.current++,
      preview:
        attachmentType(file) !== "application/pdf"
          ? URL.createObjectURL(file)
          : null,
    }));
    replace([...files.current, ...entries]);
    setError("");
  }
  async function submit(event) {
    event.preventDefault();
    if (lock.current || loading) return;
    const checked = validate(body);
    const problem =
      checked.error ||
      validatePostAttachments(files.current.map((entry) => entry.file));
    if (problem) {
      setError(problem);
      return;
    }
    if (!csrfToken) {
      setError("The group is still loading. Please try again shortly.");
      return;
    }
    lock.current = true;
    setBusy(true);
    setError("");
    onStart?.();
    const request = new AbortController();
    pending.current = request;
    try {
      const count = files.current.length;
      const result = await requestApi(
        "controllers/interest-groups/posts.php",
        postCreationOptions(
          groupId,
          checked.body,
          files.current.map((entry) => entry.file),
          csrfToken,
          request.signal,
        ),
      );
      if (!alive.current || request.signal.aborted) return;
      const post = result.post;
      if (
        post?.group_id !== groupId ||
        !Number.isInteger(post.post_id) ||
        typeof post.body !== "string" ||
        typeof post.author_name !== "string" ||
        typeof post.created_at !== "string" ||
        !validInteractionSummary(post) ||
        (count &&
          (!Array.isArray(post.attachments) ||
            post.attachments.length !== count ||
            !post.attachments.every(validPostAttachment)))
      )
        throw new Error(
          "The saved post response is incomplete. Check the post list before retrying.",
        );
      onCreated(post);
      clear();
    } catch (failure) {
      if (!alive.current || request.signal.aborted) return;
      const message =
        failure.status === 413 && /unreadable response/i.test(failure.message)
          ? "The upload is too large. Use at most 3 files, 2 MiB per file and 6 MiB total."
          : failure.message;
      setError(
        message || "Unable to publish the post. Your draft and files are kept.",
      );
      onFailure?.(failure);
    } finally {
      if (alive.current && !request.signal.aborted) {
        lock.current = false;
        setBusy(false);
        pending.current = null;
      }
    }
  }
  const lengthError =
    [...body].length > 2000 ? "Posts must be 2000 characters or fewer." : "";
  const feedback = error || lengthError;
  return (
    <section
      className="card interest-group-composer"
      aria-labelledby="group-composer-title"
    >
      <h2 id="group-composer-title">Write a post</h2>
      <form onSubmit={submit} noValidate aria-busy={busy}>
        <label htmlFor="interest-group-post-body">
          Share a thought with your group
        </label>
        <ValidatedTextarea
          id="interest-group-post-body"
          value={body}
          onChange={(event) => {
            setBody(event.target.value);
            setError("");
          }}
          rows={6}
          placeholder="What would you like to share?"
          disabled={busy}
          aria-invalid={Boolean(feedback)}
          aria-describedby={`interest-group-post-count post-attachment-help${feedback ? " interest-group-post-feedback" : ""}`}
        />
        <p id="interest-group-post-count" className="interest-group-post-count">
          {[...body].length} / 2000 characters
        </p>
        <label htmlFor="post-attachment-files">
          Pictures or documents (optional)
        </label>
        <p id="post-attachment-help">
          JPEG, PNG, WebP or PDF. Up to 3 files: 2 MiB per file, 6 MiB total.
          Images up to 4096 × 4096 pixels. Post text is required.
        </p>
        <ValidatedInput
          ref={input}
          id="post-attachment-files"
          className="flow-file-input"
          type="file"
          multiple
          accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf"
          onChange={choose}
          disabled={busy}
          aria-describedby="post-attachment-help"
        />
        <ul
          className="post-selected-attachments"
          aria-label="Selected attachments"
          role="list"
        >
          {selection.map((entry) => (
            <li key={entry.id}>
              {entry.preview && (
                <img
                  className="post-file-preview"
                  src={entry.preview}
                  alt={`Preview of ${entry.file.name}`}
                />
              )}
              <span>
                {entry.file.name}{" "}
                <small>{readableFileSize(entry.file.size)}</small>
              </span>
              <button
                type="button"
                className="interest-group-secondary"
                disabled={busy}
                aria-label={`Remove ${entry.file.name}`}
                onClick={() => {
                  revoke(entry);
                  replace(files.current.filter((item) => item.id !== entry.id));
                  setError("");
                }}
              >
                Remove
              </button>
            </li>
          ))}
        </ul>
        {feedback && (
          <p
            id="interest-group-post-feedback"
            className="interest-group-form-error"
            role="alert"
          >
            {feedback}
          </p>
        )}
        <div className="post-composer-actions">
          <button
            type="submit"
            className="interest-group-primary"
            disabled={busy || loading || !csrfToken || [...body].length > 2000}
          >
            {busy ? "Posting..." : "Post"}
          </button>
          <button
            type="button"
            className="interest-group-secondary"
            disabled={busy}
            onClick={() => {
              clear();
              setError("");
            }}
          >
            Clear draft
          </button>
        </div>
      </form>
    </section>
  );
}
