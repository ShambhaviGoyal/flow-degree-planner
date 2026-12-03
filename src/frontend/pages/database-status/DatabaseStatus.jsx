import React, { useEffect, useState } from "react";
import { requestApi } from "../../lib/api.js";
export default function DatabaseStatus() {
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  useEffect(() => {
    const controller = new AbortController();
    requestApi("controllers/database-status.php", { signal: controller.signal })
      .then(setData)
      .catch((error) => {
        if (error.name !== "AbortError") setError(error.message);
      });
    return () => controller.abort();
  }, []);
  return (
    <main>
      {data?.helloMessage && <h1>{data.helloMessage}</h1>}
      <h2 className={data?.databaseStatus || "not-connected"} role="status">
        {error || data?.databaseMessage || "Checking database connection…"}
      </h2>
      <p>
        <a href="#/register">Student registration</a> ·{" "}
        <a href="#/login">Log in</a>
      </p>
    </main>
  );
}
