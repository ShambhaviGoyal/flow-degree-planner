import test, { after } from "node:test";
import assert from "node:assert/strict";
import React from "react";
import { renderToStaticMarkup } from "react-dom/server";
import { createServer } from "vite";
globalThis.window = {
  location: { href: "http://localhost:5173/" },
  dispatchEvent: () => true,
};
const vite = await createServer({
  server: { middlewareMode: true, hmr: false },
  appType: "custom",
});
after(() => vite.close());
const {
  createPostInteractions,
  validateCommentBody,
  validInteractionSummary,
  reconcilePostRefresh,
} = await vite.ssrLoadModule(
  "/pages/student-interest-groups/postInteractions.js",
);
const { default: PostInteractions } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/PostInteractions.jsx",
);
const post = {
  group_id: 42,
  post_id: 7,
  author_name: "Alice",
  author_student_id: 101,
  body: "Post",
  created_at: "2026-11-09 12:00:00",
  can_manage: false,
  comment_count: 0,
  like_count: 0,
  liked_by_me: false,
  can_comment: true,
  can_like: true,
};
const comment = {
  comment_id: 12,
  post_id: 7,
  author_student_id: 102,
  author_name: "Bob",
  body: "Hello",
  created_at: "2026-11-09 12:01:00",
};
const summary = (extra = {}) => ({
  success: true,
  group_id: 42,
  post_id: 7,
  comment_count: 0,
  like_count: 0,
  liked_by_me: false,
  can_comment: true,
  can_like: true,
  ...extra,
});
const read = (comments = []) =>
  summary({
    comments,
    comment_count: comments.length,
    csrfToken: "read-token",
  });
const saved = (extra = {}) =>
  summary({ comment, comment_count: 1, replayed: false, ...extra });
const deferred = () => {
  let resolve, reject;
  const promise = new Promise((yes, no) => {
    resolve = yes;
    reject = no;
  });
  return { promise, resolve, reject };
};
const render = (store, target = post) =>
  renderToStaticMarkup(
    React.createElement(PostInteractions, {
      post: target,
      store,
      formatDate: (d) => d,
    }),
  );

test("membership capabilities are independent from post management and nonmembers never fetch or expose comment bodies", async () => {
  for (const can_manage of [true, false]) {
    const store = createPostInteractions(
      { ...post, can_manage },
      () => "token",
      async () => read(),
    );
    assert.match(render(store), /Show comments/);
    assert.match(render(store), /aria-pressed="false"/);
  }
  let calls = 0;
  const store = createPostInteractions(
    { ...post, can_manage: true, can_comment: false, can_like: false },
    () => "token",
    async () => {
      calls++;
      return read([comment]);
    },
  );
  await store.toggleComments();
  await store.submitComment();
  await store.toggleLike();
  assert.equal(calls, 0);
  assert.doesNotMatch(
    render(store),
    /Show comments|<textarea|Bob|Hello|aria-pressed/,
  );
  assert.match(render(store), /0 likes/);
});

test("validation uses Unicode code points, PHP whitespace semantics, and exact boundaries", () => {
  for (const text of ["", " \n\t", "\u0085\u00a0", "😀".repeat(2001), "\uD800"])
    assert.ok(validateCommentBody(text).error);
  for (const length of [1999, 2000])
    assert.equal(
      validateCommentBody("  " + "😀".repeat(length) + "  ").error,
      "",
    );
  assert.equal(validateCommentBody("\u0085Hello\u00a0").body, "Hello");
  assert.equal(validateCommentBody("\uFEFF").body, "\uFEFF");
});

test("only validated nonnegative counts and boolean capabilities render as server summaries", () => {
  for (const patch of [
    { like_count: -1 },
    { comment_count: "1" },
    { liked_by_me: 1 },
    { can_like: "true" },
    { can_comment: null },
  ])
    assert.equal(
      Boolean(validInteractionSummary({ ...post, ...patch })),
      false,
    );
  const store = createPostInteractions({ ...post, like_count: NaN });
  assert.match(render(store), /Interaction information is unavailable/);
});

