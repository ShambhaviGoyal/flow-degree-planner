import React, { useEffect, useMemo, useState } from "react";
import { requestApi } from "../lib/api.js";

const endpoint = "controllers/advisor-relationships/student.php";

export default function AdvisorRelationshipCard({ preview = false }) {
  const [data, setData] = useState(null);
  const [selectedAdvisor, setSelectedAdvisor] = useState("");
  const [loading, setLoading] = useState(!preview);
  const [pending, setPending] = useState(false);
  const [error, setError] = useState("");
  const [notice, setNotice] = useState("");

  async function refresh(signal) {
    const result = await requestApi(endpoint, { signal });
    setData(result);
    return result;
  }

  useEffect(() => {
    if (preview) {
      setData({
        advisors: [
          { id: 101, name: "Emily Chen", department: "School of Management" },
          { id: 102, name: "Daniel Smith", department: "Finance" },
        ],
        currentAdvisor: null,
        request: null,
        csrfToken: "preview",
      });
      return;
    }
    const controller = new AbortController();
    refresh(controller.signal)
      .catch((err) => {
        if (err.name !== "AbortError") setError(err.message);
      })
      .finally(() => {
        if (!controller.signal.aborted) setLoading(false);
      });
    return () => controller.abort();
  }, [preview]);

  const pendingRequest = data?.request?.status === "Pending" ? data.request : null;
  const advisors = useMemo(
    () => (data?.advisors || []).filter((advisor) => advisor.id !== data?.currentAdvisor?.id),
    [data],
  );

  async function submitRequest() {
    if (!selectedAdvisor || pending) return;
    setPending(true);
    setError("");
    setNotice("");
    try {
      if (preview) {
        const advisor = advisors.find((item) => item.id === Number(selectedAdvisor));
        setData((current) => ({
          ...current,
          request: {
            id: 1,
            advisorId: advisor.id,
            advisorName: advisor.name,
            department: advisor.department,
            status: "Pending",
          },
        }));
        setNotice("Sample advisor request sent.");
      } else {
        const result = await requestApi(endpoint, {
          method: "POST",
          headers: { "X-CSRF-Token": data.csrfToken },
          json: { advisorId: Number(selectedAdvisor) },
        });
        setNotice(result.message || "Advisor request sent.");
        await refresh();
      }
      setSelectedAdvisor("");
    } catch (err) {
      setError(err.message || "Unable to send advisor request.");
    } finally {
      setPending(false);
    }
  }

  return (
    <section className="student-advisor-request-card" aria-labelledby="student-advisor-request-heading">
      <div className="student-advisor-request-heading">
        <div>
          <span className="appointments-eyebrow">ACADEMIC ADVISING</span>
          <h2 id="student-advisor-request-heading">Your academic advisor</h2>
          <p>Request an advisor here. Only your accepted advisor can open your Flow flowsheet.</p>
        </div>
        {data?.request?.status && (
          <span className={`advisor-request-status advisor-request-status-${data.request.status.toLowerCase()}`}>
            {data.request.status}
          </span>
        )}
      </div>

      {loading ? (
        <p role="status">Loading advisor relationship…</p>
      ) : error && !data ? (
        <p className="appointment-error" role="alert">{error}</p>
      ) : (
        <div className="student-advisor-request-grid">
          <div className="student-current-advisor">
            <small>Current advisor</small>
            {data?.currentAdvisor ? (
              <>
                <strong>{data.currentAdvisor.name}</strong>
                <span>{data.currentAdvisor.department || "Department not provided"}</span>
                {data.currentAdvisor.email && <a href={`mailto:${data.currentAdvisor.email}`}>{data.currentAdvisor.email}</a>}
              </>
            ) : (
              <>
                <strong>Not assigned yet</strong>
                <span>Choose an advisor and send a request to get started.</span>
              </>
            )}
          </div>

          <div className="student-advisor-request-action">
            {pendingRequest ? (
              <div className="student-advisor-pending-note" role="status">
                <strong>Request pending with {pendingRequest.advisorName}</strong>
                <span>Your current advisor stays the same until this advisor accepts.</span>
              </div>
            ) : (
              <>
                {data?.request?.status === "Declined" && (
                  <p className="student-advisor-declined-note">
                    {data.request.advisorName} declined the previous request. You can choose another advisor.
                  </p>
                )}
                <label>
                  {data?.currentAdvisor ? "Request a different advisor" : "Choose an advisor"}
                  <select value={selectedAdvisor} onChange={(event) => setSelectedAdvisor(event.target.value)} disabled={pending}>
                    <option value="">Choose an advisor</option>
                    {advisors.map((advisor) => (
                      <option key={advisor.id} value={advisor.id}>
                        {advisor.name}{advisor.department ? ` · ${advisor.department}` : ""}
                      </option>
                    ))}
                  </select>
                </label>
                <button type="button" onClick={submitRequest} disabled={!selectedAdvisor || pending}>
                  {pending ? "Sending…" : data?.currentAdvisor ? "Request Change Advisor" : "Request Advisor"}
                </button>
              </>
            )}
          </div>
        </div>
      )}
      {error && data && <p className="appointment-error" role="alert">{error}</p>}
      {notice && <p className="appointment-success" role="status">{notice}</p>}
    </section>
  );
}
