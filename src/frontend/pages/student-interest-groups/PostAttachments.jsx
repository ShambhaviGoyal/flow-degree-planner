import React, { useEffect, useRef, useState } from "react";
import {
  authorizedAttachmentURL,
  readableFileSize,
  validPostAttachment,
} from "./postAttachments.js";
function Attachment({ attachment }) {
  const [broken, setBroken] = useState(false),
    [error, setError] = useState(""),
    [busy, setBusy] = useState(false);
  const pending = useRef(null),
    active = useRef(true),
    downloads = useRef(new Map());
  useEffect(() => {
    active.current = true;
    return () => {
      active.current = false;
      pending.current?.abort();
      downloads.current.forEach((timer, url) => {
        clearTimeout(timer);
        URL.revokeObjectURL(url);
      });
      downloads.current.clear();
    };
  }, []);
  const url = authorizedAttachmentURL(attachment);
  if (!validPostAttachment(attachment))
    return (
      <li>
        <p role="alert">Attachment unavailable.</p>
      </li>
    );
  async function download(event) {
    event.preventDefault();
    if (pending.current) return;
    const request = new AbortController();
    pending.current = request;
    setBusy(true);
    setError("");
    try {
      const response = await fetch(url, {
        credentials: "same-origin",
        signal: request.signal,
        cache: "no-store",
      });
      if (
        !response.ok ||
        response.headers.get("Content-Type")?.split(";")[0] !==
          "application/pdf"
      )
        throw new Error(
          "This document is unavailable or access has changed. Please reload the group and try again.",
        );
      const blob = await response.blob();
      if (!active.current || request.signal.aborted) return;
      const object = URL.createObjectURL(blob);
      const link = document.createElement("a");
      link.href = object;
      link.download = attachment.filename;
      document.body.append(link);
      link.click();
      link.remove();
      downloads.current.set(
        object,
        setTimeout(() => {
          URL.revokeObjectURL(object);
          downloads.current.delete(object);
        }, 1000),
      );
    } catch (failure) {
      if (active.current && !request.signal.aborted)
        setError(failure.message || "Document unavailable. Please try again.");
    } finally {
      if (active.current && !request.signal.aborted) {
        pending.current = null;
        setBusy(false);
      }
    }
  }
  return (
    <li className="post-attachment">
      {attachment.kind === "image" &&
        (broken ? (
          <div>
            <p role="alert">Image unavailable: {attachment.filename}</p>
            <button
              type="button"
              className="interest-group-secondary"
              onClick={() => setBroken(false)}
            >
              Try image again
            </button>
          </div>
        ) : (
          <a
            href={url}
            target="_blank"
            rel="noopener noreferrer"
            aria-label={`Open image ${attachment.filename}`}
          >
            <img
              src={url}
              alt={attachment.filename}
              width={attachment.width}
              height={attachment.height}
              loading="lazy"
              onError={() => setBroken(true)}
            />
          </a>
        ))}
      {attachment.kind === "document" ? (
        <a
          href={url}
          download={attachment.filename}
          onClick={download}
          aria-disabled={busy}
        >
          {busy ? "Downloading…" : `Download ${attachment.filename}`}
        </a>
      ) : (
        <span>{attachment.filename}</span>
      )}
      <small>{readableFileSize(attachment.size_bytes)}</small>
      {error && <p role="alert">{error}</p>}
    </li>
  );
}
export default function PostAttachments({ attachments = [] }) {
  if (!Array.isArray(attachments) || !attachments.length) return null;
  return (
    <ul className="post-attachments" aria-label="Post attachments" role="list">
      {attachments.map((attachment, index) => (
        <Attachment
          key={`${attachment?.attachment_id ?? index}:${attachment?.url ?? "invalid"}`}
          attachment={attachment}
        />
      ))}
    </ul>
  );
}
