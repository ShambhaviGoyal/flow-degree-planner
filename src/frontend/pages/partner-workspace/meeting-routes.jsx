import { schoolRuntime } from '../../lib/schoolRuntime.js';
import SchoolWorkspaceRedirect from './SchoolWorkspaceRedirect.jsx';
import PartnerWorkspace from "./PartnerWorkspace.jsx";

export default import.meta.env.VITE_PARTNER_SCHOOLS !== "0"
  ? { "school-workspace": { Component: schoolRuntime ? SchoolWorkspaceRedirect : PartnerWorkspace, title: "School workspace", css: "" } }
  : {};