test("comment load preserves server order; empty, loading, error, accessible feedback and retry states", async () => {
  const pending = deferred();
  let call = 0;
  const store = createPostInteractions(
    post,
    () => "token",
    async () => {
      call++;
      if (call === 1) return pending.promise;
      if (call === 2) throw new Error("Offline");
      return read([comment, { ...comment, comment_id: 13, body: "Second" }]);
    },
  );
  const loading = store.toggleComments();
  assert.match(render(store), /Loading comments/);
  pending.resolve(read());
  await loading;
  assert.match(render(store), /No comments yet/);
  store.setDraft("Keep draft");
  await store.loadComments();
  assert.match(render(store), /role="alert"/);
  assert.match(render(store), /Offline/);
  assert.equal(store.getSnapshot().draft, "Keep draft");
  await store.loadComments();
  assert.deepEqual(
    store.getSnapshot().comments.map((c) => c.comment_id),
    [12, 13],
  );
  const html = render(store);
  assert.ok(html.indexOf("Hello") < html.indexOf("Second"));
  assert.match(html, /Bob/);
  assert.match(html, /datetime=/i);
  assert.match(html, /for="comment-draft-7"/);
});

test("comment submit sends exact key/body/CSRF contract, clears only on validated success and deduplicates replay", async () => {
  const calls = [];
  let submitted = false;
  const store = createPostInteractions(
    post,
    () => "initial-token",
    async (path, options) => {
      calls.push({ path, options });
      if (!options) return read(submitted ? [comment] : []);
      submitted = true;
      return saved();
    },
    () => "Key_ABC-1",
  );
  await store.toggleComments();
  store.setDraft("  Hello  ");
  await store.submitComment();
  assert.equal(calls[1].path, "controllers/interest-groups/post-comments.php");
  assert.equal(calls[1].options.method, "POST");
  assert.deepEqual(calls[1].options.json, {
    group_id: 42,
    post_id: 7,
    body: "Hello",
    request_key: "Key_ABC-1",
  });
  assert.equal(calls[1].options.headers["X-CSRF-Token"], "read-token");
  assert.equal(store.getSnapshot().draft, "");
  assert.equal(store.getSnapshot().summary.comment_count, 1);
  // Replay identity already present in a fetched list must not append a duplicate.
  store.setDraft("Hello");
  await store.submitComment();
  assert.equal(store.getSnapshot().comments.length, 1);
});

test("invalid drafts send no POST and retain text", async () => {
  let posts = 0;
  const store = createPostInteractions(
    post,
    () => "token",
    async (_p, o) => {
      if (o) posts++;
      return read();
    },
  );
  await store.toggleComments();
  for (const draft of ["", " \n\t", "😀".repeat(2001)]) {
    store.setDraft(draft);
    await store.submitComment();
    assert.equal(store.getSnapshot().draft, draft);
    assert.ok(store.getSnapshot().commentError);
  }
  assert.equal(posts, 0);
});

test("lost response retry preserves original key/body even with a changed draft; only explicit new intent gets a new key", async () => {
  const writes = [];
  let keys = 0;
  const store = createPostInteractions(
    post,
    () => "token",
    async (_p, o) => {
      if (!o) return read();
      writes.push(o.json);
      if (writes.length === 1) throw new Error("Lost response");
      return saved({ replayed: true });
    },
    () => "key-" + ++keys,
  );
  await store.toggleComments();
  store.setDraft("Hello");
  await store.submitComment();
  assert.equal(store.getSnapshot().draft, "Hello");
  store.setDraft("Different draft");
  await store.submitComment();
  assert.equal(writes.length, 1);
  assert.match(render(store), /Retry original comment/);
  assert.match(render(store), /changed draft is separate/);
  await store.submitComment(true);
  assert.deepEqual(writes[0], writes[1]);
  assert.equal(keys, 1);
  assert.equal(store.getSnapshot().draft, "Different draft");
  assert.equal(store.getSnapshot().comments.length, 1);
  store.setDraft("Hello");
  await store.submitComment();
  assert.equal(writes[2].request_key, "key-2");
});

test("409 conflict requires review or explicit separate intent, never silent new key", async () => {
  let writes = 0;
  const store = createPostInteractions(
    post,
    () => "token",
    async (_p, o) => {
      if (!o) return read([comment]);
      writes++;
      throw Object.assign(new Error("Key conflict"), { status: 409 });
    },
    () => "conflict-key",
  );
  await store.toggleComments();
  store.setDraft("Hello");
  await store.submitComment();
  assert.equal(store.getSnapshot().conflict, true);
  assert.match(render(store), /Prepare a separate comment/);
  store.setDraft("New text");
  await store.submitComment();
  assert.equal(writes, 1);
  await store.loadComments();
  assert.equal(store.getSnapshot().operation.key, "conflict-key");
  store.startSeparateComment();
  assert.equal(store.getSnapshot().operation, null);
  assert.equal(store.getSnapshot().draft, "New text");
  assert.match(
    store.getSnapshot().notice,
    /original comment may already exist/,
  );
});

