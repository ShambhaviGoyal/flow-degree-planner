import { requestApi } from "../../lib/api.js";

const commentsEndpoint = "controllers/interest-groups/post-comments.php";
const likesEndpoint = "controllers/interest-groups/post-likes.php";
const count = (value) => Number.isSafeInteger(value) && value >= 0;
export function validInteractionSummary(value) {
  return (
    value &&
    count(value.comment_count) &&
    count(value.like_count) &&
    typeof value.liked_by_me === "boolean" &&
    typeof value.can_comment === "boolean" &&
    typeof value.can_like === "boolean"
  );
}
export function validateCommentBody(value) {
  if (typeof value !== "string" || /[\uD800-\uDFFF]/u.test(value))
    return { error: "Enter valid comment text." };
  // PHP's Unicode whitespace trimming includes NEL and excludes the BOM.
  const body = value.replace(/^\p{White_Space}+|\p{White_Space}+$/gu, "");
  if (!body) return { body, error: "Write a comment before submitting." };
  if ([...body].length > 2000)
    return { body, error: "Comments must be 2000 characters or fewer." };
  return { body, error: "" };
}
export function validComment(comment, postId) {
  return (
    comment &&
    Number.isSafeInteger(comment.comment_id) &&
    comment.comment_id > 0 &&
    comment.post_id === postId &&
    (comment.author_student_id === null ||
      (Number.isSafeInteger(comment.author_student_id) &&
        comment.author_student_id > 0)) &&
    (typeof comment.author_name === "string" ||
      (comment.is_deleted === true &&
        comment.author_name === null &&
        comment.author_student_id === null &&
        comment.body === "Comment deleted")) &&
    typeof comment.body === "string" &&
    typeof comment.created_at === "string"
  );
}
export function mergeComments(comments, saved) {
  return comments.some((item) => item.comment_id === saved.comment_id)
    ? comments.map((item) =>
        item.comment_id === saved.comment_id ? saved : item,
      )
    : [...comments, saved].sort(
        (a, b) =>
          a.created_at.localeCompare(b.created_at) ||
          a.comment_id - b.comment_id,
      );
}
const summaryOf = (value) => ({
  comment_count: value.comment_count,
  like_count: value.like_count,
  liked_by_me: value.liked_by_me,
  can_comment: value.can_comment,
  can_like: value.can_like,
});

/** Tab-local persistence is scoped to the server-provided viewer ID, never author identity. */
export function commentDraftStorage(studentId, postId, groupId) {
  const key = `flow-comment-draft:${studentId}:${postId}`;
  return {
    viewerId: studentId,
    read() {
      try {
        return JSON.parse(sessionStorage.getItem(key));
      } catch {
        return null;
      }
    },
    write(value) {
      try {
        if (!value.draft && !value.operation) sessionStorage.removeItem(key);
        else
          sessionStorage.setItem(
            key,
            JSON.stringify({
              ...value,
              ...(groupId === undefined ? {} : { group_id: groupId }),
            }),
          );
      } catch {
        /* In-page recovery still works when browser storage is unavailable. */
      }
    },
    clear() {
      try {
        sessionStorage.removeItem(key);
      } catch {
        /* Optional browser storage. */
      }
    },
  };
}

