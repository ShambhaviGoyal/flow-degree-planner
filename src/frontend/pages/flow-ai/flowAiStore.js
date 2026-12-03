import {
  createFlowAiClient,
  flowAiHistory,
  friendlyFlowAiError,
} from "./flowAiChat.js";

const welcome = {
  id: 0,
  role: "assistant",
  text: "Hi! I'm Flow AI. Ask me about your courses and degree plan.",
};
export function createFlowAiStore(request) {
  let identity = null,
    generation = 0,
    controller = null,
    client = null,
    nextId = 1;
  let state = {
    messages: [welcome],
    draft: "",
    waiting: false,
    open: false,
    validation: "",
    size: null,
  };
  const listeners = new Set();
  const update = (patch) => {
    state = { ...state, ...patch };
    listeners.forEach((fn) => fn());
  };
  function clear() {
    generation++;
    controller?.abort();
    controller = null;
    identity = null;
    client = null;
    nextId = 1;
    update({
      messages: [welcome],
      draft: "",
      waiting: false,
      open: false,
      validation: "",
      size: null,
    });
  }
  return {
    subscribe(fn) {
      listeners.add(fn);
      return () => listeners.delete(fn);
    },
    getSnapshot: () => state,
    clear,
    setIdentity(value) {
      if (value === identity) return;
      clear();
      identity = value;
      if (identity) client = createFlowAiClient(request);
    },
    // New chat: forget the conversation but keep the account and the panel state.
    reset() {
      generation++;
      controller?.abort();
      controller = null;
      nextId = 1;
      update({
        messages: [welcome],
        draft: "",
        waiting: false,
        validation: "",
      });
    },
    setOpen: (open) => update({ open }),
    // Widget size in pixels, or null for the default. Kept in memory only, so it
    // survives closing the panel and New chat, and is cleared with the account.
    setSize: (size) => update({ size }),
    resetSize: () => update({ size: null }),
    setDraft: (draft) => update({ draft, validation: "" }),
    async send(text = state.draft) {
      if (!identity || state.waiting) return;
      const question = text.trim();
      if (!question || [...question].length > 500) {
        update({
          validation: !question
            ? "Type a question for Flow AI."
            : "Questions must be 500 characters or fewer.",
        });
        return;
      }
      const history = flowAiHistory(state.messages);
      const version = generation;
      controller = new AbortController();
      const signal = controller.signal;
      const sentClient = client;
      update({
        messages: [
          ...state.messages,
          { id: nextId++, role: "user", text: question },
        ],
        draft: "",
        waiting: true,
        validation: "",
      });
      try {
        const answer = await sentClient.ask(question, signal, history);
        if (version === generation && !signal.aborted)
          update({
            messages: [
              ...state.messages,
              { id: nextId++, role: "assistant", text: answer },
            ],
          });
      } catch (error) {
        if (version === generation && !signal.aborted)
          update({
            messages: [
              ...state.messages,
              { id: nextId++, role: "error", text: friendlyFlowAiError(error) },
            ],
          });
      } finally {
        if (version === generation) {
          controller = null;
          update({ waiting: false });
        }
      }
    },
  };
}
