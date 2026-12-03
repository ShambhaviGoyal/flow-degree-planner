import React from "react";
import SchoolRecovery from "./SchoolRecovery.jsx";
import css from "../password-recovery/forgot-password.css?inline";
export default import.meta.env.VITE_PARTNER_SCHOOLS !== "0"
  ? {
      "school-recovery": {
        Component: SchoolRecovery,
        css,
        title: "School password recovery",
      },
    }
  : {};
