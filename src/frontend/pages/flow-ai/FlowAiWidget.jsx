import React, { useEffect, useRef, useState } from "react";
import FlowAiChat, { useFlowAi } from "./FlowAiChat.jsx";
import "./flow-ai.css";
import { draggedSize, steppedSize } from "./flowAiWidgetSize.js";
import "./flow-ai-widget.css";

export default function FlowAiWidget() {
  const [store, state] = useFlowAi();
  const launcher = useRef(null);
  const panel = useRef(null);
  const drag = useRef(null);
  const wasOpen = useRef(state.open);
  const [covered, setCovered] = useState(false);
  function close() {
    store.setOpen(false);
    launcher.current?.focus();
  }
  const viewport = () => ({
    width: window.innerWidth,
    height: window.innerHeight,
  });
  const currentSize = () => {
    const box = panel.current.getBoundingClientRect();
    return { width: box.width, height: box.height };
  };
  function startResize(event) {
    if (event.button) return;
    event.preventDefault();
    event.currentTarget.setPointerCapture?.(event.pointerId);
    drag.current = { x: event.clientX, y: event.clientY, size: currentSize() };
  }
  function moveResize(event) {
    const start = drag.current;
    if (!start) return;
    store.setSize(
      draggedSize(
        start.size,
        event.clientX - start.x,
        event.clientY - start.y,
        viewport(),
      ),
    );
  }
  function resizeKey(event) {
    const next = steppedSize(
      state.size ?? currentSize(),
      event.key,
      viewport(),
    );
    if (!next) return;
    event.preventDefault();
    store.setSize(next);
  }
  useEffect(() => {
    if (state.open && !wasOpen.current)
      document.getElementById("flow-ai-widget-input")?.focus();
    wasOpen.current = state.open;
  }, [state.open]);
  useEffect(() => {
    const check = () =>
      setCovered(
        Boolean(
          document.querySelector('.app-nav-links.open, [role="menu"]') ||
          [
            ...document.querySelectorAll('[aria-modal="true"], dialog[open]'),
          ].some((el) => el.getClientRects().length),
        ),
      );
    check();
    const observer = new MutationObserver(check);
    observer.observe(document.body, {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ["class", "open", "aria-modal", "hidden"],
    });
    return () => observer.disconnect();
  }, []);
  useEffect(() => {
    if (!state.open || covered) return;
    const escape = (event) => {
      if (
        event.key === "Escape" &&
        !event.defaultPrevented &&
        !event.target.closest?.(
          ".app-navbar, [aria-modal='true'], dialog[open]",
        )
      ) {
        event.preventDefault();
        close();
      }
    };
    window.addEventListener("keydown", escape);
    return () => window.removeEventListener("keydown", escape);
  }, [state.open, covered]);
  return (
    <aside
      className="flow-ai-widget"
      aria-label="Flow AI assistant"
      hidden={covered}
    >
      {state.open && (
        <section
          ref={panel}
          id="flow-ai-widget-panel"
          className={`flow-ai-widget-panel${state.size ? " is-resized" : ""}`}
          style={
            state.size
              ? {
                  "--flow-ai-w": `${state.size.width}px`,
                  "--flow-ai-h": `${state.size.height}px`,
                }
              : undefined
          }
          role="region"
          aria-labelledby="flow-ai-widget-heading"
        >
          <button
            type="button"
            className="flow-ai-resize"
            aria-label="Resize chat window"
            aria-keyshortcuts="ArrowLeft ArrowRight ArrowUp ArrowDown"
            title="Drag to resize. The arrow keys also work. Double-click to reset."
            onPointerDown={startResize}
            onPointerMove={moveResize}
            onPointerUp={() => (drag.current = null)}
            onPointerCancel={() => (drag.current = null)}
            onKeyDown={resizeKey}
            onDoubleClick={() => store.resetSize()}
          />
          <header className="flow-ai-widget-heading">
            <h2 id="flow-ai-widget-heading">Flow AI</h2>
            <button type="button" onClick={close} aria-label="Close Flow AI">
              ✕
            </button>
          </header>
          <FlowAiChat inputId="flow-ai-widget-input" />
        </section>
      )}
      <button
        ref={launcher}
        type="button"
        className="flow-ai-launcher"
        aria-label={state.open ? "Close Flow AI" : "Ask Flow AI"}
        aria-expanded={state.open}
        aria-controls="flow-ai-widget-panel"
        onClick={() => (state.open ? close() : store.setOpen(true))}
      >
        <span className="flow-ai-launcher-text" aria-hidden="true">
          {state.open ? "Close Flow AI" : "Ask Flow AI"}
        </span>
        <span className="flow-ai-launcher-symbol" aria-hidden="true">
          ?
        </span>
      </button>
    </aside>
  );
}
