import { useEffect, useRef } from "react";

// Schedule after completion: no overlapping reads or hidden-tab polling.
export function startAutoRefresh(
  read,
  {
    interval = 30000,
    page = document,
    events = window,
    schedule = setTimeout,
    cancel = clearTimeout,
  } = {},
) {
  let stopped = false,
    running = false,
    timer;
  const plan = () => {
    cancel(timer);
    if (!stopped && page.visibilityState !== "hidden")
      timer = schedule(run, interval);
  };
  const run = async () => {
    if (stopped || running || page.visibilityState === "hidden") return;
    cancel(timer);
    running = true;
    try {
      await read();
    } catch {
      /* The caller owns visible error/retry state. */
    } finally {
      running = false;
      plan();
    }
  };
  const visibility = () => {
    cancel(timer);
    if (page.visibilityState !== "hidden") run();
  };
  page.addEventListener("visibilitychange", visibility);
  events.addEventListener("focus", run);
  events.addEventListener("online", run);
  plan();
  return () => {
    stopped = true;
    cancel(timer);
    page.removeEventListener("visibilitychange", visibility);
    events.removeEventListener("focus", run);
    events.removeEventListener("online", run);
  };
}

export function useAutoRefresh(read) {
  const latest = useRef(read);
  latest.current = read;
  useEffect(() => startAutoRefresh(() => latest.current()), []);
}
