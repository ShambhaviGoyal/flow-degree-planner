import {
  ValidatedInput,
  ValidatedTextarea,
} from "../../components/ValidatedField.jsx";
import React, { useEffect, useMemo, useRef, useState } from "react";
import StudentHeader from "../../components/StudentHeader.jsx";
import AdvisorHeader from "../../components/AdvisorHeader.jsx";
import MessageBubble, {
  MessageHistory,
  submitOnEnter,
} from "./MessageBubble.jsx";
import MeetingsTabs from "../../components/MeetingsTabs.jsx";
import { requestApi } from "../../lib/api.js";
import {
  createMessagingApi,
  messageLimit,
  messageTime,
  orderedMessages,
  validateMessage,
} from "./messages.js";

function Avatar({ name }) {
  return (
    <span className="advising-avatar" aria-hidden="true">
      {name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part[0])
        .join("")
        .toUpperCase()}
    </span>
  );
}
function Conversation({ thread, api, drafts, attempts }) {
  const [messages, setMessages] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [sendError, setSendError] = useState("");
  const [notice, setNotice] = useState("");
  const [draft, setDraft] = useState(drafts.current[thread.id] || "");
  const [token, setToken] = useState("");
  const [sending, setSending] = useState(false);
  const [savingEdit, setSavingEdit] = useState(false);
  const [retry, setRetry] = useState(0);
  const [denied, setDenied] = useState(false);
  const [historyId, setHistoryId] = useState(null);
  const busy = useRef(false);
  const reading = useRef(false);
  const revision = useRef(0);
  const pending = useRef(attempts.current[thread.id] || null);
  const mounted = useRef(true);
  const log = useRef(null);
  const composer = useRef(null);
  const nearBottom = useRef(true);
  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
    };
  }, []);
  useEffect(() => {
    let active = true;
    const controller = new AbortController();
    async function load() {
      if (reading.current || busy.current) return;
      reading.current = true;
      const version = revision.current;
      try {
        const data = await api.messages(thread.id, controller.signal);
        if (!active || version !== revision.current) return;
        if (!Array.isArray(data.messages) || !data.csrfToken)
          throw new Error("Messaging is unavailable. Please try again.");
        setMessages(orderedMessages(data.messages));
        setToken(data.csrfToken);
        setError("");
      } catch (failure) {
        if (
          !active ||
          version !== revision.current ||
          failure.name === "AbortError"
        )
          return;
        setError(failure.message);
        if ([401, 403, 404].includes(failure.status)) {
          setMessages([]);
          setToken("");
          setDenied(true);
        }
      } finally {
        reading.current = false;
        if (active) setLoading(false);
      }
    }
    load();
    // Serial refreshes avoid older responses overwriting newer history.
    const interval = setInterval(() => {
      if (!busy.current && !document.hidden) {
        active && load();
      }
    }, 15000);
    return () => {
      active = false;
      controller.abort();
      clearInterval(interval);
    };
  }, [api, thread.id, retry]);
  useEffect(() => {
    if (nearBottom.current && log.current)
      log.current.scrollTop = log.current.scrollHeight;
  }, [messages]);
  async function send(event) {
    event.preventDefault();
    if (busy.current || loading || !token || denied) return;
    const validation = validateMessage(draft);
    if (validation) {
      setSendError(validation);
      return;
    }
    const body = draft.trim();
    if (!pending.current || pending.current.body !== body)
      pending.current = { body, key: crypto.randomUUID() };
    attempts.current[thread.id] = pending.current;
    revision.current += 1;
    busy.current = true;
    setSending(true);
    setSendError("");
    setNotice("");
    try {
      const data = await api.send(thread.id, body, token, pending.current.key);
      if (!mounted.current) return;
      if (!data.message?.id || data.message.body !== body)
        throw new Error(
          "The server did not confirm your message. Retry to check delivery.",
        );
      nearBottom.current = true;
      setMessages((current) => orderedMessages([...current, data.message]));
      setDraft("");
      delete drafts.current[thread.id];
      delete attempts.current[thread.id];
      pending.current = null;
      setNotice("Message sent.");
      composer.current?.focus();
    } catch (failure) {
      if (!mounted.current) return;
      setSendError(failure.message);
      if ([401, 403, 404].includes(failure.status)) {
        setMessages([]);
        setToken("");
        setDenied(true);
      }
    } finally {
      busy.current = false;
      if (mounted.current) setSending(false);
    }
  }
  async function editMessage(message, body, requestKey) {
    if (busy.current || denied || !token || message.mine !== true)
      throw new Error("This message cannot be edited right now.");
    busy.current = true;
    revision.current += 1;
    setSavingEdit(true);
    setNotice("");
    try {
      const data = await api.edit(
        thread.id,
        message.id,
        body,
        token,
        requestKey,
      );
      if (!mounted.current) return;
      if (
        String(data.message?.id) !== String(message.id) ||
        data.message.body !== body ||
        !data.message.edited_at ||
        !Array.isArray(data.message.versions) ||
        data.message.versions.length < 2 ||
        data.message.versions.at(-1).body !== body
      )
        throw new Error(
          "The server did not confirm your edit and its history. Try again to check the update.",
        );
      setMessages((current) => orderedMessages([...current, data.message]));
      setNotice("Message updated.");
    } catch (failure) {
      if (mounted.current && [401, 403, 404].includes(failure.status)) {
        setMessages([]);
        setToken("");
        setDenied(true);
        setError(failure.message);
      }
      throw failure;
    } finally {
      busy.current = false;
      if (mounted.current) setSavingEdit(false);
    }
  }
  const historyMessage =
    !denied &&
    messages.find((message) => String(message.id) === String(historyId));
  return (
    <section
      className="advising-conversation"
      aria-labelledby="conversation-title"
    >
      <header className="advising-conversation-header">
        <Avatar name={thread.participant.name} />
        <div>
          <h2 id="conversation-title">{thread.participant.name}</h2>
          <p>
            {thread.participant.role === "advisor"
              ? "Your assigned advisor"
              : "Your assigned student"}
          </p>
        </div>
        <span className="advising-private">Advising thread</span>
      </header>
      {error && (
        <div className="advising-error" role="alert">
          {error}{" "}
          {!denied && (
            <button
              type="button"
              onClick={() => setRetry((value) => value + 1)}
            >
              Try again
            </button>
          )}
        </div>
      )}
      <div
        className="advising-history"
        role="log"
        aria-label={`Messages with ${thread.participant.name}`}
        aria-live="polite"
        aria-relevant="additions"
        aria-busy={loading}
        tabIndex={0}
        ref={log}
        onScroll={() => {
          const el = log.current;
          nearBottom.current =
            el.scrollHeight - el.scrollTop - el.clientHeight < 80;
        }}
      >
        {loading ? (
          <p role="status">Loading messages…</p>
        ) : denied ? (
          <div className="advising-empty">
            <h3>This conversation is unavailable</h3>
            <p>
              Your advising assignment may have changed. Reload to see your
              current conversations.
            </p>
          </div>
        ) : !messages.length && !error ? (
          <div className="advising-empty">
            <span aria-hidden="true" className="advising-empty-icon">
              ↗
            </span>
            <h3>Start the conversation</h3>
            <p>
              Ask about your course plan, prepare for a meeting, or follow up on
              next steps.
            </p>
            <p>Messages here are shared with {thread.participant.name}.</p>
          </div>
        ) : (
          messages.map((message) => (
            <MessageBubble
              key={message.id}
              message={message}
              disabled={loading || sending || savingEdit || denied || !token}
              onSave={editMessage}
              onHistory={setHistoryId}
            />
          ))
        )}
      </div>
      <form className="advising-composer" onSubmit={send}>
        <label htmlFor="advising-message">
          Message {thread.participant.name}
        </label>
        <ValidatedTextarea
          id="advising-message"
          ref={composer}
          value={draft}
          onChange={(event) => {
            setDraft(event.target.value);
            drafts.current[thread.id] = event.target.value;
            setSendError("");
            setNotice("");
          }}
          onKeyDown={submitOnEnter}
          rows={3}
          disabled={loading || sending || savingEdit || denied || !token}
          placeholder="Write your message…"
          aria-describedby="advising-composer-help advising-send-error"
        />
        <div className="advising-composer-footer">
          <small id="advising-composer-help">
            {Array.from(draft.trim()).length.toLocaleString()} /{" "}
            {messageLimit.toLocaleString()} characters · Enter to send ·
            Shift+Enter for a new line
          </small>
          <button
            type="submit"
            disabled={
              loading ||
              sending ||
              savingEdit ||
              denied ||
              !token ||
              Boolean(validateMessage(draft))
            }
          >
            {sending ? "Sending…" : "Send message"}
          </button>
        </div>
        <p id="advising-send-error" role={sendError ? "alert" : undefined}>
          {sendError}
        </p>
        <span role="status">{notice}</span>
      </form>
      {historyMessage && (
        <MessageHistory
          key={historyMessage.id}
          message={historyMessage}
          onClose={() => setHistoryId(null)}
        />
      )}
    </section>
  );
}
export default function AdvisingMessages({ role, api: suppliedApi }) {
  const api = useMemo(
    () => suppliedApi || createMessagingApi(requestApi),
    [suppliedApi],
  );
  const [threads, setThreads] = useState([]);
  const [selected, setSelected] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [retry, setRetry] = useState(0);
  const [search, setSearch] = useState("");
  const drafts = useRef({});
  const attempts = useRef({});
  useEffect(() => {
    const controller = new AbortController();
    setLoading(true);
    setError("");
    api
      .threads(controller.signal)
      .then((data) => {
        if (controller.signal.aborted) return;
        if (!Array.isArray(data.threads))
          throw new Error("Unable to load conversations.");
        setThreads(data.threads);
        setSelected((current) =>
          data.threads.some((thread) => String(thread.id) === current)
            ? current
            : data.threads[0]
              ? String(data.threads[0].id)
              : null,
        );
      })
      .catch((failure) => {
        if (!controller.signal.aborted) {
          setThreads([]);
          setSelected(null);
          setError(failure.message);
        }
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [api, retry]);
  const thread = threads.find((item) => String(item.id) === selected);
  const visible = threads.filter((item) =>
    `${item.participant.name} ${item.participant.email || ""}`
      .toLowerCase()
      .includes(search.toLowerCase()),
  );
  return (
    <>
      {role === "student" ? (
        <StudentHeader active="meetings" />
      ) : (
        <AdvisorHeader active="#/advisor-profile" />
      )}
      <main id="main-content" tabIndex={-1} className="advising-page">
        <div className="advising-page-heading">
          <div>
            <p className="advising-eyebrow">YOUR ADVISING SPACE</p>
            <h1>Meetings</h1>
            <p>Keep the conversation going between appointments.</p>
          </div>
        </div>
        <MeetingsTabs role={role} current="messages" />
        {loading ? (
          <p role="status">Loading conversations…</p>
        ) : error ? (
          <div className="advising-error" role="alert">
            {error}{" "}
            <button onClick={() => setRetry((value) => value + 1)}>
              Try again
            </button>
          </div>
        ) : !threads.length ? (
          <section className="advising-no-assignment">
            <h2>
              {role === "student"
                ? "No assigned advisor yet"
                : "No assigned students yet"}
            </h2>
            <p>
              {role === "student"
                ? "Messaging becomes available once an advisor accepts your advising request."
                : "Conversations appear here when you accept students for advising."}
            </p>
            <a
              href={
                role === "student"
                  ? "#/student-appointments"
                  : "#/advisor-dashboard"
              }
            >
              {role === "student" ? "Find an advisor" : "Open Student Advising"}
            </a>
          </section>
        ) : (
          <div className="advising-workspace">
            <aside
              className="advising-sidebar"
              aria-label="Advising conversations"
            >
              <h2>
                {role === "student" ? "Your advisor" : "Your students"}{" "}
                <span>{threads.length}</span>
              </h2>
              {role === "advisor" && (
                <>
                  <label htmlFor="advising-search">Search students</label>
                  <ValidatedInput
                    id="advising-search"
                    type="search"
                    value={search}
                    onChange={(event) => setSearch(event.target.value)}
                    placeholder="Search by name or email"
                  />
                </>
              )}
              <div className="advising-thread-list">
                {visible.map((item) => (
                  <button
                    key={item.id}
                    className="advising-thread"
                    aria-pressed={selected === String(item.id)}
                    onClick={() => {
                      if (selected !== String(item.id)) {
                        setSelected(String(item.id));
                      }
                    }}
                  >
                    <Avatar name={item.participant.name} />
                    <span>
                      <strong>{item.participant.name}</strong>
                      <small>
                        {item.participant.email ||
                          (role === "student" ? "Academic advisor" : "Student")}
                      </small>
                    </span>
                    <span aria-hidden="true">›</span>
                  </button>
                ))}
                {!visible.length && <p>No students match your search.</p>}
              </div>
            </aside>
            {thread && (
              <Conversation
                key={thread.id}
                thread={thread}
                api={api}
                drafts={drafts}
                attempts={attempts}
              />
            )}
          </div>
        )}
      </main>
    </>
  );
}
