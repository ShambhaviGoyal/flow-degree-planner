import { ValidatedTextarea } from "../../components/ValidatedField.jsx";
import MeetupSchedule from "./MeetupSchedule.jsx";
import PostAttachments from "./PostAttachments.jsx";
import GroupActionIcon from "./GroupActionIcon.jsx";
import React, { useEffect, useReducer, useRef } from "react";
import { validInteractionSummary } from "./postInteractions.js";
import PostInteractions from "./PostInteractions.jsx";
import { requestApi } from "../../lib/api.js";

const endpoint = "controllers/interest-groups/posts.php";

export const initialPostAction = {
  mode: "view",
  draft: "",
  pending: false,
  error: "",
  refresh: false,
};

export function postActionReducer(state, action) {
  if (state.pending && !["saved", "deleted", "failed"].includes(action.type))
    return state;
  switch (action.type) {
    case "edit":
      return { ...initialPostAction, mode: "edit", draft: action.body };
    case "delete":
      return { ...initialPostAction, mode: "delete" };
    case "cancel":
      return { ...initialPostAction };
    case "draft":
      return { ...state, draft: action.body, error: "" };
    case "begin":
      return { ...state, pending: true, error: "", refresh: false };
    case "saved":
    case "deleted":
      return { ...initialPostAction };
    case "failed":
      return {
        ...state,
        pending: false,
        error: action.error,
        refresh: action.refresh === true,
      };
    default:
      return state;
  }
}

// Shared by the UI and its tests; the synchronous lock blocks double submissions.
export async function submitPostAction({
  post,
  body,
  deleting,
  csrfToken,
  validate,
  lock,
  dispatch,
  onSaved,
  onDeleted,
}) {
  if (
    lock.current ||
    post.can_manage !== true ||
    post.meetup_announcement != null
  )
    return;
  const validated = deleting ? null : validate(body);
  if (validated?.error || !csrfToken) {
    dispatch({
      type: "failed",
      error:
        validated?.error ||
        "The group is still loading. Refresh and try again.",
      refresh: !csrfToken,
    });
    return;
  }
  lock.current = true;
  dispatch({ type: "begin" });
  try {
    const result = await requestApi(endpoint, {
      method: deleting ? "DELETE" : "PATCH",
      json: deleting
        ? { group_id: post.group_id, post_id: post.post_id }
        : {
            group_id: post.group_id,
            post_id: post.post_id,
            body: validated.body,
          },
      headers: { "X-CSRF-Token": csrfToken },
    });
    if (result.success !== true)
      throw new Error("The saved post response is incomplete.");
    if (deleting) {
      if (
        result.group_id !== post.group_id ||
        result.post_id !== post.post_id
      ) {
        throw new Error("The deleted post response is incomplete.");
      }
      onDeleted(post);
      dispatch({ type: "deleted" });
    } else {
      const saved = result.post;
      if (
        saved?.post_id !== post.post_id ||
        saved.group_id !== post.group_id ||
        saved.author_student_id !== post.author_student_id ||
        saved.created_at !== post.created_at ||
        typeof saved.body !== "string" ||
        typeof saved.author_name !== "string" ||
        typeof saved.can_manage !== "boolean" ||
        !validInteractionSummary(saved)
      ) {
        throw new Error("The saved post response is incomplete.");
      }
      onSaved(saved);
      dispatch({ type: "saved" });
    }
  } catch (error) {
    dispatch({
      type: "failed",
      error: error.message,
      refresh: [401, 403, 404].includes(error.status),
    });
  } finally {
    lock.current = false;
  }
}