test("synchronous locks block duplicate comments/likes and serialize opposite like actions without optimistic state", async () => {
  const commentWait = deferred(),
    likeWait = deferred();
  const writes = [];
  const store = createPostInteractions(
    post,
    () => "token",
    async (_p, o) => {
      if (!o) return read();
      writes.push(o.method);
      return o.method === "POST" ? commentWait.promise : likeWait.promise;
    },
  );
  await store.toggleComments();
  store.setDraft("Hello");
  const a = store.submitComment();
  await store.submitComment();
  const b = store.toggleLike();
  await store.toggleLike();
  assert.deepEqual(writes, ["POST", "PUT"]);
  assert.equal(store.getSnapshot().summary.liked_by_me, false);
  assert.equal(store.getSnapshot().commentPending, true);
  assert.equal(store.getSnapshot().likePending, true);
  likeWait.resolve(summary({ like_count: 5, liked_by_me: true }));
  await b;
  commentWait.resolve(saved({ like_count: 0, liked_by_me: false }));
  await a;
  assert.equal(store.getSnapshot().summary.like_count, 5);
  assert.equal(store.getSnapshot().summary.liked_by_me, true);
  assert.equal(store.getSnapshot().summary.comment_count, 1);
});

test("like failure retains saved selection and retries the same desired operation; DELETE unlikes", async () => {
  const methods = [];
  let fail = true;
  const store = createPostInteractions(
    post,
    () => "token",
    async (_p, o) => {
      methods.push(o.method);
      if (fail) {
        fail = false;
        throw new Error("Offline");
      }
      return summary({
        like_count: o.method === "PUT" ? 3 : 2,
        liked_by_me: o.method === "PUT",
      });
    },
  );
  await store.toggleLike();
  assert.equal(store.getSnapshot().summary.liked_by_me, false);
  assert.equal(store.getSnapshot().summary.like_count, 0);
  assert.match(render(store), /Retry like/);
  assert.match(render(store), /role="alert"/);
  await store.toggleLike();
  await store.toggleLike();
  assert.deepEqual(methods, ["PUT", "PUT", "DELETE"]);
  assert.equal(store.getSnapshot().summary.like_count, 2);
  assert.equal(store.getSnapshot().summary.liked_by_me, false);
});

test("malformed responses and mismatched resources never clear a draft or falsely save likes", async () => {
  for (const response of [
    saved({ post_id: 99 }),
    saved({ comment: { ...comment, post_id: 99 } }),
    saved({ replayed: undefined }),
    saved({ like_count: "1" }),
  ]) {
    const store = createPostInteractions(
      post,
      () => "token",
      async (_p, o) => (o ? response : read()),
    );
    await store.toggleComments();
    store.setDraft("Hello");
    await store.submitComment();
    assert.equal(store.getSnapshot().draft, "Hello");
    assert.ok(store.getSnapshot().operation);
    assert.equal(store.getSnapshot().comments.length, 0);
  }
  const store = createPostInteractions(
    post,
    () => "token",
    async () => summary({ liked_by_me: false }),
  );
  await store.toggleLike();
  assert.equal(store.getSnapshot().summary.liked_by_me, false);
  assert.ok(store.getSnapshot().likeError);
});

test("permission loss clears private comments, retains drafts and recovery can restore capabilities", async () => {
  let lost = false;
  const store = createPostInteractions(
    post,
    () => "token",
    async (p, o) => {
      if (o)
        throw Object.assign(
          new Error("Join this group before interacting with posts."),
          { status: 403 },
        );
      return p.includes("post-likes")
        ? summary({ csrfToken: "new", can_comment: !lost, can_like: !lost })
        : read([comment]);
    },
  );
  await store.toggleComments();
  store.setDraft("Draft");
  await store.submitComment();
  assert.equal(store.getSnapshot().comments, null);
  assert.equal(store.getSnapshot().draft, "Draft");
  assert.equal(store.getSnapshot().summary.can_comment, false);
  assert.doesNotMatch(render(store), />Bob</);
  await store.refresh();
  assert.equal(store.getSnapshot().summary.can_comment, true);
  assert.equal(store.getSnapshot().comments.length, 1);
  assert.equal(store.getSnapshot().draft, "Draft");
});

