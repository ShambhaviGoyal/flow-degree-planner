import { requestApi } from "../../lib/api.js";
import { validGroupVisibility } from "./groupVisibility.js";
const endpoint = "controllers/interest-groups/groups.php";
const positive = (v) => Number.isSafeInteger(v) && v > 0 && v <= 2147483647;
export function validateGroupDraft(draft) {
  const result = {};
  for (const [field, label, limit] of [
    ["group_name", "Group Name", 150],
    ["interest_name", "Interest / Topic", 100],
  ]) {
    const value =
      typeof draft?.[field] === "string"
        ? draft[field].replace(/^\p{White_Space}+|\p{White_Space}+$/gu, "")
        : "";
    if (/\p{Surrogate}/u.test(value))
      return { error: `${label} contains invalid text.` };
    if (!value) return { error: `${label} is required.` };
    if ([...value].length > limit)
      return { error: `${label} must be ${limit} characters or fewer.` };
    result[field] = value;
  }
  if (!validGroupVisibility(draft?.visibility))
    return { error: "Visibility must be Public or Private." };
  return { ...result, visibility: draft.visibility, error: "" };
}
export function validManagedGroup(group, id, viewer) {
  return (
    group?.group_id === id &&
    positive(group.version) &&
    positive(group.current_student_id) &&
    (viewer === undefined || group.current_student_id === viewer) &&
    typeof group.group_name === "string" &&
    typeof group.interest_name === "string" &&
    !validateGroupDraft(group).error &&
    typeof group.is_admin === "boolean" &&
    typeof group.is_member === "boolean" &&
    typeof group.matches_interests === "boolean" &&
    ((Number.isSafeInteger(group.member_count) && group.member_count >= 0) ||
      (group.visibility === "Private" &&
        group.is_member === false &&
        group.member_count === null)) &&
    typeof group.created_at === "string"
  );
}
export function reconcileGroupMetadata(current, incoming, deleted = false) {
  if (deleted) return null;
  return current?.group_id === incoming.group_id &&
    current.version > incoming.version
    ? current
    : incoming;
}
export function clearGroupCommentDrafts(viewerId, groupId, postIds, storage) {
  try {
    storage ??= globalThis.sessionStorage;
    const prefix = `flow-comment-draft:${viewerId}:`;
    const keys = Array.from({ length: storage.length }, (_, i) =>
      storage.key(i),
    );
    for (const key of keys) {
      if (!key?.startsWith(prefix)) continue;
      let value;
      try {
        value = JSON.parse(storage.getItem(key));
      } catch {
        /* Legacy draft may be unreadable. */
      }
      if (
        value?.group_id === groupId ||
        postIds.has(Number(key.slice(prefix.length)))
      )
        storage.removeItem(key);
    }
  } catch {
    /* Browser storage is optional. */
  }
}
export function createGroupActions(initialContext, request = requestApi) {
  let context = initialContext,
    locked = false;
  let state = {
    mode: "view",
    draft: null,
    base: null,
    pending: false,
    refreshing: false,
    error: "",
    conflict: false,
    reviewed: false,
    notice: "",
  };
  const listeners = new Set();
  const publish = (patch) => {
    state = { ...state, ...patch };
    listeners.forEach((f) => f());
  };
  const begin = (mode) => {
    if (locked || context.group.is_admin !== true) return;
    publish({
      mode,
      base: context.group,
      draft:
        mode === "edit"
          ? {
              group_name: context.group.group_name,
              interest_name: context.group.interest_name,
              visibility: context.group.visibility,
            }
          : null,
      error: "",
      conflict: false,
      reviewed: false,
      notice: "",
    });
  };
  const store = {
    subscribe(fn) {
      listeners.add(fn);
      return () => listeners.delete(fn);
    },
    getSnapshot: () => state,
    setContext(value) {
      context = value;
    },
    edit: () => begin("edit"),
    askDelete: () => begin("delete"),
    cancel() {
      if (!locked)
        publish({
          mode: "view",
          draft: null,
          base: null,
          error: "",
          conflict: false,
        });
    },
    change(field, value) {
      if (!locked && state.mode === "edit")
        publish({ draft: { ...state.draft, [field]: value } });
    },
    reviewLatest() {
      if (
        !locked &&
        context.group.is_admin === true &&
        context.group.version !== state.base?.version
      )
        publish({
          base: context.group,
          conflict: false,
          error: "",
          reviewed: true,
        });
    },
    async refresh() {
      if (locked) return;
      locked = true;
      publish({ refreshing: true, error: "" });
      const callbacks = context,
        { group_id, current_student_id } = callbacks.group;
      try {
        const data = await request(`${endpoint}?group_id=${group_id}`);
        if (
          data.success !== true ||
          !validManagedGroup(data.group, group_id, current_student_id) ||
          typeof data.csrfToken !== "string"
        )
          throw new Error(
            "The group response is incomplete. Try refreshing again.",
          );
        callbacks.onSaved(data.group, data.csrfToken);
        publish({
          notice:
            "Saved details refreshed. Your draft and its original version are kept until you explicitly review or cancel.",
          conflict:
            state.base !== null && data.group.version !== state.base.version,
        });
      } catch (error) {
        publish({ error: error.message });
        if (error.status === 404) callbacks.onUnavailable?.();
      } finally {
        locked = false;
        publish({ refreshing: false });
      }
    },
    async submit(deleting = false) {
      if (
        locked ||
        context.group.is_admin !== true ||
        state.mode !== (deleting ? "delete" : "edit") ||
        state.conflict
      )
        return;
      if (context.group.version !== state.base.version) {
        publish({
          conflict: true,
          error:
            "Saved details changed. Review the latest version before continuing; your draft is kept.",
        });
        return;
      }
      const input = deleting ? {} : validateGroupDraft(state.draft);
      if (input.error) {
        publish({ error: input.error });
        return;
      }
      if (!context.csrfToken) {
        publish({ error: "Refresh saved details before making changes." });
        return;
      }
      const callbacks = context,
        { group_id, version, current_student_id, created_at } = state.base;
      locked = true;
      publish({ pending: true, error: "", notice: "" });
      try {
        const result = await request(endpoint, {
          method: deleting ? "DELETE" : "PATCH",
          json: deleting
            ? { group_id, version }
            : {
                group_id,
                version,
                group_name: input.group_name,
                interest_name: input.interest_name,
                visibility: input.visibility,
              },
          headers: { "X-CSRF-Token": callbacks.csrfToken },
        });
        if (result.success !== true)
          throw new Error(
            "The group response is incomplete. Refresh saved details before retrying.",
          );
        if (deleting) {
          if (result.group_id !== group_id)
            throw new Error(
              "The deletion response does not identify this group. Refresh saved details before retrying.",
            );
          callbacks.onDeleted(result);
        } else {
          if (
            !validManagedGroup(result.group, group_id, current_student_id) ||
            result.group.version !== version + 1 ||
            result.group.created_at !== created_at ||
            result.group.group_name !== input.group_name ||
            result.group.interest_name !== input.interest_name ||
            result.group.visibility !== input.visibility
          )
            throw new Error(
              "The saved group response is incomplete. Refresh saved details before retrying.",
            );
          callbacks.onSaved(result.group);
        }
        publish({
          mode: "view",
          base: null,
          draft: null,
          conflict: false,
          notice: deleting ? "" : "Group details saved.",
        });
      } catch (error) {
        publish({
          error:
            error.code === "duplicate_group"
              ? "That Group Name and Interest / Topic combination already exists. Change your draft and try again."
              : error.code === "stale_version"
                ? "Another admin changed this group. Refresh saved details and review before continuing; your draft is kept."
                : error.message,
          conflict:
            error.code === "stale_version" ||
            (error.status === 409 && error.code !== "duplicate_group"),
        });
      } finally {
        locked = false;
        publish({ pending: false });
      }
    },
  };
  return store;
}
