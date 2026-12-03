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
  default: InterestGroupPost,
  initialPostAction,
  postActionReducer,
  submitPostAction,
} = await vite.ssrLoadModule(
  "/pages/student-interest-groups/InterestGroupPost.jsx",
);
const { validateInterestGroupPostBody: validate } = await vite.ssrLoadModule(
  "/pages/student-interest-groups/StudentInterestGroup.jsx",
);
const post = {
  post_id: 7,
  group_id: 42,
  body: "Saved",
  author_name: "Alice",
  author_student_id: 101,
  can_manage: true,
  can_comment: true,
  can_like: true,
  comment_count: 0,
  like_count: 0,
  liked_by_me: false,
  created_at: "2026-11-09 12:00:00",
};
const other = { ...post, post_id: 8, body: "Other" };

function harness(mode = "edit", target = post) {
  let state = postActionReducer(initialPostAction, {
    type: mode,
    body: target.body,
  });
  let posts = [target, other];
  const lock = { current: false };
  const dispatch = (action) => {
    state = postActionReducer(state, action);
  };
  return {
    get state() {
      return state;
    },
    get posts() {
      return posts;
    },
    dispatch,
    submit: () =>
      submitPostAction({
        post: target,
        body: state.draft,
        deleting: mode === "delete",
        csrfToken: "token",
        validate,
        lock,
        dispatch,
        onSaved: (saved) => {
          posts = posts.map((item) =>
            item.post_id === saved.post_id ? saved : item,
          );
        },
        onDeleted: (deleted) => {
          posts = posts.filter((item) => item.post_id !== deleted.post_id);
        },
      }),
  };
}
async function mockFetch(fn, run) {
  const previous = globalThis.fetch;
  globalThis.fetch = fn;
  try {
    await run();
  } finally {
    globalThis.fetch = previous;
  }
}
const response = (data, status = 200) =>
  new Response(JSON.stringify(data), {
    status,
    headers: { "Content-Type": "application/json" },
  });

test("only explicit can_manage=true displays controls, regardless of name, ID or admin metadata", () => {
  for (const permission of [false, undefined, null, 1, "true", true]) {
    const markup = renderToStaticMarkup(
      React.createElement(InterestGroupPost, {
        post: { ...post, can_manage: permission, is_admin: true },
        formatDate: (date) => date,
        validate,
      }),
    );
    assert.equal(
      markup.includes('aria-label="Edit post by Alice"'),
      permission === true,
    );
    assert.equal(
      markup.includes('aria-label="Delete post by Alice"'),
      permission === true,
    );
    assert.match(markup, /Saved/);
  }
});

test("edit starts with saved body; cancel discards draft and deletion without a request", async () => {
  await mockFetch(
    () => {
      assert.fail("Cancel must not send a request");
    },
    async () => {
      const edit = harness();
      assert.equal(edit.state.draft, "Saved");
      edit.dispatch({ type: "draft", body: "Unsaved" });
      assert.equal(edit.posts[0].body, "Saved");
      edit.dispatch({ type: "cancel" });
      assert.equal(edit.state.mode, "view");
      assert.equal(edit.state.draft, "");
      assert.equal(edit.posts[0].body, "Saved");
      const deletion = harness("delete");
      deletion.dispatch({ type: "cancel" });
      assert.equal(deletion.state.mode, "view");
      assert.deepEqual(deletion.posts, [post, other]);
    },
  );
});

test("PATCH sends trimmed exact contract, uses returned post and preserves ordering", async () => {
  const saved = { ...post, body: "Server saved", author_name: "Updated name" };
  await mockFetch(
    async (url, options) => {
      assert.match(
        String(url),
        /backend\/controllers\/interest-groups\/posts.php$/,
      );
      assert.equal(options.method, "PATCH");
      assert.deepEqual(JSON.parse(options.body), {
        group_id: 42,
        post_id: 7,
        body: "Draft",
      });
      assert.equal(options.headers["X-CSRF-Token"], "token");
      assert.equal(options.headers["Content-Type"], "application/json");
      assert.equal(options.credentials, "same-origin");
      return response({ success: true, post: saved });
    },
    async () => {
      const edit = harness();
      edit.dispatch({ type: "draft", body: "  Draft  " });
      await edit.submit();
      assert.deepEqual(edit.posts, [saved, other]);
      assert.equal(edit.state.mode, "view");
    },
  );
});

test("blank, whitespace and overlong drafts fail before fetching; unchanged valid text succeeds", async () => {
  let calls = 0;
  await mockFetch(
    async () => {
      calls++;
      return response({ success: true, post });
    },
    async () => {
      for (const body of ["", " \n\t", "x".repeat(2001)]) {
        const edit = harness();
        edit.dispatch({ type: "draft", body });
        await edit.submit();
        assert.ok(edit.state.error);
        assert.equal(edit.state.draft, body);
        assert.equal(edit.posts[0].body, "Saved");
      }
      assert.equal(calls, 0);
      await harness().submit();
      assert.equal(calls, 1);
    },
  );
});

