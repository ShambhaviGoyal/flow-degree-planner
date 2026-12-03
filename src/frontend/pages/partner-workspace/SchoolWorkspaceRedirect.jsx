import React, { useEffect } from "react";
import { requestApi } from "../../lib/api.js";
export default function SchoolWorkspaceRedirect() {
  useEffect(() => {
    const c = new AbortController();
    requestApi("controllers/auth/session.php", { signal: c.signal })
      .then((data) => {
        window.location.hash =
          data.user.role === "advisor" ? "/advisor-dashboard" : "/dashboard";
      })
      .catch((e) => {
        if (e.name !== "AbortError") window.location.hash = "/school-login";
      });
    return () => c.abort();
  }, []);
  return <main role="status">Opening your school workspace…</main>;
}