/** One store per post, retained by the page across reload/error rendering. No optimistic writes. */
export function createPostInteractions(
  post,
  getToken = () => "",
  request = requestApi,
  makeKey = () => crypto.randomUUID(),
  persistence,
  onAccessLost = () => {},
) {
  let state = {
    summary: validInteractionSummary(post) ? summaryOf(post) : null,
    expanded: false,
    comments: null,
    draft: "",
    loading: false,
    commentPending: false,
    commentError: "",
    commentRecovery: false,
    operation: null,
    conflict: false,
    likePending: false,
    likeError: "",
    likeRecovery: false,
    likeIntent: null,
    notice: "",
    savedNoticeVersion: 0,
  };
  const retained = persistence?.read();
  if (retained && typeof retained.draft === "string")
    state.draft = retained.draft;
  const prior = retained?.operation;
  if (
    prior &&
    typeof prior.key === "string" &&
    /^[A-Za-z0-9_-]{1,64}$/.test(prior.key) &&
    typeof prior.draft === "string" &&
    !validateCommentBody(prior.body).error &&
    validateCommentBody(prior.body).body === prior.body
  ) {
    state.operation = { key: prior.key, body: prior.body, draft: prior.draft };
  }
  let live = true,
    revision = 0,
    commentSequence = 0,
    likeSequence = 0,
    token = "";
  let refreshing = false;
  let capabilitySequence = 0,
    commentDataVersion = 0,
    likeDataVersion = 0;
  const listeners = new Set();
  const publish = (patch) => {
    if (live) {
      state = { ...state, ...patch };
      if ("draft" in patch || "operation" in patch)
        persistence?.write({ draft: state.draft, operation: state.operation });
      listeners.forEach((fn) => fn());
    }
  };
  const current = (lane, ticket) =>
    live && (lane === "comment" ? commentSequence : likeSequence) === ticket;
  const validate = (result) => {
    if (
      result.success !== true ||
      result.group_id !== post.group_id ||
      result.post_id !== post.post_id ||
      !validInteractionSummary(result)
    ) {
      throw new Error(
        "The interaction response is incomplete. Refresh and try again.",
      );
    }
    return result;
  };
  const failure = (error, lane) => {
    const recovery =
      [401, 403, 404, 409].includes(error.status) || !error.status;
    const lost =
      [401, 404].includes(error.status) ||
      (error.status === 403 &&
        error.message !== "Reload groups before making changes.");
    const patch =
      lane === "comment"
        ? {
            commentError: error.message,
            commentRecovery: recovery,
            conflict: error.status === 409,
          }
        : { likeError: error.message, likeRecovery: recovery };
    if (lost && state.summary) {
      patch.summary = { ...state.summary, can_comment: false, can_like: false };
      patch.comments = null;
    }
    publish(patch);
    if (lost) onAccessLost(error);
  };
  // Each lane owns only its own counts/selection; an older comments response must never revert a like.
  const apply = (result, lane, capabilityTicket, crossTicket) => {
    const base = state.summary || summaryOf(result);
    const summary =
      lane === "comment"
        ? {
            ...base,
            comment_count: result.comment_count,
            can_comment: result.can_comment,
          }
        : {
            ...base,
            like_count: result.like_count,
            liked_by_me: result.liked_by_me,
            can_like: result.can_like,
            can_comment: result.can_comment,
          };
    if (lane === "comment") {
      commentDataVersion++;
      if (crossTicket === likeDataVersion && !state.likePending) {
        summary.like_count = result.like_count;
        summary.liked_by_me = result.liked_by_me;
        likeDataVersion++;
      }
    } else {
      likeDataVersion++;
      if (
        crossTicket === commentDataVersion &&
        !state.loading &&
        !state.commentPending
      ) {
        summary.comment_count = result.comment_count;
        commentDataVersion++;
      }
    }
    if (capabilityTicket === capabilitySequence) {
      summary.can_comment = result.can_comment;
      summary.can_like = result.can_like;
    } else {
      summary.can_comment = base.can_comment;
      summary.can_like = base.can_like;
    }
    const patch = { summary };
    if (!summary.can_comment) patch.comments = null;
    publish(patch);
  };
  const store = {
    groupId: post.group_id,
    viewerId: persistence?.viewerId,
    revokeMembership() {
      if (!live) return;
      revision++;
      commentSequence++;
      likeSequence++;
      capabilitySequence++;
      publish({
        summary: state.summary
          ? { ...state.summary, can_comment: false, can_like: false }
          : null,
        comments: null,
        loading: false,
        commentPending: false,
        likePending: false,
      });
    },
    subscribe(fn) {
      listeners.add(fn);
      return () => listeners.delete(fn);
    },
    getSnapshot: () => state,
    dismissSavedNotice(version) {
      if (
        state.notice === "Your comment is saved." &&
        state.savedNoticeVersion === version
      )
        publish({ notice: "" });
    },
    getRevision: () => revision,
    dispose() {
      persistence?.clear();
      live = false;
      revision++;
      commentSequence++;
      likeSequence++;
      listeners.clear();
    },
    acceptPost(value, ticket) {
      if (
        !live ||
        ticket !== revision ||
        state.loading ||
        state.commentPending ||
        state.likePending ||
        !validInteractionSummary(value)
      )
        return;
      revision++;
      commentSequence++;
      likeSequence++;
      capabilitySequence++;
      commentDataVersion++;
      likeDataVersion++;
      publish({
        summary: summaryOf(value),
        ...(!value.can_comment ? { comments: null } : {}),
      });
    },
    setDraft(draft) {
      publish({
        draft,
        commentError: state.operation ? state.commentError : "",
        notice: "",
      });
    },
    startSeparateComment() {
      if (state.commentPending) return;
      publish({
        operation: null,
        conflict: false,
        commentError: "",
        notice:
          "A separate submission is ready. The original comment may already exist; review comments before posting.",
      });
    },
    async toggleComments() {
      if (!state.summary?.can_comment) return;
      publish({ expanded: !state.expanded });
      if (state.expanded) await store.loadComments();
    },
    async loadComments({ background = false } = {}) {
      if (
        !live ||
        !state.summary?.can_comment ||
        state.loading ||
        state.commentPending
      )
        return;
      const capabilityTicket = ++capabilitySequence;
      const crossTicket = likeDataVersion;
      const ticket = ++commentSequence;
      revision++;
      publish(
        background && state.comments
          ? {}
          : { loading: true, commentError: "", commentRecovery: false },
      );
      try {
        const result = validate(
          await request(
            `${commentsEndpoint}?group_id=${post.group_id}&post_id=${post.post_id}`,
          ),
        );
        if (
          !Array.isArray(result.comments) ||
          !result.comments.every((item) => validComment(item, post.post_id)) ||
          new Set(result.comments.map((item) => item.comment_id)).size !==
            result.comments.length ||
          result.comment_count !== result.comments.length ||
          typeof result.csrfToken !== "string" ||
          !result.can_comment
        ) {
          throw new Error(
            "The comments response is incomplete. Refresh and try again.",
          );
        }
        if (!current("comment", ticket)) return;
        token = result.csrfToken;
        apply(result, "comment", capabilityTicket, crossTicket);
        publish({
          comments: state.summary?.can_comment ? result.comments : null,
        });
      } catch (error) {
        if (current("comment", ticket)) failure(error, "comment");
      } finally {
        if (current("comment", ticket)) {
          revision++;
          publish({ loading: false });
        }
      }
    },
    async mutateComment(commentId, action, input = {}) {
      if (
        !live ||
        state.commentPending ||
        state.loading ||
        !state.summary?.can_comment
      )
        return null;
      if (["edit", "reply"].includes(action)) {
        const body = validateCommentBody(input.body);
        if (body.error) {
          publish({ commentError: body.error });
          return null;
        }
        input = { ...input, body: body.body };
      }
      const capabilityTicket = ++capabilitySequence,
        crossTicket = likeDataVersion,
        ticket = ++commentSequence;
      revision++;
      publish({ commentPending: true, commentError: "" });
      let refresh = false;
      try {
        const result = validate(
          await request("controllers/interest-groups/comment-actions.php", {
            method: "POST",
            json: {
              group_id: post.group_id,
              post_id: post.post_id,
              comment_id: commentId,
              action,
              ...input,
            },
            headers: { "X-CSRF-Token": token || getToken() },
          }),
        );
        if (
          !validComment(result.comment, post.post_id) ||
          (action !== "reply" && result.comment.comment_id !== commentId) ||
          (action === "reply" && result.comment.parent_comment_id !== commentId)
        )
          throw new Error(
            "The comment response is incomplete. Refresh and retry.",
          );
        const prior = state.comments?.find(
          (comment) => comment.comment_id === commentId,
        );
        if (
          (["edit", "reply"].includes(action) &&
            result.comment.body !== input.body) ||
          (action === "delete" &&
            (result.comment.is_deleted !== true ||
              result.comment.author_student_id !== null ||
              result.comment.author_name !== null)) ||
          (["like", "unlike"].includes(action) &&
            result.comment.liked_by_me !== (action === "like")) ||
          (action !== "reply" &&
            prior &&
            (result.comment.parent_comment_id !== prior.parent_comment_id ||
              (action !== "delete" &&
                result.comment.author_student_id !== prior.author_student_id)))
        )
          throw new Error(
            "The comment response does not match your request. Refresh and retry.",
          );
        if (!current("comment", ticket)) return null;
        apply(result, "comment", capabilityTicket, crossTicket);
        publish({
          comments: state.comments
            ? mergeComments(state.comments, result.comment)
            : null,
          ...(action === "reply"
            ? {
                notice: "Your comment is saved.",
                savedNoticeVersion: state.savedNoticeVersion + 1,
              }
            : {}),
        });
        return result.comment;
      } catch (error) {
        if (current("comment", ticket)) {
          failure(error, "comment");
          refresh = [403, 404, 409].includes(error.status);
        }
        return null;
      } finally {
        if (current("comment", ticket)) {
          revision++;
          publish({ commentPending: false });
        }
        if (refresh) {
          await store.refresh({ background: true });
        }
      }
    },
    async submitComment(retry = false) {
      if (
        !live ||
        state.commentPending ||
        state.loading ||
        !state.summary?.can_comment
      )
        return;
      if (state.operation && !retry) return;
      let operation = state.operation;
      if (!operation) {
        const validated = validateCommentBody(state.draft);
        if (validated.error) {
          publish({ commentError: validated.error });
          return;
        }
        if (!(token || getToken())) {
          publish({
            commentError: "Refresh interactions before submitting.",
            commentRecovery: true,
          });
          return;
        }
        let key;
        try {
          key = makeKey();
        } catch {
          publish({
            commentError:
              "Unable to prepare a comment request. Refresh and try again.",
            commentRecovery: true,
          });
          return;
        }
        if (typeof key !== "string" || !/^[A-Za-z0-9_-]{1,64}$/.test(key)) {
          publish({
            commentError:
              "Unable to prepare a comment request. Refresh and try again.",
            commentRecovery: true,
          });
          return;
        }
        operation = { key, body: validated.body, draft: state.draft };
      }
      const capabilityTicket = ++capabilitySequence;
      const crossTicket = likeDataVersion;
      const ticket = ++commentSequence;
      revision++;
      publish({
        operation,
        commentPending: true,
        commentError: "",
        conflict: false,
        notice: "",
      });
      try {
        const result = validate(
          await request(commentsEndpoint, {
            method: "POST",
            json: {
              group_id: post.group_id,
              post_id: post.post_id,
              body: operation.body,
              request_key: operation.key,
            },
            headers: { "X-CSRF-Token": token || getToken() },
          }),
        );
        if (
          !validComment(result.comment, post.post_id) ||
          result.comment.body !== operation.body ||
          typeof result.replayed !== "boolean"
        ) {
          throw new Error(
            "The saved comment response is incomplete. Retry the original comment.",
          );
        }
        if (!current("comment", ticket)) return;
        apply(result, "comment", capabilityTicket, crossTicket);
        const unchanged = state.draft === operation.draft;
        publish({
          comments:
            state.summary?.can_comment && state.comments
              ? mergeComments(state.comments, result.comment)
              : null,
          operation: null,
          draft: unchanged ? "" : state.draft,
          commentRecovery: false,
          savedNoticeVersion: state.savedNoticeVersion + 1,
          notice: unchanged
            ? "Your comment is saved."
            : "The original comment is saved. Your changed draft is kept for a separate submission.",
        });
      } catch (error) {
        if (current("comment", ticket)) failure(error, "comment");
      } finally {
        if (current("comment", ticket)) {
          revision++;
          publish({ commentPending: false });
        }
      }
    },
    async toggleLike() {
      if (!live || state.likePending || !state.summary?.can_like) return;
      if (!(token || getToken())) {
        publish({
          likeError: "Refresh interactions before liking.",
          likeRecovery: true,
        });
        return;
      }
      const desired = state.likeIntent ?? !state.summary.liked_by_me;
      const capabilityTicket = ++capabilitySequence;
      const crossTicket = commentDataVersion;
      const ticket = ++likeSequence;
      revision++;
      publish({
        likePending: true,
        likeIntent: desired,
        likeError: "",
        likeRecovery: false,
      });
      try {
        const result = validate(
          await request(likesEndpoint, {
            method: desired ? "PUT" : "DELETE",
            json: { group_id: post.group_id, post_id: post.post_id },
            headers: { "X-CSRF-Token": token || getToken() },
          }),
        );
        if (result.liked_by_me !== desired)
          throw new Error(
            "The like response does not match your request. Refresh and try again.",
          );
        if (!current("like", ticket)) return;
        apply(result, "like", capabilityTicket, crossTicket);
        publish({ likeIntent: null });
      } catch (error) {
        if (current("like", ticket)) failure(error, "like");
      } finally {
        if (current("like", ticket)) {
          revision++;
          publish({ likePending: false });
        }
      }
    },
    async refresh({ background = false } = {}) {
      if (!live || state.likePending || state.commentPending || refreshing)
        return;
      refreshing = true;
      const capabilityTicket = ++capabilitySequence;
      const crossTicket = commentDataVersion;
      const ticket = ++likeSequence;
      revision++;
      if (!background) publish({ likePending: true, likeError: "" });
      try {
        const result = validate(
          await request(
            `${likesEndpoint}?group_id=${post.group_id}&post_id=${post.post_id}`,
          ),
        );
        if (typeof result.csrfToken !== "string")
          throw new Error("The like response is incomplete.");
        if (!current("like", ticket)) return;
        token = result.csrfToken;
        apply(result, "like", capabilityTicket, crossTicket);
        publish({
          likeRecovery: false,
          ...(state.likeIntent === result.liked_by_me
            ? { likeIntent: null }
            : {}),
        });
      } catch (error) {
        if (current("like", ticket)) failure(error, "like");
      } finally {
        refreshing = false;
        if (current("like", ticket)) {
          revision++;
          publish({ likePending: false });
        }
      }
      if (live && state.expanded && state.summary?.can_comment)
        await store.loadComments({ background });
    },
  };
  return store;
}

export const sortPostsNewest = (posts) =>
  [...posts].sort(
    (a, b) =>
      String(b.created_at ?? "").localeCompare(String(a.created_at ?? "")) ||
      b.post_id - a.post_id,
  );

/** Ignore snapshots overtaken by edits/deletes; preserve newly created posts absent from an older GET. */
export function reconcilePostRefresh(current, incoming, changed, deleted) {
  const byId = new Map(current.map((post) => [post.post_id, post]));
  const result = incoming
    .filter((post) => !deleted.has(post.post_id))
    .map((post) =>
      changed.has(post.post_id) && byId.has(post.post_id)
        ? byId.get(post.post_id)
        : post,
    );
  const ids = new Set(result.map((post) => post.post_id));
  for (const post of current)
    if (
      changed.has(post.post_id) &&
      !deleted.has(post.post_id) &&
      !ids.has(post.post_id)
    )
      result.push(post);
  return sortPostsNewest(result);
}