test("DELETE sends exact contract and removes only the acknowledged target", async () => {
  await mockFetch(
    async (_url, options) => {
      assert.equal(options.method, "DELETE");
      assert.deepEqual(JSON.parse(options.body), { group_id: 42, post_id: 7 });
      assert.equal(options.headers["X-CSRF-Token"], "token");
      assert.equal(options.credentials, "same-origin");
      return response({ success: true, group_id: 42, post_id: 7 });
    },
    async () => {
      const deletion = harness("delete");
      assert.deepEqual(deletion.posts, [post, other]);
      await deletion.submit();
      assert.deepEqual(deletion.posts, [other]);
    },
  );
});

test("pending actions block duplicate requests and cancellation, then allow retry after failure", async () => {
  for (const mode of ["edit", "delete"]) {
    let complete,
      calls = 0;
    await mockFetch(
      () => {
        calls++;
        return new Promise((resolve) => {
          complete = resolve;
        });
      },
      async () => {
        const action = harness(mode);
        const pending = action.submit();
        assert.equal(action.state.pending, true);
        action.dispatch({ type: "cancel" });
        assert.equal(action.state.mode, mode);
        await action.submit();
        assert.equal(calls, 1);
        assert.deepEqual(action.posts, [post, other]);
        complete(response({ success: false, message: "Try again" }, 500));
        await pending;
        assert.equal(action.state.pending, false);
        assert.equal(action.state.error, "Try again");
        assert.equal(action.state.mode, mode);
        const retry = action.submit();
        assert.equal(calls, 2);
        complete(
          response(
            mode === "edit"
              ? { success: true, post }
              : { success: true, group_id: 42, post_id: 7 },
          ),
        );
        await retry;
        assert.equal(action.state.mode, "view");
      },
    );
  }
});

test("permission/missing-post failures retain drafts or posts and offer refresh", async () => {
  for (const mode of ["edit", "delete"])
    for (const status of [401, 403, 404]) {
      await mockFetch(
        async () =>
          response(
            { success: false, message: "Refresh current state" },
            status,
          ),
        async () => {
          const action = harness(mode);
          if (mode === "edit")
            action.dispatch({ type: "draft", body: "Keep this draft" });
          await action.submit();
          assert.equal(action.state.refresh, true);
          assert.equal(action.state.error, "Refresh current state");
          if (mode === "edit")
            assert.equal(action.state.draft, "Keep this draft");
          assert.deepEqual(action.posts, [post, other]);
        },
      );
    }
});

test("network errors and malformed or mismatched successes preserve local content", async () => {
  for (const mode of ["edit", "delete"]) {
    for (const result of [
      null,
      { success: true },
      {
        success: true,
        group_id: 99,
        post_id: 7,
        post: { ...post, group_id: 99 },
      },
      {
        success: true,
        group_id: 42,
        post_id: 99,
        post: { ...post, post_id: 99 },
      },
    ]) {
      await mockFetch(
        async () => {
          if (result === null) throw new Error("Offline");
          return response(result);
        },
        async () => {
          const action = harness(mode);
          await action.submit();
          assert.ok(action.state.error);
          assert.equal(action.state.mode, mode);
          assert.deepEqual(action.posts, [post, other]);
          if (mode === "edit") assert.equal(action.state.draft, post.body);
        },
      );
    }
  }
});

test("lost permission or missing CSRF never sends a mutation", async () => {
  await mockFetch(
    () => assert.fail("No authorized request should be sent"),
    async () => {
      for (const can_manage of [false, undefined, "true"]) {
        await harness("edit", { ...post, can_manage }).submit();
        await harness("delete", { ...post, can_manage }).submit();
      }
      let state = { ...initialPostAction, mode: "edit", draft: "Keep me" };
      await submitPostAction({
        post,
        body: state.draft,
        deleting: false,
        csrfToken: "",
        validate,
        lock: { current: false },
        dispatch: (action) => {
          state = postActionReducer(state, action);
        },
        onSaved: () => assert.fail("Missing token must not save"),
      });
      assert.equal(state.draft, "Keep me");
      assert.equal(state.refresh, true);
      assert.ok(state.error);
    },
  );
});

test("PATCH rejects a response that changes the immutable author or creation time", async () => {
  for (const saved of [
    { ...post, author_student_id: 102 },
    { ...post, created_at: "Changed" },
  ]) {
    await mockFetch(
      async () => response({ success: true, post: saved }),
      async () => {
        const edit = harness();
        await edit.submit();
        assert.ok(edit.state.error);
        assert.equal(edit.state.mode, "edit");
        assert.deepEqual(edit.posts, [post, other]);
      },
    );
  }
});
