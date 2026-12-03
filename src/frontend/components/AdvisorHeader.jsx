import React from "react";
import AppNavbar from "./AppNavbar.jsx";

// Advisor pages pass the hash of their link, e.g. "#/courses".
export default function AdvisorHeader({ active, displayName }) {
  return <AppNavbar role="advisor" active={active} displayName={displayName} />;
}