test("stale read cannot regrant membership or restore private bodies after a newer permission response", async () => {
  const wait = deferred();
  const store = createPostInteractions(
    post,
    () => "token",
    async (p) =>
      p.includes("post-comments")
        ? wait.promise
        : summary({ can_comment: false, can_like: false, csrfToken: "new" }),
  );
  const load = store.toggleComments();
  await store.refresh();
  wait.resolve(read([comment]));
  await load;
  assert.equal(store.getSnapshot().summary.can_comment, false);
  assert.equal(store.getSnapshot().comments, null);
});

test("parent snapshots cannot overwrite pending/newer interaction state; drafts survive accepted refresh and revoked membership", async () => {
  const wait = deferred();
  const store = createPostInteractions(
    post,
    () => "token",
    async () => wait.promise,
  );
  store.setDraft("Keep");
  const snapshot = store.getRevision();
  const like = store.toggleLike();
  store.acceptPost({ ...post, like_count: 99 }, snapshot);
  assert.equal(store.getSnapshot().summary.like_count, 0);
  wait.resolve(summary({ like_count: 1, liked_by_me: true }));
  await like;
  store.acceptPost(post, snapshot);
  assert.equal(store.getSnapshot().summary.like_count, 1);
  store.acceptPost({ ...post, like_count: 4 }, store.getRevision());
  assert.equal(store.getSnapshot().summary.like_count, 4);
  assert.equal(store.getSnapshot().draft, "Keep");
  store.revokeMembership();
  assert.equal(store.getSnapshot().draft, "Keep");
  assert.equal(store.getSnapshot().summary.can_comment, false);
});

test("disposed/deleted posts ignore late responses and refresh cannot resurrect tombstones or overwrite later edits", async () => {
  const wait = deferred();
  const store = createPostInteractions(
    post,
    () => "token",
    async () => wait.promise,
  );
  const pending = store.toggleLike();
  const before = store.getSnapshot();
  store.dispose();
  wait.resolve(summary({ like_count: 9, liked_by_me: true }));
  await pending;
  assert.equal(store.getSnapshot(), before);
  const edited = { ...post, body: "Newer edit" },
    other = { ...post, post_id: 8 };
  assert.deepEqual(
    reconcilePostRefresh(
      [edited, other],
      [post, other],
      new Set([7]),
      new Set([8]),
    ),
    [edited],
  );
  assert.deepEqual(
    reconcilePostRefresh([edited], [], new Set([7]), new Set()),
    [edited],
  );
});

test("refresh while comments are closed updates authoritative comment count without fetching bodies", async () => {
  const paths = [];
  const store = createPostInteractions(
    post,
    () => "token",
    async (path) => {
      paths.push(path);
      return summary({ comment_count: 9, like_count: 2, csrfToken: "fresh" });
    },
  );
  store.setDraft("Keep");
  await store.refresh();
  assert.equal(store.getSnapshot().summary.comment_count, 9);
  assert.equal(store.getSnapshot().summary.like_count, 2);
  assert.equal(paths.length, 1);
  assert.match(paths[0], /post-likes/);
  assert.equal(store.getSnapshot().comments, null);
  assert.equal(store.getSnapshot().draft, "Keep");
});

test("permission error stays accessible when comment controls and private content disappear", async () => {
  const store = createPostInteractions(
    post,
    () => "token",
    async (_p, o) => {
      if (o)
        throw Object.assign(
          new Error("Join this group before interacting with posts."),
          { status: 403 },
        );
      return read([comment]);
    },
  );
  await store.toggleComments();
  store.setDraft("Private draft");
  await store.submitComment();
  const html = render(store);
  assert.match(html, /role="alert"/);
  assert.match(html, /Your draft is kept/);
  assert.doesNotMatch(html, />Bob</);
  assert.doesNotMatch(html, /<textarea/);
});

test("request-key generation failure is accessible and sends no mutation", async () => {
  let calls = 0;
  const store = createPostInteractions(
    post,
    () => "token",
    async () => {
      calls++;
      return read();
    },
    () => {
      throw new Error("No secure crypto");
    },
  );
  await store.toggleComments();
  store.setDraft("Hello");
  await store.submitComment();
  assert.equal(calls, 1);
  assert.equal(store.getSnapshot().draft, "Hello");
  assert.match(store.getSnapshot().commentError, /Unable to prepare/);
});

