import { ValidatedInput } from "../../components/ValidatedField.jsx";
import React, {
  createContext,
  useContext,
  useEffect,
  useRef,
  useSyncExternalStore,
} from "react";
import { flowAiHistory } from "./flowAiChat.js";
export const FlowAiContext = createContext(null);
export const suggestedQuestions = [
  "What should I take next semester?",
  "What do I need to do this week?",
  "Which courses am I missing for my degree?",
  "Which electives fit my career goals?",
];
export function useFlowAi() {
  const store = useContext(FlowAiContext);
  const state = useSyncExternalStore(
    store.subscribe,
    store.getSnapshot,
    store.getSnapshot,
  );
  return [store, state];
}
export default function FlowAiChat({ inputId = "flow-ai-input" }) {
  const [store, state] = useFlowAi();
  const end = useRef(null);
  // Shown until the first answer, so a first question that failed can be retried with one click.
  const suggestions =
    !state.waiting && flowAiHistory(state.messages).length === 0;
  useEffect(() => {
    end.current?.scrollIntoView?.({ block: "nearest" });
  }, [state.messages, state.waiting]);
  return (
    <section className="flow-ai-chat" aria-label="Chat with Flow AI">
      <div
        className="flow-ai-messages"
        role="log"
        aria-live="polite"
        aria-label="Conversation"
      >
        {state.messages.map((message) => (
          <div
            key={message.id}
            className={`flow-ai-message is-${message.role}`}
            role={message.role === "error" ? "alert" : undefined}
          >
            <span className="flow-ai-sender">
              {message.role === "user" ? "You" : "Flow AI"}
            </span>
            <p>{message.text}</p>
          </div>
        ))}
        {state.waiting && (
          <p className="flow-ai-typing" role="status">
            Thinking…
          </p>
        )}
        <div ref={end} />
      </div>
      {suggestions && (
        <div
          className="flow-ai-suggestions"
          role="group"
          aria-label="Suggested questions"
        >
          {suggestedQuestions.map((question) => (
            <button
              key={question}
              type="button"
              onClick={() => store.send(question)}
            >
              {question}
            </button>
          ))}
        </div>
      )}
      <form
        className="flow-ai-form"
        onSubmit={(event) => {
          event.preventDefault();
          store.send();
        }}
      >
        <label className="flow-ai-label" htmlFor={inputId}>
          Ask Flow AI a question
        </label>
        <ValidatedInput
          id={inputId}
          value={state.draft}
          maxLength={500}
          autoComplete="off"
          placeholder="Ask about courses or planning…"
          onChange={(event) => store.setDraft(event.target.value)}
          aria-describedby={state.validation ? `${inputId}-error` : undefined}
        />
        <button type="submit" disabled={state.waiting || !state.draft.trim()}>
          Send
        </button>
      </form>
      {state.validation && (
        <p id={`${inputId}-error`} role="alert">
          {state.validation}
        </p>
      )}
      <div className="flow-ai-footer">
        <p className="flow-ai-disclaimer">
          Flow AI can make mistakes. Confirm requirements with your advisor.
        </p>
        {state.messages.length > 1 && (
          <button
            type="button"
            className="flow-ai-new-chat"
            onClick={() => store.reset()}
          >
            New chat
          </button>
        )}
      </div>
    </section>
  );
}
