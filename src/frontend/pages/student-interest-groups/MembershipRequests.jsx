import React, { useEffect, useRef, useState } from "react";
import { requestApi } from "../../lib/api.js";
const endpoint = "controllers/interest-groups/membership-requests.php";
export const supportsRequestDenial = (data) =>
  Array.isArray(data?.actions) && data.actions.includes("deny");
export function canReviewMembershipRequests(group) {
  return (
    group?.visibility === "Private" &&
    group.is_admin === true &&
    group.is_member === true
  );
}
export default function MembershipRequests(props) {
  if (!canReviewMembershipRequests(props.group)) return null;
  return (
    <AuthorizedRequests
      key={`${props.group.group_id}:${props.group.current_student_id}`}
      {...props}
    />
  );
}
function AuthorizedRequests({ group, csrfToken, onApproved, onDenied }) {
  const [requests, setRequests] = useState(null);
  const [error, setError] = useState("");
  const [busy, setBusy] = useState(null);
  const [reload, setReload] = useState(0);
  const [canDeny, setCanDeny] = useState(false);
  const [denied, setDenied] = useState(false);
  const locked = useRef(false);
  const alive = useRef(false);
  const lifetime = useRef(null);
  const callbacks = useRef({ onApproved, onDenied });
  callbacks.current = { onApproved, onDenied };
  useEffect(() => {
    alive.current = true;
    lifetime.current = new AbortController();
    return () => {
      alive.current = false;
      lifetime.current.abort();
    };
  }, []);
  useEffect(() => {
    if (!group.is_admin || denied) return;
    const controller = new AbortController();
    setRequests(null);
    setCanDeny(false);
    setError("");
    requestApi(`${endpoint}?group_id=${group.group_id}`, {
      signal: controller.signal,
    })
      .then((data) => {
        if (
          data.success !== true ||
          data.group_id !== group.group_id ||
          !Array.isArray(data.requests) ||
          data.requests.some(
            (r) =>
              !Number.isInteger(r.student_id) ||
              typeof r.full_name !== "string",
          )
        )
          throw new Error("The requests response is incomplete.");
        if (!controller.signal.aborted) {
          setRequests(data.requests);
          setCanDeny(supportsRequestDenial(data));
        }
      })
      .catch((e) => {
        if (controller.signal.aborted) return;
        setError(e.message);
        if (e.status === 403 || e.status === 404) {
          setDenied(true);
          setRequests(null);
          callbacks.current.onDenied();
        }
      });
    return () => controller.abort();
  }, [group.group_id, group.is_admin, denied, reload]);
  if (!group.is_admin) return null;
  async function approve(studentId, action = "approve") {
    if (locked.current || denied || (action === "deny" && !canDeny)) return;
    const signal = lifetime.current.signal;
    locked.current = true;
    setBusy({ studentId, action });
    setError("");
    try {
      const data = await requestApi(endpoint, {
        method: "POST",
        signal,
        json: { group_id: group.group_id, student_id: studentId, action },
        headers: { "X-CSRF-Token": csrfToken },
      });
      if (
        data.success !== true ||
        data.group_id !== group.group_id ||
        data.student_id !== studentId ||
        (action === "approve"
          ? data.admission_state !== "member"
          : data.admission_state !== "none" || data.denied !== true)
      )
        throw new Error(
          "The review response is incomplete. Refresh requests before retrying.",
        );
      if (!alive.current || signal.aborted) return;
      setRequests((current) =>
        current?.filter((r) => r.student_id !== studentId),
      );
      if (action === "approve") callbacks.current.onApproved();
    } catch (e) {
      if (!alive.current || signal.aborted) return;
      setError(e.message);
      if (e.status === 403) {
        setDenied(true);
        setRequests(null);
        callbacks.current.onDenied();
      } else if (e.status === 409 || e.status === 404) setReload((v) => v + 1);
    } finally {
      locked.current = false;
      if (alive.current && !signal.aborted) setBusy(null);
    }
  }
  return (
    <section
      className="card interest-group-requests"
      aria-label="Membership requests"
    >
      <h2>Membership requests{requests ? ` (${requests.length})` : ""}</h2>
      {error && <p role="alert">{error}</p>}
      {denied ? (
        <p>
          Applicant review is no longer available. Refresh the group to check
          your access.
        </p>
      ) : (
        <>
          {requests === null && !error ? (
            <p role="status">Loading requests...</p>
          ) : requests?.length === 0 ? (
            <p role="status">No pending membership requests.</p>
          ) : (
            requests && (
              <ul className="interest-group-request-list" role="list">
                {requests.map((r) => (
                  <li key={r.student_id} className="interest-group-request-row">
                    <span>{r.full_name}</span>
                    <button
                      type="button"
                      className="interest-group-primary"
                      disabled={busy !== null || !csrfToken}
                      onClick={() => approve(r.student_id)}
                    >
                      {busy?.studentId === r.student_id &&
                      busy.action === "approve"
                        ? "Approving..."
                        : `Approve ${r.full_name}`}
                    </button>
                    {canDeny && (
                      <button
                        type="button"
                        className="interest-group-secondary"
                        disabled={busy !== null || !csrfToken}
                        onClick={() => approve(r.student_id, "deny")}
                      >
                        {busy?.studentId === r.student_id &&
                        busy.action === "deny"
                          ? "Denying..."
                          : `Deny ${r.full_name}`}
                      </button>
                    )}
                  </li>
                ))}
              </ul>
            )
          )}
          {error && (
            <button
              type="button"
              className="interest-group-secondary"
              disabled={busy !== null}
              onClick={() => setReload((v) => v + 1)}
            >
              Try again
            </button>
          )}
        </>
      )}
    </section>
  );
}
