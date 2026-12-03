import { ValidatedInput } from "../../components/ValidatedField.jsx";
import GroupActionIcon from "./GroupActionIcon.jsx";
import React, {
  useEffect,
  useRef,
  useState,
  useSyncExternalStore,
} from "react";
import { createGroupActions } from "./groupManagement.js";
export default function GroupManagement(props) {
  const { group } = props;
  const [store] = useState(() => createGroupActions(props));
  const state = useSyncExternalStore(
    store.subscribe,
    store.getSnapshot,
    store.getSnapshot,
  );
  const root = useRef(null);
  const alive = useRef(true),
    edit = useRef(null),
    remove = useRef(null),
    first = useRef(null),
    dialog = useRef(null),
    cancel = useRef(null),
    previous = useRef("view");
  store.setContext({
    ...props,
    onSaved: (...args) => {
      if (alive.current) props.onSaved(...args);
    },
    onDeleted: (value) => {
      if (alive.current) props.onDeleted(value);
    },
    onUnavailable: () => {
      if (alive.current) props.onUnavailable();
    },
  });
  useEffect(() => {
    alive.current = true;
    return () => {
      alive.current = false;
    };
  }, []);
  useEffect(() => {
    if (state.mode === "edit") first.current?.focus();
    if (state.mode === "view" && previous.current !== "view")
      (
        (previous.current === "edit" ? edit : remove).current || root.current
      )?.focus();
    previous.current = state.mode;
    if (state.mode !== "delete") return;
    const overflow = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    cancel.current?.focus();
    const key = (e) => {
      if (e.key === "Escape") {
        e.preventDefault();
        store.cancel();
      }
      if (e.key === "Tab") {
        const buttons = [
          ...dialog.current.querySelectorAll("button:not([disabled]), a[href]"),
        ];
        const a = buttons[0],
          b = buttons.at(-1);
        if (!buttons.length) {
          e.preventDefault();
          dialog.current.focus();
        } else if (!buttons.includes(document.activeElement)) {
          e.preventDefault();
          (e.shiftKey ? b : a).focus();
        } else if (e.shiftKey && document.activeElement === a) {
          e.preventDefault();
          b.focus();
        } else if (!e.shiftKey && document.activeElement === b) {
          e.preventDefault();
          a.focus();
        }
      }
    };
    document.addEventListener("keydown", key);
    return () => {
      document.body.style.overflow = overflow;
      document.removeEventListener("keydown", key);
    };
  }, [state.mode]);
  const busy = state.pending || state.refreshing;
  const error = state.error && (
    <div
      role="alert"
      id="group-management-error"
      className="interest-group-form-error"
    >
      <p>{state.error}</p>
    </div>
  );
  const recovery = (
    <div className="group-management-recovery">
      <button
        type="button"
        className="interest-group-secondary"
        disabled={busy}
        onClick={() => store.refresh()}
      >
        {state.refreshing
          ? "Refreshing saved details..."
          : "Refresh saved details (keep draft)"}
      </button>
      <a href="#/interest-groups">Back to Interest Groups</a>
      {(state.conflict ||
        (state.base && group.version !== state.base.version)) && (
        <div className="group-management-latest">
          <p>
            Latest saved: <strong>{group.group_name}</strong> ·{" "}
            {group.interest_name} · {group.visibility} (version {group.version}
            ). Your draft is separate.
          </p>
          <button
            type="button"
            className="interest-group-secondary"
            disabled={
              busy ||
              group.is_admin !== true ||
              group.version === state.base?.version
            }
            onClick={() => store.reviewLatest()}
          >
            {state.mode === "delete"
              ? "Use reviewed version for deletion"
              : "Use reviewed version for draft"}
          </button>
        </div>
      )}
    </div>
  );
  const feedback = (
    <>
      {error}
      {state.notice && <p role="status">{state.notice}</p>}
      {state.reviewed && state.mode !== "view" && (
        <p role="status">
          Latest version selected. Review before{" "}
          {state.mode === "delete" ? "deleting" : "saving"}.
        </p>
      )}
      {group.is_admin !== true && state.mode !== "view" && (
        <p role="alert">
          Current admin access is required. Your draft is kept; refresh saved
          details to check access.
        </p>
      )}
    </>
  );
  return (
    <section
      ref={root}
      tabIndex={-1}
      className="group-management"
      aria-label="Group management"
      aria-busy={busy}
    >
      {state.mode === "view" && (
        <>
          {group.is_admin === true && (
            <div className="group-management-actions">
              <button
                ref={edit}
                type="button"
                className="group-icon-action"
                onClick={() => store.edit()}
                aria-label="Edit group"
                title="Edit group"
              >
                <GroupActionIcon name="edit" />
              </button>
              <button
                ref={remove}
                type="button"
                className="group-icon-action"
                onClick={() => store.askDelete()}
                aria-label="Delete group"
                title="Delete group"
              >
                <GroupActionIcon name="trash" />
              </button>
            </div>
          )}
          {feedback}
        </>
      )}
      {state.mode === "edit" && (
        <form
          className="group-details-editor"
          noValidate
          onSubmit={(e) => {
            e.preventDefault();
            store.submit();
          }}
        >
          <h2>Edit group</h2>
          {[
            ["group_name", "Group Name", 150],
            ["interest_name", "Interest / Topic", 100],
          ].map(([field, label, limit], index) => (
            <div key={field}>
              <label htmlFor={`edit-group-${field}`}>{label}</label>
              <ValidatedInput
                ref={index === 0 ? first : undefined}
                id={`edit-group-${field}`}
                name={field}
                limit={limit}
                value={state.draft[field]}
                disabled={busy || group.is_admin !== true}
                onChange={(e) => store.change(field, e.target.value)}
                aria-describedby={`group-${field}-hint${state.error ? " group-management-error" : ""}`}
              />
              <p
                id={`group-${field}-hint`}
                className="interest-group-dialog-hint"
              >
                {[...state.draft[field]].length} / {limit} characters
              </p>
            </div>
          ))}
          <label htmlFor="edit-group-visibility">Visibility</label>
          <select
            id="edit-group-visibility"
            name="visibility"
            value={state.draft.visibility}
            disabled={busy || group.is_admin !== true}
            onChange={(e) => store.change("visibility", e.target.value)}
          >
            <option value="Public">Public</option>
            <option value="Private">Private</option>
          </select>
          <p className="interest-group-dialog-hint">
            Private groups require admin approval to join. Existing members stay
            when visibility changes. Private applicants remain pending until
            admin approval.
          </p>
          {feedback}
          {recovery}
          <div className="group-management-actions">
            <button
              type="submit"
              className="interest-group-primary"
              disabled={busy || state.conflict || group.is_admin !== true}
            >
              {state.pending ? "Saving..." : "Save group"}
            </button>
            <button
              type="button"
              className="interest-group-secondary"
              disabled={busy}
              onClick={() => store.cancel()}
            >
              Cancel
            </button>
          </div>
        </form>
      )}
      {state.mode === "delete" && (
        <div className="interest-group-dialog-backdrop">
          <div
            ref={dialog}
            tabIndex={-1}
            className="interest-group-dialog"
            role="dialog"
            aria-modal="true"
            aria-labelledby="delete-group-title"
            aria-describedby="delete-group-description"
          >
            <h2 id="delete-group-title">Delete group?</h2>
            <p id="delete-group-description">
              Delete “{state.base.group_name}”? This permanently removes its
              memberships, posts, comments, likes, proposals, availability, and
              meetups. This cannot be undone.
            </p>
            {feedback}
            {recovery}
            <div className="interest-group-dialog-actions">
              <button
                ref={cancel}
                type="button"
                className="interest-group-secondary"
                disabled={busy}
                onClick={() => store.cancel()}
              >
                Cancel
              </button>
              <button
                type="button"
                className="interest-group-primary"
                disabled={busy || state.conflict || group.is_admin !== true}
                onClick={() => store.submit(true)}
              >
                {state.pending ? "Deleting..." : "Delete group"}
              </button>
            </div>
          </div>
        </div>
      )}
    </section>
  );
}
