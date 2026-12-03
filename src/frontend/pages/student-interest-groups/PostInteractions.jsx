import { ValidatedTextarea } from "../../components/ValidatedField.jsx";
import MeetupAttendance from "./MeetupAttendance.jsx";
import React, { useEffect, useState, useSyncExternalStore } from "react";
import CommentItem from "./CommentItem.jsx";
import GroupActionIcon from "./GroupActionIcon.jsx";
import { useAutoRefresh } from "./autoRefresh.js";
import { createPostInteractions } from "./postInteractions.js";

export default function PostInteractions({
  post,
  store: suppliedStore,
  csrfToken,
  formatDate,
}) {
  const [fallback] = useState(() =>
    createPostInteractions(post, () => csrfToken),
  );
  const store = suppliedStore || fallback;
  const state = useSyncExternalStore(
    store.subscribe,
    store.getSnapshot,
    store.getSnapshot,
  );
  const summary = state.summary;
  useEffect(() => {
    if (state.notice !== "Your comment is saved.") return;
    const version = state.savedNoticeVersion;
    const timer = setTimeout(() => store.dismissSavedNotice(version), 4000);
    return () => clearTimeout(timer);
  }, [store, state.notice, state.savedNoticeVersion]);
  useAutoRefresh(() => {
    const current = store.getSnapshot();
    if (!current.commentPending && !current.likePending && !current.loading)
      return store.refresh({ background: true });
  });
  return (
    <section
      className="post-interactions"
      aria-label={`Comments and likes on post by ${post.author_name}`}
    >
      {!summary ? (
        <div role="alert">
          Interaction information is unavailable. Updates retry automatically
          when this page is visible.
        </div>
      ) : (
        <>
          <div className="interest-group-post-actions">
            {summary.can_like ? (
              <button
                type="button"
                className="group-icon-action group-like-action"
                aria-label={`${state.likeIntent !== null ? (state.likeIntent ? "Retry like" : "Retry unlike") : summary.liked_by_me ? "Unlike" : "Like"} (${summary.like_count})`}
                title={summary.liked_by_me ? "Unlike" : "Like"}
                aria-pressed={summary.liked_by_me}
                aria-busy={state.likePending}
                disabled={state.likePending}
                onClick={() => store.toggleLike()}
              >
                <GroupActionIcon name="heart" filled={summary.liked_by_me} />
                <span>{summary.like_count}</span>
              </button>
            ) : (
              <span>
                {summary.like_count}{" "}
                {summary.like_count === 1 ? "like" : "likes"}
              </span>
            )}
            {summary.can_comment ? (
              <button
                type="button"
                className="group-icon-action"
                aria-label={`${state.expanded ? "Hide comments" : "Show comments"} (${summary.comment_count})`}
                title={state.expanded ? "Hide comments" : "Show comments"}
                aria-expanded={state.expanded}
                aria-controls={`comments-${post.post_id}`}
                onClick={() => store.toggleComments()}
              >
                <GroupActionIcon name="comment" />
                <span>{summary.comment_count}</span>
              </button>
            ) : (
              <span>
                {summary.comment_count}{" "}
                {summary.comment_count === 1 ? "comment" : "comments"} · Join
                this group to interact.
              </span>
            )}
            {post.meetup_announcement && (
              <MeetupAttendance
                meetupId={post.meetup_announcement.meetup_id}
                cancelled={post.meetup_announcement.state === "cancelled"}
              />
            )}
          </div>
          {state.likeError && (
            <div role="alert" className="interest-group-form-error">
              <p>{state.likeError}</p>
              {state.likeRecovery && (
                <p>
                  Updates retry automatically. You can retry the heart action
                  once the current state is confirmed.
                </p>
              )}
            </div>
          )}
          {state.commentError && (!state.expanded || !summary.can_comment) && (
            <div role="alert" className="interest-group-form-error">
              <p>{state.commentError}</p>
              <p>
                Your draft is kept while access and saved comments update
                automatically.
              </p>
            </div>
          )}
          {state.expanded && summary.can_comment && (
            <div id={`comments-${post.post_id}`} className="post-comments">
              <h3>Comments</h3>
              {state.loading && <p role="status">Loading comments...</p>}
              {state.comments &&
                (state.comments.length ? (
                  <ol className="post-comment-list" role="list">
                    {state.comments
                      .filter((comment) => comment.parent_comment_id == null)
                      .map((comment) => (
                        <CommentItem
                          key={comment.comment_id}
                          comment={comment}
                          replies={state.comments.filter(
                            (reply) =>
                              reply.parent_comment_id === comment.comment_id,
                          )}
                          store={store}
                          busy={state.commentPending}
                          formatDate={formatDate}
                        />
                      ))}
                  </ol>
                ) : (
                  <p>No comments yet.</p>
                ))}
              {!state.comments && !state.loading && (
                <button
                  type="button"
                  className="interest-group-secondary"
                  onClick={() => store.loadComments()}
                >
                  Retry loading comments
                </button>
              )}
              <form
                noValidate
                onSubmit={(event) => {
                  event.preventDefault();
                  store.submitComment();
                }}
                aria-busy={state.commentPending}
              >
                <label htmlFor={`comment-draft-${post.post_id}`}>
                  Write a comment
                </label>
                <ValidatedTextarea
                  id={`comment-draft-${post.post_id}`}
                  rows={3}
                  value={state.draft}
                  disabled={state.commentPending}
                  aria-invalid={Boolean(state.commentError)}
                  aria-describedby={`comment-count-${post.post_id}${state.commentError ? ` comment-error-${post.post_id}` : ""}`}
                  onChange={(event) => store.setDraft(event.target.value)}
                />
                <p id={`comment-count-${post.post_id}`}>
                  {[...state.draft].length} / 2000 characters
                </p>
                {state.commentError && (
                  <div
                    id={`comment-error-${post.post_id}`}
                    role="alert"
                    className="interest-group-form-error"
                  >
                    <p>{state.commentError}</p>
                    {state.commentRecovery && (
                      <p>
                        Membership and saved comments update automatically. Your
                        draft is kept.
                      </p>
                    )}
                  </div>
                )}
                {state.operation && !state.commentPending && (
                  <div className="post-comment-retry">
                    <p>
                      The original comment is not confirmed. Retrying sends this
                      original text with the same request key:
                    </p>
                    <blockquote>{state.operation.body}</blockquote>
                    {state.draft !== state.operation.draft && (
                      <p>Your changed draft is separate and will be kept.</p>
                    )}
                    <button
                      type="button"
                      className="interest-group-secondary"
                      disabled={state.conflict || state.loading}
                      onClick={() => store.submitComment(true)}
                    >
                      Retry original comment
                    </button>
                    <button
                      type="button"
                      className="interest-group-secondary"
                      disabled={state.loading}
                      onClick={() => store.loadComments()}
                    >
                      Review saved comments
                    </button>
                    <button
                      type="button"
                      className="interest-group-secondary"
                      onClick={() => store.startSeparateComment()}
                    >
                      Prepare a separate comment
                    </button>
                  </div>
                )}
                <button
                  type="submit"
                  className="interest-group-primary"
                  disabled={
                    state.commentPending ||
                    state.loading ||
                    Boolean(state.operation)
                  }
                >
                  {state.commentPending ? "Posting comment..." : "Post comment"}
                </button>
              </form>
            </div>
          )}
        </>
      )}
      {state.notice && <p role="status">{state.notice}</p>}
    </section>
  );
}
