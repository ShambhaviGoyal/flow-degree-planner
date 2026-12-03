import { ValidatedTextarea } from "../../components/ValidatedField.jsx";
import GroupActionIcon from "./GroupActionIcon.jsx";
import { validateCommentBody } from "./postInteractions.js";
import React, { useRef, useState } from "react";
export default function CommentItem({
  comment,
  replies = [],
  store,
  busy,
  formatDate,
}) {
  const [mode, setMode] = useState("view");
  const [draft, setDraft] = useState("");
  const [localError, setLocalError] = useState("");
  const lock = useRef(false),
    operation = useRef(null),
    likeIntent = useRef(null);
  const [uncertain, setUncertain] = useState(false);
  async function submit(action) {
    if (lock.current || busy) return;
    lock.current = true;
    setLocalError("");
    try {
      if (["edit", "reply"].includes(action) && !operation.current) {
        const checked = validateCommentBody(draft);
        if (checked.error) {
          setLocalError(checked.error);
          return;
        }
      }
      let input = {};
      if (action === "edit") input = { body: draft };
      if (action === "reply") {
        if (!operation.current)
          operation.current = { body: draft, request_key: crypto.randomUUID() };
        input = operation.current;
      }
      let intended = action;
      if (action === "like" || action === "unlike") {
        intended = likeIntent.current ?? action;
        likeIntent.current = intended;
      }
      const saved = await store.mutateComment(
        comment.comment_id,
        intended,
        input,
      );
      if (saved) {
        setMode("view");
        setDraft("");
        operation.current = null;
        likeIntent.current = null;
        setUncertain(false);
      } else if (action === "reply") setUncertain(true);
    } catch (e) {
      setLocalError(e.message);
    } finally {
      lock.current = false;
    }
  }
  const deleted = comment.is_deleted === true;
  return (
    <li data-comment-id={comment.comment_id}>
      {!deleted && (
        <div className="interest-group-post-heading">
          <strong>{comment.author_name}</strong>
          <time dateTime={comment.created_at.replace(" ", "T")}>
            {formatDate(comment.created_at)}
          </time>
        </div>
      )}
      <p className="interest-group-post-body">
        {deleted ? "Comment deleted" : comment.body}
      </p>
      {!deleted && (
        <>
          <div className="comment-action-icons">
            {comment.can_like && (
              <button
                type="button"
                aria-label={`${comment.liked_by_me ? "Unlike" : "Like"} comment (${comment.like_count})`}
                title={comment.liked_by_me ? "Unlike comment" : "Like comment"}
                className="group-icon-action group-like-action"
                aria-pressed={comment.liked_by_me}
                disabled={busy}
                onClick={() => submit(comment.liked_by_me ? "unlike" : "like")}
              >
                <GroupActionIcon name="heart" filled={comment.liked_by_me} />
                <span>{comment.like_count}</span>
              </button>
            )}
            {!comment.can_like && (
              <span
                className="group-icon-action"
                aria-label={`${comment.like_count ?? 0} likes`}
              >
                <GroupActionIcon name="heart" />
                <span>{comment.like_count ?? 0}</span>
              </span>
            )}
            {comment.parent_comment_id == null && (
              <button
                type="button"
                className="group-icon-action"
                aria-label="Reply"
                title="Reply"
                disabled={busy}
                onClick={() => {
                  setMode("reply");
                  setDraft(operation.current?.body ?? "");
                }}
              >
                <GroupActionIcon name="reply" />
              </button>
            )}
            {comment.can_manage && (
              <>
                <button
                  type="button"
                  className="group-icon-action"
                  aria-label="Edit comment"
                  title="Edit comment"
                  disabled={busy}
                  onClick={() => {
                    setMode("edit");
                    setDraft(comment.body);
                  }}
                >
                  <GroupActionIcon name="edit" />
                </button>
                <button
                  type="button"
                  className="group-icon-action"
                  aria-label="Delete comment"
                  title="Delete comment"
                  disabled={busy}
                  onClick={() => setMode("delete")}
                >
                  <GroupActionIcon name="trash" />
                </button>
              </>
            )}
          </div>
          {(mode === "edit" || mode === "reply") && (
            <form
              onSubmit={(e) => {
                e.preventDefault();
                submit(mode);
              }}
            >
              <label htmlFor={`comment-action-${comment.comment_id}`}>
                {mode === "reply"
                  ? `Reply to ${comment.author_name}: ${comment.body}`
                  : "Edit your comment"}
              </label>
              <ValidatedTextarea
                id={`comment-action-${comment.comment_id}`}
                value={draft}
                disabled={busy || (mode === "reply" && uncertain)}
                onChange={(e) => setDraft(e.target.value)}
              />
              <p>{[...draft].length} / 2000 characters</p>
              {uncertain && mode === "reply" && (
                <p>
                  Your reply is not confirmed. Retry sends the original text
                  with the same request key.
                </p>
              )}
              <button type="submit" disabled={busy}>
                {busy
                  ? "Saving..."
                  : mode === "edit"
                    ? "Save comment"
                    : uncertain
                      ? "Retry reply"
                      : "Post reply"}
              </button>
              <button
                type="button"
                disabled={busy}
                onClick={() => setMode("view")}
              >
                Cancel
              </button>
            </form>
          )}
          {mode === "delete" && (
            <div role="group" aria-label="Confirm comment deletion">
              <p>
                Delete your comment? Its text and author will be hidden;
                existing replies remain.
              </p>
              <button
                type="button"
                disabled={busy}
                onClick={() => submit("delete")}
              >
                Confirm delete
              </button>
              <button
                type="button"
                disabled={busy}
                onClick={() => setMode("view")}
              >
                Cancel
              </button>
            </div>
          )}
        </>
      )}
      {localError && <p role="alert">{localError}</p>}
      {replies.length > 0 && (
        <ol
          className="post-comment-list post-comment-replies"
          role="list"
          aria-label="Replies"
        >
          {replies.map((reply) => (
            <CommentItem
              key={reply.comment_id}
              comment={reply}
              store={store}
              busy={busy}
              formatDate={formatDate}
            />
          ))}
        </ol>
      )}
    </li>
  );
}