test("browser-reload restoration keeps draft and uncertain operation key/body; deletion clears persistence", async () => {
  let retained = null;
  const persistence = {
    read: () => retained,
    write: (value) => {
      retained = structuredClone(value);
    },
    clear: () => {
      retained = null;
    },
  };
  const first = createPostInteractions(
    post,
    () => "token",
    async (_p, o) => {
      if (o) throw new Error("Lost");
      return read();
    },
    () => "persisted-key",
    persistence,
  );
  await first.toggleComments();
  first.setDraft("Hello");
  await first.submitComment();
  first.setDraft("Changed next draft");
  const writes = [];
  const restored = createPostInteractions(
    post,
    () => "token",
    async (_p, o) => {
      if (o) {
        writes.push(o.json);
        return saved({ replayed: true });
      }
      return read([comment]);
    },
    () => assert.fail("Retry must not create a new key"),
    persistence,
  );
  assert.equal(restored.getSnapshot().draft, "Changed next draft");
  await restored.toggleComments();
  await restored.submitComment(true);
  assert.equal(writes[0].request_key, "persisted-key");
  assert.equal(writes[0].body, "Hello");
  assert.equal(restored.getSnapshot().draft, "Changed next draft");
  assert.equal(restored.getSnapshot().comments.length, 1);
  restored.dispose();
  assert.equal(retained, null);
});

const { default: CommentItem } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/CommentItem.jsx",
);
test("comment controls follow ownership and deletion capabilities; replies remain accessible", () => {
  const own = {
    ...comment,
    parent_comment_id: null,
    can_manage: true,
    can_like: false,
    is_deleted: false,
    like_count: 0,
    liked_by_me: false,
  };
  const render = (value, replies = []) =>
    renderToStaticMarkup(
      React.createElement(CommentItem, {
        comment: value,
        replies,
        store: {},
        busy: false,
        formatDate: (v) => v,
      }),
    );
  assert.match(render(own), /Edit comment/);
  assert.match(render(own), /Delete comment/);
  assert.doesNotMatch(
    render({ ...own, can_manage: false, can_like: true }),
    /Edit comment|Delete comment/,
  );
  const html = render(
    {
      ...own,
      is_deleted: true,
      body: "Comment deleted",
      author_name: null,
      author_student_id: null,
      can_manage: false,
      can_like: false,
    },
    [
      {
        ...own,
        comment_id: 13,
        parent_comment_id: 12,
        author_name: "Reply author",
        body: "Preserved reply",
      },
    ],
  );
  assert.match(html, /Comment deleted/);
  assert.match(html, /Preserved reply/);
  assert.match(html, /aria-label="Replies"/);
  assert.doesNotMatch(html, />Bob</);
});
test("comment mutation sends resource/CSRF contract, merges confirmed data and preserves state on failure", async () => {
  const item = {
    ...comment,
    parent_comment_id: null,
    is_deleted: false,
    can_manage: true,
    can_like: false,
    like_count: 0,
    liked_by_me: false,
  };
  const calls = [];
  const store = createPostInteractions(
    post,
    () => "token",
    async (path, options) => {
      calls.push([path, options]);
      if (!options) return read([item]);
      return {
        ...summary({ comment_count: 1 }),
        comment: { ...item, body: options.json.body },
      };
    },
  );
  await store.toggleComments();
  await store.mutateComment(item.comment_id, "edit", { body: "  Revised  " });
  assert.equal(store.getSnapshot().comments[0].body, "Revised");
  assert.equal(calls[1][1].json.comment_id, item.comment_id);
  assert.equal(calls[1][1].headers["X-CSRF-Token"], "read-token");
  await store.mutateComment(item.comment_id, "edit", { body: " " });
  assert.equal(calls.length, 2);
  assert.ok(store.getSnapshot().commentError);
});

test("interaction permission loss notifies the parent page to clear protected post content", async () => {
  let lost = 0;
  const store = createPostInteractions(
    post,
    () => "token",
    async () => {
      throw Object.assign(new Error("Membership required"), { status: 403 });
    },
    undefined,
    undefined,
    () => lost++,
  );
  await store.toggleComments();
  assert.equal(lost, 1);
  assert.equal(store.getSnapshot().comments, null);
  assert.equal(store.getSnapshot().summary.can_comment, false);
});