export default function InterestGroupPost({
  post,
  targeted = false,
  csrfToken,
  validate,
  formatDate,
  onSaved,
  onDeleted,
  onRefresh,
  interactions,
}) {
  const [state, dispatch] = useReducer(postActionReducer, initialPostAction);
  useEffect(() => {
    if (state.refresh) onRefresh?.();
  }, [state.refresh]);
  const lock = useRef(false);
  const active = useRef(true);
  const dialog = useRef(null);
  const cancel = useRef(null);
  const trigger = useRef(null);
  const editor = useRef(null);
  const previousMode = useRef("view");
  useEffect(() => {
    active.current = true;
    return () => {
      active.current = false;
    };
  }, []);
  useEffect(() => {
    if (state.mode === "view" && previousMode.current === "edit")
      trigger.current?.focus();
    previousMode.current = state.mode;
    if (state.mode === "edit") editor.current?.focus();
    if (state.mode !== "delete") return;
    const previous = document.activeElement;
    const overflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    cancel.current?.focus();
    const onKey = (event) => {
      if (event.key === "Escape") {
        event.preventDefault();
        if (!lock.current) dispatch({ type: "cancel" });
      }
      if (event.key === "Tab") {
        const buttons = [
          ...dialog.current.querySelectorAll("button:not([disabled])"),
        ];
        if (!buttons.length) {
          event.preventDefault();
          return;
        }
        const first = buttons[0],
          last = buttons.at(-1);
        if (!buttons.includes(document.activeElement)) {
          event.preventDefault();
          (event.shiftKey ? last : first).focus();
        } else if (event.shiftKey && document.activeElement === first) {
          event.preventDefault();
          last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
          event.preventDefault();
          first.focus();
        }
      }
    };
    document.addEventListener("keydown", onKey);
    return () => {
      document.body.style.overflow = overflow;
      document.removeEventListener("keydown", onKey);
      if (previous?.isConnected) previous.focus();
    };
  }, [state.mode]);
  const submit = (deleting) =>
    submitPostAction({
      post,
      body: state.draft,
      deleting,
      csrfToken,
      validate,
      lock,
      dispatch: (action) => {
        if (active.current) dispatch(action);
      },
      onSaved: (saved) => {
        if (active.current) {
          onSaved(saved);
        }
      },
      onDeleted: (deleted) => {
        if (active.current) onDeleted(deleted);
      },
    });
  const cancelEdit = () => {
    dispatch({ type: "cancel" });
  };
  const feedback = state.error && (
    <div
      className="interest-group-form-error"
      role="alert"
      id={`post-action-feedback-${post.post_id}`}
    >
      <p>{state.error}</p>
      {state.refresh && (
        <button
          type="button"
          className="interest-group-secondary"
          onClick={onRefresh}
          disabled={state.pending}
        >
          Refresh posts
        </button>
      )}
    </div>
  );
  const announcement = post.meetup_announcement;
  return (
    <article
      id={`group-post-${post.post_id}`}
      tabIndex={-1}
      className={`card interest-group-post${targeted ? " interest-group-post-target" : ""}`}
      aria-busy={state.pending}
      aria-labelledby={
        announcement ? `announcement-heading-${post.post_id}` : undefined
      }
    >
      {announcement && (
        <div className="interest-group-announcement-heading">
          <h3 id={`announcement-heading-${post.post_id}`}>
            <GroupActionIcon name="announcement" />{" "}
            {announcement.title || "Meetup announcement"}
          </h3>
          <span
            className={`interest-group-announcement-state${announcement.state === "cancelled" ? " cancelled" : ""}`}
          >
            {announcement.state === "cancelled" ? "Cancelled" : "Event"}
          </span>
        </div>
      )}
      <div className="interest-group-post-heading">
        <strong>{post.author_name}</strong>
        {post.can_manage === true && !announcement && (
          <div className="group-card-management-actions">
            <button
              ref={trigger}
              type="button"
              className="group-icon-action"
              disabled={state.pending || state.mode !== "view"}
              onClick={() => dispatch({ type: "edit", body: post.body })}
              aria-label={`Edit post by ${post.author_name}`}
              title="Edit post"
            >
              <GroupActionIcon name="edit" />
            </button>
            <button
              type="button"
              className="group-icon-action"
              disabled={state.pending || state.mode !== "view"}
              onClick={() => dispatch({ type: "delete" })}
              aria-label={`Delete post by ${post.author_name}`}
              title="Delete post"
            >
              <GroupActionIcon name="trash" />
            </button>
          </div>
        )}
      </div>
      {state.mode === "edit" ? (
        <form
          className="interest-group-post-editor"
          noValidate
          onSubmit={(event) => {
            event.preventDefault();
            submit(false);
          }}
        >
          <label htmlFor={`edit-post-${post.post_id}`}>Edit post</label>
          <ValidatedTextarea
            ref={editor}
            id={`edit-post-${post.post_id}`}
            rows={6}
            value={state.draft}
            disabled={state.pending}
            aria-invalid={Boolean(state.error)}
            aria-describedby={`edit-post-count-${post.post_id}${state.error ? ` post-action-feedback-${post.post_id}` : ""}`}
            onChange={(event) =>
              dispatch({ type: "draft", body: event.target.value })
            }
          />
          <p id={`edit-post-count-${post.post_id}`}>
            {[...state.draft].length} / 2000 characters
          </p>
          {feedback}
          <div className="interest-group-post-actions">
            <button
              type="submit"
              className="interest-group-primary"
              disabled={state.pending || post.can_manage !== true}
            >
              {state.pending ? "Saving..." : "Save"}
            </button>
            <button
              type="button"
              className="interest-group-secondary"
              disabled={state.pending}
              onClick={cancelEdit}
            >
              Cancel
            </button>
          </div>
        </form>
      ) : announcement ? (
        <div className="interest-group-event-details">
          {announcement.starts_at && announcement.ends_at ? (
            <p>
              <MeetupSchedule
                startsAt={announcement.starts_at}
                endsAt={announcement.ends_at}
              />
            </p>
          ) : (
            <p>Schedule unavailable for this older event.</p>
          )}
          <p>
            <strong>Location:</strong> {announcement.location || "Unavailable"}
          </p>
        </div>
      ) : (
        <p className="interest-group-post-body">{post.body}</p>
      )}
      <PostAttachments attachments={post.attachments} />
      <time
        className="interest-group-post-date"
        dateTime={post.created_at.replace(" ", "T")}
      >
        {formatDate(post.created_at)}
      </time>
      <PostInteractions
        post={post}
        store={interactions}
        csrfToken={csrfToken}
        formatDate={formatDate}
        onRefresh={onRefresh}
      />
      {state.mode === "delete" && (
        <div className="interest-group-dialog-backdrop">
          <div
            ref={dialog}
            className="interest-group-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby={`delete-post-title-${post.post_id}`}
            aria-describedby={`delete-post-description-${post.post_id}`}
          >
            <h2 id={`delete-post-title-${post.post_id}`}>Delete post?</h2>
            <p id={`delete-post-description-${post.post_id}`}>
              This permanently deletes your post. This action cannot be undone.
            </p>
            {feedback}
            <div className="interest-group-dialog-actions">
              <button
                ref={cancel}
                type="button"
                className="interest-group-secondary"
                disabled={state.pending}
                onClick={() => dispatch({ type: "cancel" })}
              >
                Cancel
              </button>
              <button
                type="button"
                className="interest-group-primary"
                disabled={state.pending || post.can_manage !== true}
                onClick={() => submit(true)}
              >
                {state.pending ? "Deleting..." : "Delete"}
              </button>
            </div>
          </div>
        </div>
      )}
    </article>
  );
}
